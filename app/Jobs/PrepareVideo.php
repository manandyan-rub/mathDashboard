<?php

namespace App\Jobs;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Services\PostFactory;
use App\Services\VideoDownloader;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Downloads the video once for a group of posts (one per account),
 * converts it to a vertical MP4, stores it where Instagram and TikTok can
 * fetch it, then sends each post to approval or straight to publishing.
 */
class PrepareVideo implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    /** @param  list<int>  $postIds */
    public function __construct(public array $postIds, public bool $autoPublish) {}

    public function handle(VideoDownloader $downloader, PostFactory $factory): void
    {
        $posts = Post::query()->whereIn('id', $this->postIds)->where('status', PostStatus::Preparing)->get();
        if ($posts->isEmpty()) {
            return;
        }

        $work = storage_path('app/private/video-work/'.Str::uuid());
        File::ensureDirectoryExists($work);

        try {
            $source = $downloader->download($posts->first()->source_url, $work);
            $downloader->toVertical($source, "{$work}/video.mp4");
            $downloader->thumbnail("{$work}/video.mp4", "{$work}/cover.jpg");
            $meta = [...$downloader->probe("{$work}/video.mp4"), 'size' => filesize("{$work}/video.mp4")];

            // Inside posts/ so the URL prefix verified for TikTok covers videos too.
            $folder = 'posts/videos/'.Str::uuid();
            $disk = Storage::disk(config('instagram.image_disk'));
            $disk->putFileAs($folder, "{$work}/video.mp4", 'video.mp4', 'public');
            $cover = is_file("{$work}/cover.jpg") ? $disk->putFileAs($folder, "{$work}/cover.jpg", 'cover.jpg', 'public') : null;

            foreach ($posts as $post) {
                $post->update([
                    'video_path' => "{$folder}/video.mp4",
                    'video_meta' => $meta,
                    'image_path' => $cover,
                    'images' => $cover ? [$cover] : [],
                    'status' => PostStatus::Pending,
                    'error' => null,
                ]);

                if ($this->autoPublish) {
                    $factory->queue($post);
                }
            }
        } catch (Throwable $e) {
            $posts->each->update(['status' => PostStatus::Failed, 'error' => $e->getMessage()]);
        } finally {
            File::deleteDirectory($work);
        }
    }

    public function failed(?Throwable $e): void
    {
        Post::query()->whereIn('id', $this->postIds)->where('status', PostStatus::Preparing)
            ->update(['status' => PostStatus::Failed, 'error' => 'Preparing the video stopped: '.($e?->getMessage() ?? 'timed out').'.']);
    }
}
