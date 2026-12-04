<?php

namespace App\Services;

use App\Models\FeedItem;
use App\Models\Story;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Puts new feed items into stories: an item joins the story of the most
 * similar recent item (any feed, any language) when the similarity of their
 * embeddings reaches the threshold; otherwise it starts a new story.
 */
class StoryGrouper
{
    public function __construct(private Embeddings $embeddings) {}

    public function available(): bool
    {
        return $this->embeddings->available();
    }

    /**
     * @param  iterable<FeedItem>  $items  new items, oldest first
     */
    public function group(iterable $items): void
    {
        $items = collect($items)->filter(fn (FeedItem $i) => $i->story_id === null)->values();
        if ($items->isEmpty()) {
            return;
        }

        try {
            $vectors = $this->embeddings->embed($items->map(fn (FeedItem $i) => self::text($i))->all());
        } catch (Throwable $e) {
            // Without embeddings every item is its own story, so it still gets a post.
            Log::warning('Story grouping skipped: '.$e->getMessage());
            $vectors = [];
        }

        $threshold = (float) config('services.stories.threshold');
        $candidates = FeedItem::query()
            ->whereNotNull('story_id')
            ->whereNotNull('embedding')
            ->where('created_at', '>=', now()->subHours((int) config('services.stories.window_hours')))
            ->whereNotIn('id', $items->pluck('id'))
            ->get(['id', 'story_id', 'embedding'])
            ->map(fn (FeedItem $i) => ['story_id' => $i->story_id, 'vector' => $i->embedding])
            ->all();

        foreach ($items as $n => $item) {
            $vector = $vectors[$n] ?? null;
            $storyId = $vector ? $this->bestMatch($vector, $candidates, $threshold) : null;

            $storyId ??= Story::create(['title' => mb_substr($item->title, 0, 1024), 'first_seen_at' => now()])->id;

            $item->forceFill(['story_id' => $storyId, 'embedding' => $vector])->save();

            // Later items in this batch can join this item's story.
            if ($vector) {
                $candidates[] = ['story_id' => $storyId, 'vector' => $vector];
            }
        }
    }

    /** @param  list<array{story_id: int, vector: list<float>}>  $candidates */
    private function bestMatch(array $vector, array $candidates, float $threshold): ?int
    {
        $best = null;
        $bestScore = $threshold;

        foreach ($candidates as $c) {
            $score = Embeddings::similarity($vector, $c['vector']);
            if ($score >= $bestScore) {
                [$best, $bestScore] = [$c['story_id'], $score];
            }
        }

        return $best;
    }

    public static function text(FeedItem $item): string
    {
        $body = $item->summary ?: (string) $item->body;
        $body = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return trim($item->title."\n\n".$body);
    }
}
