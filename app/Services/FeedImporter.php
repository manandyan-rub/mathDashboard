<?php

namespace App\Services;

use App\Models\Feed;
use App\Models\FeedItem;
use App\Models\Rule;
use Throwable;

class FeedImporter
{
    /** Items with less text than this get their full article scraped (when a body selector is set). */
    private const SHORT_BODY = 400;

    public function __construct(
        private FeedReader $reader,
        private ArticleScraper $scraper,
        private PostFactory $posts,
    ) {}

    /**
     * Stores new items and creates posts for them.
     *
     * The first check of a feed only records what is already there, so
     * adding a feed doesn't flood Instagram with its whole back catalogue.
     *
     * @return array{new: int, posts: int}
     */
    public function import(Feed $feed): array
    {
        $firstCheck = $feed->last_checked_at === null;

        try {
            $entries = $this->reader->read($feed->url);
        } catch (Throwable $e) {
            $feed->forceFill(['last_checked_at' => now(), 'last_error' => $e->getMessage()])->save();

            return ['new' => 0, 'posts' => 0];
        }

        $known = $feed->items()->whereIn('guid', array_map(fn (FeedEntry $e) => $e->guid, $entries))->pluck('guid')->all();
        $fresh = array_filter($entries, fn (FeedEntry $e) => ! in_array($e->guid, $known, true));

        // Oldest first, so posts go out in the order they were written.
        $fresh = array_reverse(array_values($fresh));

        $items = [];
        foreach ($fresh as $entry) {
            $items[] = $this->store($feed, $firstCheck ? $entry : $this->enrich($feed, $entry));
        }

        $feed->forceFill(['last_checked_at' => now(), 'last_error' => null])->save();

        $created = 0;
        if (! $firstCheck && $items) {
            $rules = $feed->rules()->active()
                ->whereHas('instagramAccount', fn ($q) => $q->where('active', true))
                ->with('layout')
                ->get();

            foreach ($items as $item) {
                $created += $rules->filter(fn (Rule $rule) => $this->posts->fromRule($item, $rule))->count();
            }
        }

        return ['new' => count($items), 'posts' => $created];
    }

    /**
     * Reads the feed and enriches the first few entries, without storing anything.
     *
     * @return list<FeedEntry>
     */
    public function preview(Feed $feed, int $limit = 3): array
    {
        $entries = array_slice($this->reader->read($feed->url), 0, $limit);

        return array_map(fn (FeedEntry $entry) => $this->enrich($feed, $entry), $entries);
    }

    public function enrich(Feed $feed, FeedEntry $entry): FeedEntry
    {
        $bodyIsShort = mb_strlen(strip_tags((string) $entry->body)) < self::SHORT_BODY;
        $needsBody = $feed->body_selector && $bodyIsShort;
        $needsImage = ! $entry->imageUrl || $feed->image_selector;

        if (! $needsBody && ! $needsImage) {
            return $entry;
        }

        $scraped = $this->scraper->scrape($entry->url, $needsBody ? $feed->body_selector : null, $feed->image_selector);

        return $entry->with([
            'body' => $scraped['body'] ?? $entry->body,
            'imageUrl' => $feed->image_selector
                ? ($scraped['image_url'] ?? $entry->imageUrl)
                : ($entry->imageUrl ?? $scraped['image_url']),
        ]);
    }

    private function store(Feed $feed, FeedEntry $entry): FeedItem
    {
        return $feed->items()->firstOrCreate(['guid' => mb_substr($entry->guid, 0, 512)], [
            'url' => $entry->url,
            'title' => mb_substr($entry->title, 0, 1024),
            'summary' => $entry->summary,
            'body' => $entry->body,
            'image_url' => $entry->imageUrl,
            'published_at' => $entry->publishedAt,
        ]);
    }
}
