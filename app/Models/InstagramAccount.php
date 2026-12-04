<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A social account posts are published to (`platform`): Instagram, TikTok,
 * Facebook Page, Threads, Telegram channel, Bluesky or X. The name is
 * historical; `ig_user_id` holds each network's account ID (TikTok open_id,
 * Page ID, Threads user ID, Telegram chat ID, Bluesky DID, X user ID).
 */
#[Fillable(['platform', 'name', 'ig_user_id', 'access_token', 'refresh_token', 'username', 'brand', 'token_expires_at', 'refresh_expires_at', 'settings', 'active'])]
#[Hidden(['access_token', 'refresh_token'])]
class InstagramAccount extends Model
{
    public const INSTAGRAM = 'instagram';

    public const TIKTOK = 'tiktok';

    public const FACEBOOK = 'facebook';

    public const THREADS = 'threads';

    public const TELEGRAM = 'telegram';

    public const BLUESKY = 'bluesky';

    public const X = 'x';

    protected $attributes = ['platform' => self::INSTAGRAM];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'refresh_expires_at' => 'datetime',
            'settings' => 'array',
            'active' => 'boolean',
        ];
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function isTikTok(): bool
    {
        return $this->platform === self::TIKTOK;
    }

    public function platformLabel(): string
    {
        return \App\Services\Social\Platforms::label($this->platform);
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings, $key, $default);
    }

    /**
     * The name shown in the :brand spot of every image: the "Brand on
     * images" field if set, otherwise the account's username.
     */
    public function brandName(): string
    {
        return $this->brand ?: ($this->username ?: $this->name);
    }

    /** Brand for layout previews: the first active account's. */
    public static function previewBrand(): string
    {
        return static::query()->where('active', true)->orderBy('id')->first()?->brandName() ?? 'your_account';
    }
}
