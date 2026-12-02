<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Voiceover reels made from a photo/carousel post: the post's slides as
 * scenes, a Gemini voice, an optional talking presenter and word-by-word
 * subtitles. The MP4 can be downloaded or posted as a Reel / TikTok video.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->string('reel_status', 16)->nullable()->after('video_meta')->comment('rendering, ready or failed');
            $table->string('reel_path')->nullable()->after('reel_status');
            $table->json('reel_settings')->nullable()->after('reel_path')->comment('script, voice, avatar, character');
            $table->text('reel_error')->nullable()->after('reel_settings');
        });
    }

    public function down(): void
    {
        Schema::table('posts', fn (Blueprint $table) => $table->dropColumn(['reel_status', 'reel_path', 'reel_settings', 'reel_error']));
    }
};
