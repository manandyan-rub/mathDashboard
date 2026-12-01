<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['guid', 'url', 'title', 'summary', 'body', 'image_url', 'photos', 'video_url', 'published_at'])]
class FeedItem extends Model
{
    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'photos' => 'array',
        ];
    }

    public function feed(): BelongsTo
    {
        return $this->belongsTo(Feed::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }
}
