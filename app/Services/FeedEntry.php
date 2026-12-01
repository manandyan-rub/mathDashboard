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
    ) {}

    public function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }
}
