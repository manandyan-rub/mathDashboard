<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One news event, reported by one or more feed items (often from different
 * feeds and in different languages).
 */
#[Fillable(['title', 'first_seen_at'])]
class Story extends Model
{
    protected function casts(): array
    {
        return ['first_seen_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(FeedItem::class)->orderBy('published_at')->orderBy('id');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }
}
