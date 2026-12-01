<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Posts become a list of slides (1 = single image, 2–10 = carousel), each
 * with its own layout and text. Rules can let OpenAI design the slides.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->json('slides')->nullable()->after('caption')->comment('[{layout_id, title, body, image_url}]');
            $table->json('images')->nullable()->after('slides')->comment('Rendered JPEG paths, one per slide');
            $table->boolean('ai_designed')->default(false)->after('images');
        });

        DB::table('posts')->orderBy('id')->each(function ($post) {
            $item = DB::table('feed_items')->where('id', $post->feed_item_id)->first();

            DB::table('posts')->where('id', $post->id)->update([
                'slides' => json_encode([[
                    'layout_id' => $post->layout_id,
                    'title' => $post->slide_title ?: $item?->title,
                    'body' => $post->slide_body,
                    'image_url' => $item?->image_url,
                ]]),
                'images' => json_encode($post->image_path ? [$post->image_path] : []),
            ]);
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn(['slide_title', 'slide_body']);
        });

        Schema::table('rules', function (Blueprint $table) {
            $table->boolean('use_ai')->default(false)->after('auto_publish')->comment('Let OpenAI choose single or carousel and write the slides');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->string('slide_title', 500)->nullable();
            $table->text('slide_body')->nullable();
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn(['slides', 'images', 'ai_designed']);
        });

        Schema::table('rules', function (Blueprint $table) {
            $table->dropColumn('use_ai');
        });
    }
};
