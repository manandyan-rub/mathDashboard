<?php

namespace App\Jobs;

use App\Models\Post;
use App\Services\PostFactory;
use App\Services\Reels\ReelRenderer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Makes the voiceover reel of a post from its slides (see ReelRenderer). */
class RenderReel implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public int $postId) {}

    public function handle(ReelRenderer $renderer, PostFactory $factory): void
    {
        $post = Post::find($this->postId);
        if (! $post || $post->reel_status !== 'rendering') {
            return;
        }

        $disk = Storage::disk(config('instagram.image_disk'));
        $work = storage_path('app/private/reel-work/'.Str::uuid());
        File::ensureDirectoryExists($work);

        try {
            // The slides as they look now (draws them if needed).
            if (empty($post->images) || collect($post->images)->contains(fn ($p) => ! $disk->exists($p))) {
                $factory->renderSlides($post);
                $post->refresh();
            }

            $slides = [];
            foreach ($post->images as $i => $path) {
                file_put_contents($slides[] = "{$work}/slide{$i}.jpg", $disk->get($path));
            }

            $settings = $post->reel_settings ?? [];
            $output = $renderer->render(
                $slides,
                (string) ($settings['script'] ?? ''),
                (string) ($settings['voice'] ?? 'Kore'),
                (bool) ($settings['presenter'] ?? true),
                $settings['character'] ?? null,
                $work,
            );

            $path = 'posts/reels/'.$post->id.'-'.Str::random(8).'.mp4';
            $disk->put($path, fopen($output, 'r'), 'public');
            if ($post->reel_path && $post->reel_path !== $path) {
                $disk->delete($post->reel_path);
            }

            // A note (e.g. "used the built-in presenter") is kept with the finished reel.
            $post->update(['reel_status' => 'ready', 'reel_path' => $path, 'reel_error' => app(\App\Services\Reels\ReelPresenter::class)->note]);
        } catch (Throwable $e) {
            $post->update(['reel_status' => 'failed', 'reel_error' => $e->getMessage()]);
        } finally {
            File::deleteDirectory($work);
        }
    }

    public function failed(?Throwable $e): void
    {
        Post::whereKey($this->postId)->where('reel_status', 'rendering')
            ->update(['reel_status' => 'failed', 'reel_error' => 'Making the reel stopped: '.($e?->getMessage() ?? 'timed out')]);
    }
}
