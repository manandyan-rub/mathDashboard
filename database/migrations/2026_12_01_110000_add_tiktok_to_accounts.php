<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The accounts table (still called instagram_accounts) now holds every
 * social account. For TikTok, ig_user_id stores the TikTok open_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instagram_accounts', function (Blueprint $table) {
            $table->string('platform', 16)->default('instagram')->after('id')->index();
            $table->text('refresh_token')->nullable()->after('access_token');
            $table->timestamp('refresh_expires_at')->nullable()->after('token_expires_at');
            $table->json('settings')->nullable()->after('refresh_expires_at')->comment('TikTok: privacy_level, privacy_options, disable_comment, auto_add_music, avatar_url');
        });
    }

    public function down(): void
    {
        Schema::table('instagram_accounts', function (Blueprint $table) {
            $table->dropColumn(['platform', 'refresh_token', 'refresh_expires_at', 'settings']);
        });
    }
};
