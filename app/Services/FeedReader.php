<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use SimpleXMLElement;
use Throwable;

/**
 * Reads RSS 2.0, RSS 1.0 (RDF) and Atom feeds.
 */
class FeedReader
{
    public const USER_AGENT = 'Mozilla/5.0 (compatible; RssToInstagram/1.0)';

    private const NS_CONTENT = 'http://purl.org/rss/1.0/modules/content/';

    private const NS_MEDIA = 'http://search.yahoo.com/mrss/';

    private const NS_DC = 'http://purl.org/dc/elements/1.1/';

    /**
     * @return list<FeedEntry> newest first, as the feed lists them
     */
    public function read(string $url): array
    {
        $response = Http::withUserAgent(self::USER_AGENT)->timeout(20)->get($url);

        if ($response->failed()) {
            throw new RuntimeException("Feed request failed with HTTP {$response->status()}.");
        }

        return $this->parse($response->body(), $url);
    }

    /**
     * @return list<FeedEntry>
     */
    public function parse(string $xml, string $baseUrl = ''): array
    {
        $previous = libxml_use_internal_errors(true);
        $root = simplexml_load_string(trim($xml), SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET);
        libxml_use_internal_errors($previous);

        if ($root === false) {
            throw new RuntimeException('The URL did not return a valid RSS or Atom feed.');
        }

        $entries = match (strtolower($root->getName())) {
            'rss' => $this->rssItems($root->channel->item),
            'rdf' => $this->rssItems($root->children('http://purl.org/rss/1.0/')->item ?? $root->item),
            'feed' => $this->atomEntries($root),
            default => throw new RuntimeException('Unsupported feed format: <'.$root->getName().'>.'),
        };

        return array_values(array_filter(array_map(
            fn (FeedEntry $entry) => $this->absolutize($entry, $baseUrl),
            $entries,
        ), fn (FeedEntry $entry) => $entry->url !== '' && $entry->title !== ''));
    }

    /**
     * @return list<FeedEntry>
     */
    private function rssItems(?SimpleXMLElement $items): array
    {
        $entries = [];

        foreach ($items ?? [] as $item) {
            $link = trim((string) $item->link);
            $body = (string) $item->children(self::NS_CONTENT)->encoded ?: null;
            $description = (string) $item->description ?: null;
            $date = (string) $item->pubDate ?: (string) $item->children(self::NS_DC)->date;

            $entries[] = new FeedEntry(
                guid: trim((string) $item->guid) ?: $link,
                url: $link,
                title: $this->text((string) $item->title),
                summary: $description ? $this->text($description) : null,
                body: $body ?? $description,
                imageUrl: $this->rssImage($item, $body ?? $description),
                publishedAt: $this->date($date),
            );
        }

        return $entries;
    }

    /**
     * @return list<FeedEntry>
     */
    private function atomEntries(SimpleXMLElement $feed): array
    {
        $entries = [];
        // Plain property access resolves Atom's default namespace. Going through
        // children($ns) would also namespace attribute lookups and lose href/rel.
        foreach ($feed->entry as $entry) {
            $link = '';
            foreach ($entry->link as $candidate) {
                $rel = (string) $candidate['rel'] ?: 'alternate';
                if ($rel === 'alternate') {
                    $link = (string) $candidate['href'];
                    break;
                }
            }

            $content = (string) $entry->content ?: null;
            $summary = (string) $entry->summary ?: null;

            $entries[] = new FeedEntry(
                guid: trim((string) $entry->id) ?: $link,
                url: $link,
                title: $this->text((string) $entry->title),
                summary: $summary ? $this->text($summary) : ($content ? Str::limit($this->text($content), 500) : null),
                body: $content ?? $summary,
                imageUrl: $this->rssImage($entry, $content ?? $summary),
                publishedAt: $this->date((string) $entry->published ?: (string) $entry->updated),
            );
        }

        return $entries;
    }

    private function rssImage(SimpleXMLElement $item, ?string $html): ?string
    {
        foreach ($item->enclosure as $enclosure) {
            if (str_starts_with((string) $enclosure['type'], 'image/')) {
                return (string) $enclosure['url'];
            }
        }

        foreach ($item->link as $link) {
            if ((string) $link['rel'] === 'enclosure' && str_starts_with((string) $link['type'], 'image/')) {
                return (string) $link['href'];
            }
        }

        // Media RSS often lists several sizes: take the widest image.
        $media = $item->children(self::NS_MEDIA);
        $best = null;
        $bestWidth = -1;
        foreach ([$media->content, $media->group?->content, $media->thumbnail] as $nodes) {
            foreach ($nodes ?? [] as $node) {
                $attrs = $node->attributes();
                $type = (string) $attrs->type;
                $medium = (string) $attrs->medium;
                $url = (string) $attrs->url;
                $isImage = ($type === '' && $medium === '') || str_starts_with($type, 'image/') || $medium === 'image';
                if ($isImage && $url !== '' && (int) $attrs->width > $bestWidth) {
                    $best = $url;
                    $bestWidth = (int) $attrs->width;
                }
            }
        }
        if ($best) {
            return $best;
        }

        if ($html && preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $html, $match)) {
            return html_entity_decode($match[1]);
        }

        return null;
    }

    private function text(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    private function date(string $value): ?CarbonImmutable
    {
        if (trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    private function absolutize(FeedEntry $entry, string $baseUrl): FeedEntry
    {
        if ($baseUrl === '') {
            return $entry;
        }

        return $entry->with([
            'url' => UrlResolver::resolve($baseUrl, $entry->url),
            'imageUrl' => $entry->imageUrl ? UrlResolver::resolve($entry->url ?: $baseUrl, $entry->imageUrl) : null,
        ]);
    }
}
