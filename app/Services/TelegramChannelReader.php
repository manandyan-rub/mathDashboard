<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\DomCrawler\Crawler;
use Throwable;

/**
 * Reads the latest posts of a public Telegram channel from its web preview
 * (https://t.me/s/<channel>) — no bot, API key or login needed. Private
 * channels and channels with the preview turned off can't be read this way.
 */
class TelegramChannelReader
{
    private const TITLE_MAX = 120;

    /**
     * Turns what people paste (@name, t.me/name, https://t.me/s/name, a post
     * link, a Telegram Web link like web.telegram.org/k/#@name) into the channel username, or null if it isn't one.
     */
    public static function channelName(string $input): ?string
    {
        $input = trim($input);

        // Telegram Web: https://web.telegram.org/k/#@name or /a/#@name
        if (preg_match('#web\.telegram\.org/[a-z]/?\#@([A-Za-z][A-Za-z0-9_]{3,31})\b#i', $input, $m)) {
            return $m[1];
        }

        if (preg_match('#(?:t\.me|telegram\.me)/(?:s/)?(?!\+|joinchat)([A-Za-z][A-Za-z0-9_]{3,31})(?:/\d+)?/?(?:\?.*)?$#i', $input, $m)) {
            return $m[1];
        }

        return preg_match('/^@?([A-Za-z][A-Za-z0-9_]{3,31})$/', $input, $m) ? $m[1] : null;
    }

    public static function previewUrl(string $channel): string
    {
        return 'https://t.me/s/'.$channel;
    }

    /**
     * @return list<FeedEntry> newest first, like a feed
     */
    public function read(string $previewUrl): array
    {
        $response = Http::withUserAgent(FeedReader::USER_AGENT)
            ->withHeaders(['Accept-Language' => 'en'])
            ->timeout(20)
            ->get($previewUrl);

        if ($response->failed()) {
            throw new RuntimeException("Telegram answered HTTP {$response->status()}.");
        }

        return $this->parse($response->body(), $previewUrl);
    }

    /**
     * @return list<FeedEntry>
     */
    public function parse(string $html, string $previewUrl = ''): array
    {
        $page = new Crawler($html, $previewUrl ?: 'https://t.me/');
        $messages = $page->filter('.tgme_widget_message[data-post]');

        if (! $messages->count()) {
            throw new RuntimeException(str_contains($html, 'tgme_page_context_link') || str_contains($html, 'tgme_action_button')
                ? 'This channel has no public web preview (it is private, or the owner turned the preview off).'
                : 'No posts found. Check the channel name.');
        }

        $channelTitle = $page->filter('meta[property="og:title"]')->count()
            ? (string) $page->filter('meta[property="og:title"]')->attr('content')
            : 'Telegram';

        $entries = [];
        $messages->each(function (Crawler $message) use (&$entries, $channelTitle) {
            try {
                if ($entry = $this->message($message, $channelTitle)) {
                    $entries[] = $entry;
                }
            } catch (Throwable) {
                // Skip a post we can't read rather than the whole channel.
            }
        });

        // The page lists oldest first; feeds list newest first.
        return array_reverse($entries);
    }

    private function message(Crawler $message, string $channelTitle): ?FeedEntry
    {
        $post = (string) $message->attr('data-post');
        $url = 'https://t.me/'.$post;

        $textNode = $message->filter('.tgme_widget_message_text.js-message_text');
        $textHtml = $textNode->count() ? $textNode->first()->html() : '';
        $text = $this->text($textHtml);

        $photos = $message->filter('.tgme_widget_message_photo_wrap')
            ->each(fn (Crawler $wrap) => $this->backgroundImage((string) $wrap->attr('style')));
        $photos = array_values(array_unique(array_filter($photos)));

        $hasVideo = $message->filter('.tgme_widget_message_video, .tgme_widget_message_roundvideo')->count() > 0;
        $videoThumb = $message->filter('.tgme_widget_message_video_thumb, .tgme_widget_message_roundvideo_thumb')->count()
            ? $this->backgroundImage((string) $message->filter('.tgme_widget_message_video_thumb, .tgme_widget_message_roundvideo_thumb')->first()->attr('style'))
            : null;
        $previewImage = $message->filter('.link_preview_image, .link_preview_right_image')->count()
            ? $this->backgroundImage((string) $message->filter('.link_preview_image, .link_preview_right_image')->first()->attr('style'))
            : null;

        // Service messages (pinned, joined…) have no text and no media.
        if ($text === '' && ! $photos && ! $hasVideo) {
            return null;
        }

        $time = $message->filter('.tgme_widget_message_date time[datetime]');
        $publishedAt = $time->count() ? CarbonImmutable::parse((string) $time->first()->attr('datetime')) : null;

        $body = ($textHtml !== '' ? '<p>'.nl2br(e($text)).'</p>' : '')
            .implode('', array_map(fn (string $src) => '<img src="'.e($src).'" alt="">', $photos));

        return new FeedEntry(
            guid: $url,
            url: $url,
            title: $this->title($text, $channelTitle, $publishedAt),
            summary: $text !== '' ? Str::limit($text, 1000) : null,
            body: $body ?: null,
            imageUrl: $photos[0] ?? $videoThumb ?? $previewImage,
            publishedAt: $publishedAt,
            photos: $photos,
            videoUrl: $hasVideo ? $url : null,
        );
    }

    /** Telegram text HTML → plain text with line breaks; emoji images become their characters. */
    private function text(string $html): string
    {
        $html = preg_replace('#<i class="emoji"[^>]*><b>(.*?)</b></i>#su', '$1', $html);
        $html = preg_replace('#<br\s*/?>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/[ \t]+/u", ' ', preg_replace("/\n{3,}/", "\n\n", $text)));
    }

    /** First line (or sentence) of the text; posts with only media get "<Channel> · <date>". */
    private function title(string $text, string $channelTitle, ?CarbonImmutable $date): string
    {
        // First line with actual words (skip lines of only emoji or symbols).
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text))));
        $firstLine = collect($lines)->first(fn (string $line) => preg_match('/\p{L}{2,}/u', $line)) ?? ($lines[0] ?? '');

        if ($firstLine === '') {
            return $channelTitle.($date ? ' · '.$date->format('j M Y, H:i') : '');
        }

        if (mb_strlen($firstLine) > self::TITLE_MAX && preg_match('/^(.{20,'.self::TITLE_MAX.'}?[.!?։])\s/u', $firstLine, $m)) {
            return $m[1];
        }

        return Str::limit($firstLine, self::TITLE_MAX);
    }

    private function backgroundImage(string $style): ?string
    {
        return preg_match("/background-image:\s*url\('?\"?([^'\")]+)/i", $style, $m) ? html_entity_decode($m[1]) : null;
    }
}
