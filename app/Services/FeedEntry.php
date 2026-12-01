<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * One item read from an RSS/Atom feed, before it is stored.
 */
final readonly class FeedEntry
{
    public function __construct(
        public string $guid,
        public string $url,
        public string $title,
        public ?string $summary = null,
        public ?string $body = null,
        public ?string $imageUrl = null,
        public ?CarbonImmutable $publishedAt = null,
        /** @var list<string> every photo of the post (Telegram albums) */
        public array $photos = [],
        /** Page a video can be downloaded from (yt-dlp), when the post has one. */
        public ?string $videoUrl = null,
    ) {}

    public function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }
}
