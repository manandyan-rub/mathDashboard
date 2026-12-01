<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Video posts (Instagram Reels, TikTok videos) made from a pasted link.
 * They have no feed item, so feed_item_id becomes optional.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->unsignedBigInteger('feed_item_id')->nullable()->change();
            $table->string('media_type', 8)->default('image')->after('instagram_account_id')->comment('image (photo/carousel) or video (Reel/TikTok)');
            $table->string('title', 500)->nullable()->after('media_type')->comment('For posts without a feed item');
            $table->string('source_url', 2048)->nullable()->after('title')->comment('Video page the video was downloaded from');
            $table->string('video_path')->nullable()->after('images')->comment('Converted MP4 on the image disk; removed after publishing');
            $table->json('video_meta')->nullable()->after('video_path')->comment('duration, width, height, size');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn(['media_type', 'title', 'source_url', 'video_path', 'video_meta']);
        });
    }
};
