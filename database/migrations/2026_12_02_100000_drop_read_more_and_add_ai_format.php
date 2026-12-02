<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1. Captions no longer end with "Read more: <link>" (links aren't clickable
 *    on Instagram anyway): removed from rule templates and from posts that
 *    are not published yet. Published posts are left as they went out.
 * 2. Rules can ask AI for a carousel every time (ai_format = carousel)
 *    instead of letting it choose (auto).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rules', function (Blueprint $table) {
            $table->string('ai_format', 16)->default('auto')->after('use_ai')->comment('auto (AI chooses) or carousel');
        });

        DB::table('rules')->where('caption_template', 'like', '%Read more%')->orderBy('id')->each(function ($rule) {
            DB::table('rules')->where('id', $rule->id)->update([
                'caption_template' => $this->clean(preg_replace('/^[ \t]*Read more:[ \t]*\{url\}[ \t]*$/mi', '', $rule->caption_template)),
            ]);
        });

        DB::table('posts')
            ->whereIn('status', ['pending', 'failed', 'queued', 'preparing'])
            ->where('caption', 'like', '%Read more:%')
            ->orderBy('id')
            ->each(function ($post) {
                DB::table('posts')->where('id', $post->id)->update([
                    'caption' => $this->clean(preg_replace('/^[ \t]*Read more:[ \t]*\S+[ \t]*$/mi', '', $post->caption)),
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('rules', fn (Blueprint $table) => $table->dropColumn('ai_format'));
    }

    private function clean(string $text): string
    {
        return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+\n/', "\n", $text)));
    }
};
