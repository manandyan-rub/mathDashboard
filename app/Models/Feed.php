<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'url', 'locale', 'body_selector', 'image_selector', 'active'])]
class Feed extends Model
{
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'last_checked_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(FeedItem::class);
    }

    public function rules(): HasMany
    {
        return $this->hasMany(Rule::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }
}
