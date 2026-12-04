<?php

namespace App\Services\Social;

use App\Models\Post;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Helpers shared by the publishers. */
abstract class BasePublisher implements Publisher
{
    /**
     * The slide images as files: name, bytes and public URL.
     *
     * @return list<array{name: string, bytes: string, url: string}>
     */
    protected function imageFiles(Post $post, ?int $max = null): array
    {
        $disk = Storage::disk(config('instagram.image_disk'));
        $paths = $post->imagePaths();
        if ($max !== null) {
            $paths = array_slice($paths, 0, $max);
        }

        return array_map(function (string $path) use ($disk) {
            $bytes = $disk->get($path);
            if ($bytes === null) {
                throw new RuntimeException("The image {$path} is missing. Redraw the post.");
            }

            return ['name' => basename($path), 'bytes' => $bytes, 'url' => $disk->url($path)];
        }, $paths);
    }

    /** The downloaded video's bytes. */
    protected function videoBytes(Post $post): string
    {
        $bytes = $post->video_path ? Storage::disk(config('instagram.image_disk'))->get($post->video_path) : null;
        if ($bytes === null) {
            throw new RuntimeException('The video file is missing. Retry to download it again.');
        }

        return $bytes;
    }

    /** A note for the post when only some slides could be posted. */
    protected function slidesNote(Post $post, int $max, string $network): ?string
    {
        $total = count($post->imagePaths());

        return $total > $max ? "{$network} takes up to {$max} images, so slides ".($max + 1)."–{$total} were left out." : null;
    }

    protected function joinNotes(?string ...$notes): ?string
    {
        $notes = array_filter($notes);

        return $notes ? implode(' ', $notes) : null;
    }

    protected function check(Response $response, string $context, ?string $message = null): Response
    {
        if ($response->failed()) {
            throw new RuntimeException($context.': '.($message ?? "HTTP {$response->status()}"));
        }

        return $response;
    }
}
