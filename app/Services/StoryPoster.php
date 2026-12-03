<?php

namespace App\Services;

use App\Models\Rule;
use App\Models\Story;

/**
 * Makes the posts of "group stories" rules: once a story has waited the hold
 * time for other sources, every such rule whose feed reported the story gets
 * one post that combines the story's articles.
 */
class StoryPoster
{
    public function __construct(private PostFactory $posts) {}

    /** @return int posts created */
    public function postReady(): int
    {
        $rules = Rule::query()->active()
            ->where('group_stories', true)
            ->whereHas('instagramAccount', fn ($q) => $q->where('active', true))
            ->with('layout')
            ->get();

        if ($rules->isEmpty()) {
            return 0;
        }

        $stories = Story::query()
            ->where('first_seen_at', '<=', now()->subMinutes((int) config('services.stories.hold_minutes')))
            ->where('first_seen_at', '>=', now()->subHours((int) config('services.stories.window_hours')))
            ->whereHas('items', fn ($q) => $q->whereIn('feed_id', $rules->pluck('feed_id')))
            ->orderBy('first_seen_at')
            ->get();

        $created = 0;
        foreach ($stories as $story) {
            $feedIds = $story->items()->pluck('feed_id')->unique();

            foreach ($rules->whereIn('feed_id', $feedIds) as $rule) {
                // Video items of this rule were already posted as Reels by FeedImporter.
                $created += $this->posts->fromStory($story, $rule) ? 1 : 0;
            }
        }

        return $created;
    }
}
