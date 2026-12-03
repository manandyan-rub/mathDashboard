<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Story grouping: articles about the same event, from any feed, are grouped
 * into one story (matched with OpenAI embeddings), and rules with
 * "group_stories" make one post per story that combines all its sources.
 *
 * Posts also keep the AI's "angle": one sentence on what the post adds
 * beyond the sources (Instagram's originality rules reward added value).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stories', function (Blueprint $table) {
            $table->id();
            $table->string('title', 1024);
            $table->timestamp('first_seen_at')->index();
            $table->timestamps();
        });

        Schema::table('feed_items', function (Blueprint $table) {
            $table->foreignId('story_id')->nullable()->after('feed_id')->constrained()->nullOnDelete();
            $table->longText('embedding')->nullable()->comment('JSON list of floats (unit length), for story matching');
        });

        Schema::table('rules', function (Blueprint $table) {
            $table->boolean('group_stories')->default(false)->after('ai_format')
                ->comment('Wait for other sources on the same story, then make one AI post from all of them');
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->foreignId('story_id')->nullable()->after('feed_item_id')->constrained()->nullOnDelete();
            $table->string('ai_angle', 500)->nullable()->after('ai_designed');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('story_id');
            $table->dropColumn('ai_angle');
        });
        Schema::table('rules', fn (Blueprint $table) => $table->dropColumn('group_stories'));
        Schema::table('feed_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('story_id');
            $table->dropColumn('embedding');
        });
        Schema::dropIfExists('stories');
    }
};
