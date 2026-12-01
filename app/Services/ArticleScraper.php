<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Symfony\Component\DomCrawler\Crawler;
use Throwable;

/**
 * Opens the article page to pull the full text and main image, for feeds
 * that only carry a short summary.
 */
class ArticleScraper
{
    private const BLACKLIST = 'script, style, iframe, object, noscript, form';

    /**
     * @return array{body: ?string, image_url: ?string}
     */
    public function scrape(string $url, ?string $bodySelector, ?string $imageSelector): array
    {
        try {
            $response = Http::withUserAgent(FeedReader::USER_AGENT)->timeout(20)->get($url);
            if ($response->failed()) {
                return ['body' => null, 'image_url' => null];
            }

            $crawler = new Crawler($response->body(), $url);
        } catch (Throwable) {
            return ['body' => null, 'image_url' => null];
        }

        return [
            'body' => $bodySelector ? $this->body($crawler, $bodySelector) : null,
            'image_url' => ($imageSelector ? $this->image($crawler, $imageSelector, $url) : null)
                ?? $this->metaImage($crawler, $url),
        ];
    }

    private function body(Crawler $crawler, string $selector): ?string
    {
        try {
            $node = $crawler->filter($selector);
            if (! $node->count()) {
                return null;
            }

            $node->filter(self::BLACKLIST)->each(function (Crawler $unwanted) {
                $dom = $unwanted->getNode(0);
                $dom?->parentNode?->removeChild($dom);
            });

            $html = trim($node->first()->html());

            return $html !== '' ? $html : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function image(Crawler $crawler, string $selector, string $pageUrl): ?string
    {
        try {
            $node = $crawler->filter($selector)->first();
            if (! $node->count()) {
                return null;
            }

            if ($node->nodeName() !== 'img') {
                $node = $node->filter('img')->first();
                if (! $node->count()) {
                    return null;
                }
            }

            $src = $node->attr('data-src') ?: $node->attr('src');

            return $src ? UrlResolver::resolve($pageUrl, $src) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** og:image / twitter:image — almost every news site has one. */
    private function metaImage(Crawler $crawler, string $pageUrl): ?string
    {
        try {
            $meta = $crawler->filter('meta[property="og:image"], meta[name="twitter:image"]')->first();

            return $meta->count() && $meta->attr('content')
                ? UrlResolver::resolve($pageUrl, $meta->attr('content'))
                : null;
        } catch (Throwable) {
            return null;
        }
    }
}
