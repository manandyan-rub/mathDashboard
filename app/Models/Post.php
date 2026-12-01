<?php

namespace App\Models;

use App\Enums\PostStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable(['feed_item_id', 'rule_id', 'instagram_account_id', 'layout_id', 'caption', 'slide_title', 'slide_body', 'image_path', 'status', 'ig_media_id', 'permalink', 'error', 'published_at'])]
class Post extends Model
{
    protected $appends = ['image_url'];

    protected function casts(): array
    {
        return [
            'status' => PostStatus::class,
            'published_at' => 'datetime',
        ];
    }

    public function feedItem(): BelongsTo
    {
        return $this->belongsTo(FeedItem::class);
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

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path
            ? Storage::disk(config('instagram.image_disk'))->url($this->image_path).'?v='.$this->updated_at?->timestamp
            : null;
    }

    /** The URL Instagram downloads the image from — must be reachable from the internet. */
    public function publicImageUrl(): string
    {
        return Storage::disk(config('instagram.image_disk'))->url($this->image_path);
    }
}
