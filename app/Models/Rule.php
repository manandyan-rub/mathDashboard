<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "New item from this feed → render with this layout → post to this account."
 */
#[Fillable(['name', 'feed_id', 'instagram_account_id', 'layout_id', 'auto_publish', 'use_ai', 'ai_format', 'group_stories', 'videos_as_reels', 'caption_template', 'hashtags', 'active'])]
class Rule extends Model
{
    public const DEFAULT_CAPTION = "{title}\n\n{summary}\n\n{hashtags}";

    protected function casts(): array
    {
        return [
            'auto_publish' => 'boolean',
            'use_ai' => 'boolean',
            'group_stories' => 'boolean',
            'videos_as_reels' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function feed(): BelongsTo
    {
        return $this->belongsTo(Feed::class);
    }

    public function instagramAccount(): BelongsTo
    {
        return $this->belongsTo(InstagramAccount::class);
    }

    public function layout(): BelongsTo
    {
        return $this->belongsTo(Layout::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }
}
