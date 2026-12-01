<?php

namespace App\Services;

use App\Enums\PostStatus;
use App\Models\Post;
use Illuminate\Support\Facades\Storage;

/**
 * One downloaded video can be shared by several posts (one per account).
 * The file is deleted once none of them still needs it.
 */
class VideoStorage
{
    public static function release(?string $videoPath): void
    {
        if (! $videoPath) {
            return;
        }

        $stillNeeded = Post::query()
            ->where('video_path', $videoPath)
            ->whereIn('status', [PostStatus::Preparing, PostStatus::Pending, PostStatus::Queued, PostStatus::Publishing, PostStatus::Failed])
            ->exists();

        if (! $stillNeeded) {
            Storage::disk(config('instagram.image_disk'))->deleteDirectory(dirname($videoPath));
        }
    }
}
