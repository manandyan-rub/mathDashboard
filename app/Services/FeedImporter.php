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
        private TelegramChannelReader $telegram,
        private ArticleScraper $scraper,
        private PostFactory $posts,
        private StoryGrouper $stories,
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
            $entries = $this->entries($feed);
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
            // Items from every feed join stories, so a story can draw on
            // feeds that have no rule of their own.
            if (Rule::query()->active()->where('group_stories', true)->exists()) {
                $this->stories->group($items);
            }

            $rules = $feed->rules()->active()
                ->whereHas('instagramAccount', fn ($q) => $q->where('active', true))
                ->with('layout')
                ->get();

            foreach ($items as $item) {
                // "Group stories" rules post later, once the story has had
                // time to collect other sources (StoryPoster) — except videos.
                $now = $rules->reject(fn (Rule $rule) => $rule->group_stories && ! ($item->video_url && $rule->videos_as_reels));
                $created += $now->filter(fn (Rule $rule) => $this->posts->fromRule($item, $rule))->count();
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
        $entries = array_slice($this->entries($feed), 0, $limit);

        return array_map(fn (FeedEntry $entry) => $this->enrich($feed, $entry), $entries);
    }

    /**
     * Fills in the full text and the best photo from the article page.
     *
     * The page is always opened for the photo: feeds usually carry small
     * thumbnails (BBC: 240×135), while the page's share image (og:image)
     * is made for social posts (BBC: 1200 px). An image selector, when set,
     * wins over both.
     */
    public function enrich(Feed $feed, FeedEntry $entry): FeedEntry
    {
        // Telegram posts already carry their full text and original photos.
        if ($feed->isTelegram()) {
            return $entry;
        }

        $bodyIsShort = mb_strlen(strip_tags((string) $entry->body)) < self::SHORT_BODY;
        $needsBody = $feed->body_selector && $bodyIsShort;

        $scraped = $this->scraper->scrape($entry->url, $needsBody ? $feed->body_selector : null, $feed->image_selector);

        return $entry->with([
            'body' => $scraped['body'] ?? $entry->body,
            'imageUrl' => ImageUrlUpgrader::upgrade($scraped['image_url'] ?? $entry->imageUrl),
        ]);
    }

    /**
     * Re-reads the article page for a better photo for an item that is
     * already stored (e.g. imported before pages were checked for one).
     */
    public function refreshImage(FeedItem $item): void
    {
        $feed = $item->feed;
        if ($feed?->isTelegram()) {
            return;
        }

        $scraped = $this->scraper->scrape($item->url, null, $feed?->image_selector);
        $best = ImageUrlUpgrader::upgrade($scraped['image_url'] ?? $item->image_url);

        if ($best && $best !== $item->image_url) {
            $item->update(['image_url' => $best]);
        }
    }

    private function store(Feed $feed, FeedEntry $entry): FeedItem
    {
        return $feed->items()->firstOrCreate(['guid' => mb_substr($entry->guid, 0, 512)], [
            'url' => $entry->url,
            'title' => mb_substr($entry->title, 0, 1024),
            'summary' => $entry->summary,
            'body' => $entry->body,
            'image_url' => $entry->imageUrl,
            'photos' => $entry->photos ?: null,
            'video_url' => $entry->videoUrl,
            'published_at' => $entry->publishedAt,
        ]);
    }

    /** @return list<FeedEntry> newest first */
    private function entries(Feed $feed): array
    {
        return $feed->isTelegram()
            ? $this->telegram->read($feed->url)
            : $this->reader->read($feed->url);
    }
}
