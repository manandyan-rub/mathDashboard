<?php

namespace App\Services\Social;

use App\Models\InstagramAccount;

/** What each network supports, and the publisher for the newer ones. */
final class Platforms
{
    /**
     * label · video: can post videos · delete: the app can delete posts there ·
     * publisher: class for networks not handled by the Instagram/TikTok code.
     */
    public const ALL = [
        InstagramAccount::INSTAGRAM => ['label' => 'Instagram', 'video' => true, 'delete' => true],
        InstagramAccount::TIKTOK => ['label' => 'TikTok', 'video' => true, 'delete' => false],
        InstagramAccount::FACEBOOK => ['label' => 'Facebook', 'video' => true, 'delete' => true, 'publisher' => FacebookPublisher::class],
        InstagramAccount::THREADS => ['label' => 'Threads', 'video' => true, 'delete' => true, 'publisher' => ThreadsPublisher::class],
        InstagramAccount::TELEGRAM => ['label' => 'Telegram', 'video' => true, 'delete' => true, 'publisher' => TelegramPublisher::class],
        InstagramAccount::BLUESKY => ['label' => 'Bluesky', 'video' => false, 'delete' => true, 'publisher' => BlueskyPublisher::class],
        InstagramAccount::X => ['label' => 'X', 'video' => true, 'delete' => true, 'publisher' => XPublisher::class],
    ];

    /** Networks added from a form (the others sign in through their site). */
    public const MANUAL = [InstagramAccount::INSTAGRAM, InstagramAccount::FACEBOOK, InstagramAccount::THREADS, InstagramAccount::TELEGRAM, InstagramAccount::BLUESKY];

    public static function label(?string $platform): string
    {
        return self::ALL[$platform]['label'] ?? ucfirst((string) $platform);
    }

    public static function supportsVideo(?string $platform): bool
    {
        return (bool) (self::ALL[$platform]['video'] ?? false);
    }

    public static function canDelete(?string $platform): bool
    {
        return (bool) (self::ALL[$platform]['delete'] ?? false);
    }

    public static function publisher(?string $platform): ?Publisher
    {
        $class = self::ALL[$platform]['publisher'] ?? null;

        return $class ? app($class) : null;
    }
}
