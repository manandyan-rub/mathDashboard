<?php

namespace App\Services;

use App\Enums\PostStatus;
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
    private const SLIDE_TITLE_MAX = 140;

    private const SLIDE_BODY_MAX = 220;

    public function __construct(
        private SlideRenderer $renderer,
        private CaptionBuilder $captions,
    ) {}

    /**
     * Creates the post for an item under a rule, unless that account already
     * has a post for this item. Auto-publish rules queue it immediately.
     */
    public function fromRule(FeedItem $item, Rule $rule): ?Post
    {
        $exists = Post::query()
            ->where('feed_item_id', $item->id)
            ->where('instagram_account_id', $rule->instagram_account_id)
            ->exists();

        if ($exists) {
            return null;
        }

        $post = Post::create([
            'feed_item_id' => $item->id,
            'rule_id' => $rule->id,
            'instagram_account_id' => $rule->instagram_account_id,
            'layout_id' => $rule->layout_id,
            'caption' => $this->captions->build($item, $rule),
            'status' => PostStatus::Pending,
        ]);

        if (! $this->renderImage($post)) {
            return $post;
        }

        if ($rule->auto_publish) {
            $this->queue($post);
        }

        return $post;
    }

    /** Draws (or redraws) the post image. Marks the post failed on error. */
    public function renderImage(Post $post, ?Layout $layout = null): bool
    {
        $post->loadMissing('feedItem.feed', 'layout', 'instagramAccount');
        $layout ??= $post->layout ?? Layout::query()->active()->first();

        try {
            if (! $layout) {
                throw new RuntimeException('No layout available. Add one on the Layouts page.');
            }

            $item = $post->feedItem;

            $jpeg = $this->renderer->render(
                template: $layout->template,
                title: $post->slide_title ?: Str::limit($item->title, self::SLIDE_TITLE_MAX),
                body: $layout->usesBody() ? ($post->slide_body ?? $this->slideBody($item)) : null,
                imageUrl: $item->image_url,
                brand: $post->instagramAccount?->brand ?: ($item->feed?->name ?? ''),
                grayscale: $layout->grayscale,
            );

            $disk = Storage::disk(config('instagram.image_disk'));
            $path = 'posts/'.$post->id.'-'.Str::random(8).'.jpg';
            $disk->put($path, $jpeg, 'public');

            if ($post->image_path && $post->image_path !== $path) {
                $disk->delete($post->image_path);
            }

            $post->update(['image_path' => $path, 'layout_id' => $layout->id, 'error' => null]);

            return true;
        } catch (Throwable $e) {
            $post->update(['status' => PostStatus::Failed, 'error' => 'Image rendering failed: '.$e->getMessage()]);

            return false;
        }
    }

    public function slideBody(FeedItem $item): ?string
    {
        $text = $item->summary ?: trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $item->body), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        if ($text === '' || mb_strtolower($text) === mb_strtolower($item->title)) {
            return null;
        }

        return Str::limit($text, self::SLIDE_BODY_MAX);
    }

    public function queue(Post $post): void
    {
        $post->update(['status' => PostStatus::Queued, 'error' => null]);
        PublishPost::dispatch($post);
    }
}
