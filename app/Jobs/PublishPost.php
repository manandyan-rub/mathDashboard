<?php

namespace App\Jobs;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Services\InstagramPublisher;
use App\Services\Social\Platforms;
use App\Services\TikTokPublisher;
use App\Services\VideoStorage;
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

    /** Videos can take minutes for Instagram/TikTok to process. */
    public int $timeout = 900;

    public function __construct(public Post $post) {}

    /** One publish per account at a time. */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('instagram-account-'.$this->post->instagram_account_id))->releaseAfter(30)->expireAfter(960)];
    }

    public function handle(InstagramPublisher $publisher, TikTokPublisher $tiktok): void
    {
        $post = $this->post->fresh(['instagramAccount', 'feedItem']);

        if (! $post || $post->status !== PostStatus::Queued) {
            return;
        }

        $account = $post->instagramAccount;

        if (! $account->active) {
            $post->update(['status' => PostStatus::Failed, 'error' => 'The account is turned off.']);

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

        if ($post->isVideo() ? ! $post->video_url : (! $post->image_path && empty($post->images))) {
            $post->update(['status' => PostStatus::Failed, 'error' => $post->isVideo() ? 'The video file is missing. Retry to download it again.' : 'The post has no image.']);

            return;
        }

        $post->update(['status' => PostStatus::Publishing]);

        try {
            $other = Platforms::publisher($account->platform);
            $urls = $post->isVideo() || $other ? [] : $post->publicImageUrls();
            if ($post->isVideo() && ! Platforms::supportsVideo($account->platform)) {
                throw new \RuntimeException(Platforms::label($account->platform).' video posts are not supported yet.');
            }

            $result = match (true) {
                $other !== null => $other->publish($account, $post),
                $post->isVideo() && $account->isTikTok() => $tiktok->publishVideo($account, $post->publicVideoUrl(), $post->caption, $post->video_meta['duration'] ?? null, $post->tiktok_options),
                $post->isVideo() => $publisher->publishReel($account, $post->publicVideoUrl(), $post->caption),
                $account->isTikTok() => $tiktok->publishPhotos(
                    $account,
                    $urls,
                    (string) ($post->slides[0]['title'] ?? $post->display_title),
                    $post->caption,
                    $post->tiktok_options,
                ),
                count($urls) > 1 => $publisher->publishCarousel($account, $urls, $post->caption),
                default => $publisher->publishImage($account, $urls[0], $post->caption),
            };

            $post->update([
                'status' => PostStatus::Published,
                'ig_media_id' => $result['id'],
                'permalink' => $result['permalink'],
                'published_at' => now(),
                'error' => $result['note'] ?? null,
            ]);

            // Delete the downloaded video once every account sharing it has it.
            VideoStorage::release($post->video_path);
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
                'error' => 'The publish job stopped: '.($e?->getMessage() ?? 'unknown error').' Check '.($this->post->instagramAccount?->platformLabel() ?? 'the network').' before retrying, in case it was posted.',
            ]);
        }
    }
}
