<?php

namespace App\Services;

use App\Models\FeedItem;
use App\Models\Rule;
use Illuminate\Support\Str;

class CaptionBuilder
{
    public const PLACEHOLDERS = ['{title}', '{summary}', '{url}', '{feed}', '{hashtags}'];

    /**
     * @param  string|null  $aiText  AI-written caption text; replaces {summary}
     * @param  list<string>  $aiTags  AI hashtags, added after the rule's own
     * @param  string|null  $aiTitle  AI-written headline; replaces {title}
     */
    public function build(FeedItem $item, ?Rule $rule, ?string $aiText = null, array $aiTags = [], ?string $aiTitle = null): string
    {
        $summary = $item->summary ?: ($item->body ? $this->text($item->body) : '');
        if (Str::lower($summary) === Str::lower($item->title)) {
            $summary = '';
        } elseif ($item->title !== '' && str_starts_with($summary, $item->title)) {
            // Telegram posts: the title is the text's first line; don't repeat it.
            $summary = ltrim(mb_substr($summary, mb_strlen($item->title)), " \n.:-—");
        }

        $caption = strtr($rule?->caption_template ?: Rule::DEFAULT_CAPTION, [
            '{title}' => filled($aiTitle) ? trim($aiTitle) : $item->title,
            '{summary}' => $aiText !== null ? trim($aiText) : Str::limit($summary, 600),
            '{url}' => $item->url,
            '{feed}' => $item->feed?->name ?? '',
            '{hashtags}' => $this->hashtags(trim(($rule?->hashtags ?? '').' '.implode(' ', $aiTags))),
        ]);

        // Collapse the gaps left by empty placeholders.
        $caption = trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+\n/', "\n", $caption)));

        return mb_substr($caption, 0, config('instagram.caption_max_length'));
    }

    public function hashtags(?string $tags): string
    {
        return collect(preg_split('/[\s,]+/u', (string) $tags, -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn (string $tag) => ltrim($tag, '#'))
            ->filter()
            ->unique(fn (string $tag) => mb_strtolower($tag))
            ->take(config('instagram.max_hashtags'))
            ->map(fn (string $tag) => '#'.$tag)
            ->implode(' ');
    }

    private function text(string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
