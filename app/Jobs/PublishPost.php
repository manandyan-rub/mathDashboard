<?php

namespace App\Jobs;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Services\InstagramPublisher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

class PublishPost implements ShouldQueue
{
    use Queueable;

    /**
     * Attempts are only reused when the per-account lock is busy. Publishing
     * itself is never retried automatically: handle() only acts on Queued
     * posts and catches API errors, so a post Instagram may already have
     * accepted is never sent twice.
     */
    public int $tries = 10;

    public int $maxExceptions = 1;

    public int $timeout = 180;

    public function __construct(public Post $post) {}

    /** One publish per account at a time. */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('instagram-account-'.$this->post->instagram_account_id))->releaseAfter(30)->expireAfter(300)];
    }

    public function handle(InstagramPublisher $publisher): void
    {
        $post = $this->post->fresh(['instagramAccount']);

        if (! $post || $post->status !== PostStatus::Queued) {
            return;
        }

        $account = $post->instagramAccount;

        if (! $account->active) {
            $post->update(['status' => PostStatus::Failed, 'error' => 'The Instagram account is turned off.']);

            return;
        }

        $publishedToday = Post::query()
            ->where('instagram_account_id', $account->id)
            ->where('status', PostStatus::Published)
            ->where('published_at', '>=', now()->subDay())
            ->count();

        if ($publishedToday >= config('instagram.daily_limit')) {
            // Over the daily limit: try again in an hour, still queued.
            self::dispatch($post)->delay(now()->addHour());

            return;
        }

        if (! $post->image_path) {
            $post->update(['status' => PostStatus::Failed, 'error' => 'The post has no image.']);

            return;
        }

        $post->update(['status' => PostStatus::Publishing]);

        try {
            $result = $publisher->publishImage($account, $post->publicImageUrl(), $post->caption);

            $post->update([
                'status' => PostStatus::Published,
                'ig_media_id' => $result['id'],
                'permalink' => $result['permalink'],
                'published_at' => now(),
                'error' => null,
            ]);
        } catch (Throwable $e) {
            $post->update(['status' => PostStatus::Failed, 'error' => $e->getMessage()]);
        }
    }

    public function failed(?Throwable $e): void
    {
        $this->post->refresh();

        if (in_array($this->post->status, [PostStatus::Queued, PostStatus::Publishing], true)) {
            $this->post->update([
                'status' => PostStatus::Failed,
                'error' => 'The publish job stopped: '.($e?->getMessage() ?? 'unknown error').' Check Instagram before retrying, in case it was posted.',
            ]);
        }
    }
}
