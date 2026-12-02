<?php

namespace App\Services;

use App\Enums\PostStatus;
use App\Jobs\PrepareVideo;
use App\Jobs\PublishPost;
use App\Models\FeedItem;
use App\Models\Layout;
use App\Models\Post;
use App\Models\Rule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class PostFactory
{
    /** Slide text limits, so text fits the small 468×585 layouts. */
    public const SLIDE_TITLE_MAX = 140;

    public const SLIDE_BODY_MAX = 320;

    public function __construct(
        private SlideRenderer $renderer,
        private CaptionBuilder $captions,
        private AiPostDesigner $designer,
    ) {}

    /**
     * Creates the post for an item under a rule, unless that account already
     * has a post for this item. With "use AI" the slides and caption come
     * from OpenAI; otherwise one slide with the rule's layout. Auto-publish
     * rules queue it immediately.
     */
    public function fromRule(FeedItem $item, Rule $rule, ?bool $asVideo = null): ?Post
    {
        $exists = Post::query()
            ->where('feed_item_id', $item->id)
            ->where('instagram_account_id', $rule->instagram_account_id)
            ->exists();

        if ($exists) {
            return null;
        }

        // Items with a video (e.g. Telegram video posts) become a Reel / TikTok video.
        if ($item->video_url && ($asVideo ?? $rule->videos_as_reels)) {
            return $this->videoFromItem($item, $rule);
        }

        $post = Post::create([
            'feed_item_id' => $item->id,
            'rule_id' => $rule->id,
            'instagram_account_id' => $rule->instagram_account_id,
            'layout_id' => $rule->layout_id,
            'caption' => $this->captions->build($item, $rule),
            'slides' => $this->defaultSlides($item, $rule->layout),
            'status' => PostStatus::Pending,
        ]);

        $aiError = null;
        if ($rule->use_ai && $this->designer->available()) {
            try {
                $this->applyAiDesign($post, $rule->ai_format ?? AiPostDesigner::AUTO);
            } catch (Throwable $e) {
                $aiError = 'AI could not design this post ('.$e->getMessage().'), so it uses the rule\'s layout.';
            }
        }

        if (! $this->renderSlides($post)) {
            return $post;
        }

        if ($aiError) {
            // Keep it for a person to look at instead of auto-publishing.
            $post->update(['error' => $aiError]);

            return $post;
        }

        if ($rule->auto_publish) {
            $this->queue($post);
        }

        return $post;
    }

    /** Downloads the item's video in the background and posts it as a Reel / TikTok video. */
    private function videoFromItem(FeedItem $item, Rule $rule): Post
    {
        $post = Post::create([
            'feed_item_id' => $item->id,
            'rule_id' => $rule->id,
            'instagram_account_id' => $rule->instagram_account_id,
            'media_type' => Post::VIDEO,
            'title' => Str::limit($item->title, 480),
            'source_url' => $item->video_url,
            'caption' => mb_substr($this->captions->build($item, $rule), 0, 2200),
            'status' => PostStatus::Preparing,
        ]);

        PrepareVideo::dispatch([$post->id], (bool) $rule->auto_publish);

        return $post;
    }

    /**
     * @return list<array{layout_id: ?int, title: string, body: ?string, image_url: ?string}>
     */
    public function defaultSlides(FeedItem $item, ?Layout $layout): array
    {
        return [[
            'layout_id' => $layout?->id,
            'title' => Str::limit($item->title, self::SLIDE_TITLE_MAX),
            'body' => $layout?->usesBody() ? $this->slideBody($item) : null,
            'image_url' => $item->image_url,
        ]];
    }

    /** Asks OpenAI for the slides and caption. Throws when it fails. */
    public function applyAiDesign(Post $post, string $format = AiPostDesigner::AUTO): void
    {
        $post->loadMissing('feedItem.feed', 'rule', 'instagramAccount');

        $design = $this->designer->design($post->feedItem, $post->instagramAccount?->brand ?: $post->feedItem->feed?->name, $format);

        $post->update([
            'slides' => $design['slides'],
            'caption' => $this->captions->build($post->feedItem, $post->rule, $design['caption'], $design['hashtags']),
            'layout_id' => $design['slides'][0]['layout_id'],
            'ai_designed' => true,
        ]);
    }

    /**
     * Draws every slide (or redraws them all with one layout). Marks the
     * post failed on error.
     */
    public function renderImage(Post $post, ?Layout $layout = null): bool
    {
        if ($layout) {
            $post->slides = array_map(fn (array $slide) => [...$slide, 'layout_id' => $layout->id], $post->slides ?: $this->defaultSlides($post->feedItem, $layout));
            $post->save();
        }

        return $this->renderSlides($post);
    }

    public function renderSlides(Post $post): bool
    {
        $post->loadMissing('feedItem.feed', 'layout', 'instagramAccount');
        $item = $post->feedItem;
        $slides = $post->slides ?: $this->defaultSlides($item, $post->layout);
        $disk = Storage::disk(config('instagram.image_disk'));
        $fallback = $post->layout ?? Layout::query()->active()->first();
        $layouts = Layout::whereIn('id', array_filter(array_column($slides, 'layout_id')))->get()->keyBy('id');
        $brand = $post->instagramAccount?->brand ?: ($item->feed?->name ?? '');

        $paths = [];

        try {
            foreach (array_slice($slides, 0, Post::MAX_SLIDES) as $i => $slide) {
                $layout = $layouts[$slide['layout_id'] ?? 0] ?? $fallback;
                if (! $layout) {
                    throw new RuntimeException('No layout available. Add one on the Layouts page.');
                }

                $jpeg = $this->renderer->render(
                    template: $layout->template,
                    title: (string) ($slide['title'] ?? $item->title),
                    body: $layout->usesBody() ? ($slide['body'] ?? null) : null,
                    imageUrl: $slide['image_url'] ?? null,
                    brand: $brand,
                    grayscale: $layout->grayscale,
                    options: (array) ($slide['options'] ?? []),
                );

                $path = 'posts/'.$post->id.'-'.($i + 1).'-'.Str::random(8).'.jpg';
                $disk->put($path, $jpeg, 'public');
                $paths[] = $path;
                $slides[$i]['layout_id'] = $layout->id;
            }
        } catch (Throwable $e) {
            $disk->delete($paths);
            $post->update(['status' => PostStatus::Failed, 'error' => 'Image rendering failed: '.$e->getMessage()]);

            return false;
        }

        $old = array_diff(array_filter([...($post->images ?? []), $post->image_path]), $paths);
        $disk->delete(array_values($old));

        $post->update([
            'slides' => $slides,
            'images' => $paths,
            'image_path' => $paths[0],
            'layout_id' => $slides[0]['layout_id'],
            'error' => null,
        ]);

        return true;
    }

    public function slideBody(FeedItem $item): ?string
    {
        $text = $item->summary ?: trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $item->body), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        if ($text === '' || mb_strtolower($text) === mb_strtolower($item->title)) {
            return null;
        }

        // Telegram posts: the title is the text's first line; don't repeat it.
        if ($item->title !== '' && str_starts_with($text, $item->title)) {
            $text = ltrim(mb_substr($text, mb_strlen($item->title)), " \n.:-—");
        }

        return $text === '' ? null : Str::limit($text, 220);
    }

    public function queue(Post $post): void
    {
        $post->update(['status' => PostStatus::Queued, 'error' => null]);
        PublishPost::dispatch($post);
    }
}
