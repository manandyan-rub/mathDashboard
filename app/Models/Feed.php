<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'type', 'url', 'locale', 'body_selector', 'image_selector', 'active'])]
class Feed extends Model
{
    public const RSS = 'rss';

    public const TELEGRAM = 'telegram';

    protected $attributes = ['type' => self::RSS];

    public function isTelegram(): bool
    {
        return $this->type === self::TELEGRAM;
    }

    /** The channel username of a Telegram feed (from https://t.me/s/<name>). */
    public function telegramChannel(): ?string
    {
        return $this->isTelegram() ? basename(parse_url($this->url, PHP_URL_PATH) ?: '') : null;
    }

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
