<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feeds can be public Telegram channels (read from https://t.me/s/<channel>).
 * Channel posts can carry several photos (albums) and videos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feeds', function (Blueprint $table) {
            $table->string('type', 16)->default('rss')->after('name')->comment('rss or telegram');
        });

        Schema::table('feed_items', function (Blueprint $table) {
            $table->json('photos')->nullable()->after('image_url')->comment('All photos of the post (Telegram albums)');
            $table->string('video_url', 2048)->nullable()->after('photos')->comment('Page to download the video from (yt-dlp)');
        });

        Schema::table('rules', function (Blueprint $table) {
            $table->boolean('videos_as_reels')->default(true)->after('use_ai')->comment('Items with a video become a Reel / TikTok video');
        });
    }

    public function down(): void
    {
        Schema::table('feeds', fn (Blueprint $table) => $table->dropColumn('type'));
        Schema::table('feed_items', fn (Blueprint $table) => $table->dropColumn(['photos', 'video_url']));
        Schema::table('rules', fn (Blueprint $table) => $table->dropColumn('videos_as_reels'));
    }
};
