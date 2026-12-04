<?php

namespace App\Models;

use App\Enums\PostStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * An Instagram post made from a feed item. `slides` holds one entry for a
 * single-image post or 2–10 for a carousel: {layout_id, title, body, image_url}.
 * `images` holds the rendered JPEG of each slide, in the same order.
 */
#[Fillable(['feed_item_id', 'story_id', 'rule_id', 'instagram_account_id', 'layout_id', 'media_type', 'title', 'source_url', 'video_path', 'video_meta', 'reel_status', 'reel_path', 'reel_settings', 'reel_error', 'tiktok_options', 'caption', 'slides', 'images', 'ai_designed', 'ai_angle', 'image_path', 'status', 'ig_media_id', 'permalink', 'error', 'published_at'])]
class Post extends Model
{
    public const MAX_SLIDES = 10;

    public const IMAGE = 'image';

    public const VIDEO = 'video';

    protected $attributes = ['media_type' => self::IMAGE];

    protected $appends = ['image_url', 'image_urls', 'video_url', 'display_title', 'reel_url'];

    protected function casts(): array
    {
        return [
            'status' => PostStatus::class,
            'published_at' => 'datetime',
            'slides' => 'array',
            'images' => 'array',
            'ai_designed' => 'boolean',
            'video_meta' => 'array',
            'reel_settings' => 'array',
            'tiktok_options' => 'array',
        ];
    }

    public function feedItem(): BelongsTo
    {
        return $this->belongsTo(FeedItem::class);
    }

    public function story(): BelongsTo
    {
        return $this->belongsTo(Story::class);
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(Rule::class);
    }

    public function instagramAccount(): BelongsTo
    {
        return $this->belongsTo(InstagramAccount::class);
    }

    public function layout(): BelongsTo
    {
        return $this->belongsTo(Layout::class);
    }

    public function isVideo(): bool
    {
        return $this->media_type === self::VIDEO;
    }

    /** The video for showing in the app, while the file is still kept. */
    public function getVideoUrlAttribute(): ?string
    {
        if (! $this->video_path || ! Storage::disk(config('instagram.image_disk'))->exists($this->video_path)) {
            return null;
        }

        return $this->displayUrl($this->video_path);
    }

    /** The voiceover reel made from this post's slides, for watching in the app. */
    public function getReelUrlAttribute(): ?string
    {
        return $this->reel_status === 'ready' && $this->reel_path && Storage::disk(config('instagram.image_disk'))->exists($this->reel_path)
            ? $this->displayUrl($this->reel_path)
            : null;
    }

    /** The URL Instagram/TikTok download the video from. */
    public function publicVideoUrl(): string
    {
        return Storage::disk(config('instagram.image_disk'))->url($this->video_path);
    }

    public function getDisplayTitleAttribute(): string
    {
        return $this->feedItem?->title ?? $this->title ?? \Illuminate\Support\Str::limit(strtok((string) $this->caption, "\n"), 120);
    }

    public function isCarousel(): bool
    {
        return count($this->images ?? []) > 1;
    }

    /** Cover image, for lists. */
    public function getImageUrlAttribute(): ?string
    {
        return $this->image_urls[0] ?? null;
    }

    /** One URL per slide, for showing in the app. */
    public function getImageUrlsAttribute(): array
    {
        $paths = $this->images ?: array_filter([$this->image_path]);

        return array_values(array_map(fn (string $path) => $this->displayUrl($path), $paths));
    }

    /** Storage paths of the slide images, in order. */
    public function imagePaths(): array
    {
        return array_values($this->images ?: array_filter([$this->image_path]));
    }

    /** The URLs Instagram downloads the images from — must be reachable from the internet. */
    public function publicImageUrls(): array
    {
        $disk = Storage::disk(config('instagram.image_disk'));
        $paths = $this->images ?: array_filter([$this->image_path]);

        return array_values(array_map(fn (string $path) => $disk->url($path), $paths));
    }

    public function publicImageUrl(): string
    {
        return $this->publicImageUrls()[0];
    }

    /**
     * For the local "public" disk, a relative /storage/... link, so the app
     * shows images from whatever address it is opened on. (Through a free
     * ngrok address, browsers get a warning page instead of the image.)
     */
    private function displayUrl(string $path): string
    {
        $disk = config('instagram.image_disk');
        $url = Storage::disk($disk)->url($path);

        if (config("filesystems.disks.{$disk}.driver") === 'local') {
            $url = parse_url($url, PHP_URL_PATH) ?: $url;
        }

        return $url.'?v='.$this->updated_at?->timestamp;
    }
}
