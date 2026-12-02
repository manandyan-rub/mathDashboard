<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Choices made in the TikTok publish dialog (privacy, interactions, commercial content). */
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->json('tiktok_options')->nullable()->after('reel_error');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('tiktok_options');
        });
    }
};
