<?php

namespace App\Services;

use App\Models\FeedItem;
use App\Models\Layout;
use App\Models\Post;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Sends an article — or several articles about the same story — to OpenAI
 * and gets back an original Instagram post design: a single image or a
 * carousel, which layout each slide uses (picked from the layouts' "when to
 * use" descriptions), the slide texts, the photo per slide, a headline, a
 * caption, hashtags and the post's angle — in the main source's language.
 *
 * The prompt is written for Instagram's originality rules: own words, an
 * angle beyond the sources, and few publisher photos (none on the cover by
 * default).
 */
class AiPostDesigner
{
    private const ARTICLE_MAX_CHARS = 9000;

    private const MAX_PHOTOS = 6;

    private const LANGUAGES = ['hy' => 'Armenian', 'en' => 'English', 'ru' => 'Russian'];

    public function available(): bool
    {
        return filled(config('services.openai.key'));
    }

    /** AI chooses single or carousel. */
    public const AUTO = 'auto';

    /** Always a carousel of 3–8 slides (like cmsfly's "Generate Carousel"). */
    public const CAROUSEL = 'carousel';

    /**
     * Designs a post from one article, or from several articles about the
     * same story (the first one is the main source and sets the language).
     *
     * @param  FeedItem|iterable<FeedItem>  $sources
     * @return array{format: string, headline: string, angle: string, caption: string, hashtags: list<string>, slides: list<array{layout_id: int, title: string, body: ?string, image_url: ?string}>}
     */
    public function design(FeedItem|iterable $sources, ?string $brand = null, string $format = self::AUTO): array
    {
        $sources = collect($sources instanceof FeedItem ? [$sources] : $sources)->values();
        if ($sources->isEmpty()) {
            throw new RuntimeException('No article to design a post from.');
        }
        $item = $sources->first();

        $format = $format === self::CAROUSEL ? self::CAROUSEL : self::AUTO;

        if (! $this->available()) {
            throw new RuntimeException('Set OPENAI_API_KEY in .env to use AI.');
        }

        $layouts = Layout::active()->orderBy('name')->get();
        if ($layouts->isEmpty()) {
            throw new RuntimeException('There are no active layouts.');
        }

        $photos = $this->photos($sources);
        $language = self::LANGUAGES[$item->feed?->locale] ?? 'the same language as the article';

        $response = Http::withToken(config('services.openai.key'))
            ->baseUrl(rtrim(config('services.openai.base_url'), '/'))
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout(120)
            ->retry(2, 2000, fn ($e) => $e instanceof \Illuminate\Http\Client\ConnectionException, throw: false)
            ->post('/chat/completions', [
                'model' => config('services.openai.model'),
                'temperature' => 0.6,
                'messages' => [
                    ['role' => 'system', 'content' => $this->systemPrompt($language, $format, $sources->count())],
                    ['role' => 'user', 'content' => $this->userPrompt($sources, $layouts, $photos, $brand)],
                ],
                'response_format' => [
                    'type' => 'json_schema',
                    'json_schema' => ['name' => 'instagram_post', 'strict' => true, 'schema' => $this->schema($layouts, $format)],
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('OpenAI: '.($response->json('error.message') ?? 'HTTP '.$response->status()));
        }

        $message = $response->json('choices.0.message');
        if (! empty($message['refusal'])) {
            throw new RuntimeException('OpenAI refused: '.$message['refusal']);
        }

        $design = json_decode((string) ($message['content'] ?? ''), true);
        if (! is_array($design) || empty($design['slides'])) {
            throw new RuntimeException('OpenAI returned no slides.');
        }

        return $this->normalize($design, $layouts, $photos);
    }

    private function systemPrompt(string $language, string $format = self::AUTO, int $sourceCount = 1): string
    {
        $formatRules = $format === self::CAROUSEL
            ? <<<'RULES'
Make a CAROUSEL (format "carousel") of 3 to 8 slides — never a single image:
- Slide 1 is the cover: your own short, strong headline that makes people swipe. Use a cover layout for it when there is one.
- The middle slides each carry one distinct point: a fact, a number made easy to grasp, a quote, a key moment.
- One slide must answer "why does this matter?" for the reader: the consequence, the context, or what changes for them.
- The last slide closes the story: the takeaway, what happens next, or a question for the audience. Use an outro layout for it when there is one.
- Use as many slides as the sources really support; thin material gets 3 slides, rich material up to 8.
RULES
            : <<<'RULES'
Decide the format:
- "single": one image. Use it only for short news with one main fact; its text must still carry your angle.
- "carousel": 2 to 10 slides. Prefer it whenever there is enough substance: one point per slide, one slide that answers "why does this matter?", and a last slide with the takeaway or a question for the audience. Most carousels have 3 to 6 slides.
RULES;

        $sourceRules = $sourceCount > 1
            ? "You get {$sourceCount} SOURCES about the same story, possibly in different languages. Combine them into one post: merge what they agree on, point out what only one source reports (\"according to …\" with the outlet's name) and where they differ. Never just retell one source."
            : 'You get one SOURCE article. Do not just retell it: give the reader something the article does not hand them directly — the key point in plain words, a number put in perspective, the context, or what it means for them.';

        $coverPhoto = config('services.openai.cover_photo')
            ? 'You may use a photo on slide 1.'
            : 'Slide 1 has no photo (photo null): the cover is text only. Pick a cover layout that looks good without a photo.';

        return <<<PROMPT
You are the editor of an original news account on Instagram. Instagram hides accounts that only repost other people's content, so every post must be clearly your own work: your own words, your own structure, your own angle. Facts come only from the sources.

{$sourceRules}

{$formatRules}

For every slide pick the layout whose description fits the slide's content, and follow that description exactly (for example, "first slide only" layouts go only on slide 1, quote layouts only hold real quotes from a source, score layouts put only the score in the title).

Rules:
- Write every text in {$language}.
- Use only facts that are in the sources. Never invent quotes, numbers, names or results. Explaining why something matters is fine; adding new facts is not.
- Write in your own words. Never copy a sentence from a source; quotes are the only exception, and only as quotes.
- "angle": one sentence (for the editor, not shown to readers) saying what this post adds beyond the sources.
- "headline": your own headline for the caption's first line, at most about 90 characters. Do not reuse a source's headline.
- Slide titles are short and punchy: at most about 70 characters. Slide bodies are at most about 220 characters; use null when the layout has no body or the slide needs none.
- Each slide adds something new; do not repeat the same sentence on several slides.
- Photos belong to the publishers, so use them sparingly: null (no photo) is the default. {$coverPhoto} Use a photo on a later slide only when it shows something the text cannot.
- The caption appears under the headline: 1 to 3 short paragraphs in your own words that make people want to swipe, save or share. End with a question or a reason to follow when it fits. No links, no hashtags inside the caption.
- Give 3 to 8 relevant hashtags without the # sign, in the post's language or common English news tags.
PROMPT;
    }

    /**
     * @param  Collection<int, FeedItem>  $sources
     * @param  list<array{url: string, alt: string}>  $photos
     */
    private function userPrompt(Collection $sources, Collection $layouts, array $photos, ?string $brand): string
    {
        $budget = max(1500, intdiv(self::ARTICLE_MAX_CHARS, $sources->count()));

        $sourceBlocks = $sources->map(function (FeedItem $item, int $n) use ($budget) {
            $text = $this->text($item->body ?: $item->summary ?: '');
            if (mb_strlen($text) < mb_strlen((string) $item->summary)) {
                $text = (string) $item->summary;
            }

            return implode("\n", array_filter([
                'SOURCE '.($n + 1).($item->feed?->name ? " ({$item->feed->name})" : '').':',
                "TITLE: {$item->title}",
                $item->summary ? 'SUMMARY: '.Str::limit($this->text($item->summary), 600) : null,
                "TEXT:\n".Str::limit($text, $budget),
            ]));
        })->implode("\n\n");

        $layoutList = $layouts->map(fn (Layout $l) => sprintf(
            '- %s ("%s"; fields: title%s%s): %s',
            $l->slug,
            $l->name,
            $l->usesBody() ? ', body' : '',
            str_contains($l->template, ':image') ? ', photo' : '',
            $l->description ?: 'No description.',
        ))->implode("\n");

        $photoList = $photos
            ? collect($photos)->map(fn ($p, $i) => "{$i}: ".($p['alt'] ?: 'no description'))->implode("\n")
            : 'No photos.';

        return implode("\n\n", array_filter([
            $sourceBlocks,
            $brand ? "ACCOUNT NAME: {$brand}" : null,
            "AVAILABLE LAYOUTS:\n{$layoutList}",
            "AVAILABLE PHOTOS (number: description):\n{$photoList}",
        ]));
    }

    private function schema(Collection $layouts, string $format = self::AUTO): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['format', 'caption', 'hashtags', 'slides'],
            'properties' => [
                'format' => ['type' => 'string', 'enum' => $format === self::CAROUSEL ? ['carousel'] : ['single', 'carousel']],
                'caption' => ['type' => 'string'],
                'hashtags' => ['type' => 'array', 'items' => ['type' => 'string']],
                'slides' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['layout', 'title', 'body', 'photo'],
                        'properties' => [
                            'layout' => ['type' => 'string', 'enum' => $layouts->pluck('slug')->values()->all()],
                            'title' => ['type' => 'string'],
                            'body' => ['type' => ['string', 'null']],
                            'photo' => ['type' => ['integer', 'null']],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Checks the answer against what the app can actually draw and post.
     *
     * @param  list<array{url: string, alt: string}>  $photos
     */
    private function normalize(array $design, Collection $layouts, array $photos): array
    {
        $bySlug = $layouts->keyBy('slug');
        $slides = array_values($design['slides']);
        $slides = ($design['format'] ?? 'single') === 'single' ? array_slice($slides, 0, 1) : array_slice($slides, 0, Post::MAX_SLIDES);

        $coverPhoto = (bool) config('services.openai.cover_photo');

        $slides = array_map(function (array $slide, int $i) use ($bySlug, $layouts, $photos, $coverPhoto) {
            $layout = $bySlug[$slide['layout'] ?? ''] ?? $layouts->first();
            $photo = $i === 0 && ! $coverPhoto ? null : ($slide['photo'] ?? null);
            $body = isset($slide['body']) ? trim((string) $slide['body']) : null;

            return [
                'layout_id' => $layout->id,
                'title' => Str::limit(trim((string) ($slide['title'] ?? '')), PostFactory::SLIDE_TITLE_MAX),
                'body' => $layout->usesBody() && $body !== '' && $body !== null ? Str::limit($body, PostFactory::SLIDE_BODY_MAX) : null,
                'image_url' => is_int($photo) && isset($photos[$photo]) ? $photos[$photo]['url'] : null,
            ];
        }, $slides, array_keys($slides));

        return [
            'format' => count($slides) > 1 ? 'carousel' : 'single',
            'headline' => Str::limit(trim((string) ($design['headline'] ?? '')), 200, ''),
            'angle' => Str::limit(trim((string) ($design['angle'] ?? '')), 480),
            'caption' => trim((string) ($design['caption'] ?? '')),
            'hashtags' => array_values(array_filter(array_map(fn ($t) => preg_replace('/[^\p{L}\p{N}_]/u', '', (string) $t), $design['hashtags'] ?? []))),
            'slides' => $slides,
        ];
    }

    /**
     * The photos of every source: each main photo, then photos found in the
     * article bodies.
     *
     * @param  Collection<int, FeedItem>  $sources
     * @return list<array{url: string, alt: string}>
     */
    private function photos(Collection $sources): array
    {
        $multi = $sources->count() > 1;
        $label = fn (int $n, string $alt) => ($multi ? 'Source '.($n + 1).': ' : '').$alt;

        $photos = [];
        foreach ($sources as $n => $item) {
            if ($item->image_url) {
                $photos[] = ['url' => $item->image_url, 'alt' => $label($n, 'main article photo')];
            }
        }

        foreach ($sources as $n => $item) {
            preg_match_all('/<img\b[^>]*>/i', (string) $item->body, $tags);
            foreach ($tags[0] as $tag) {
                if (! preg_match('/\b(?:data-src|src)=["\']([^"\']+)["\']/i', $tag, $src)) {
                    continue;
                }
                $url = ImageUrlUpgrader::upgrade(UrlResolver::resolve($item->url, html_entity_decode($src[1])));
                if (! preg_match('#^https?://#i', $url) || preg_match('#\.(svg|gif)(\?|$)|logo|icon|avatar|sprite|pixel#i', $url)) {
                    continue;
                }
                preg_match('/\balt=["\']([^"\']*)["\']/i', $tag, $alt);
                $photos[] = ['url' => $url, 'alt' => $label($n, Str::limit(html_entity_decode($alt[1] ?? ''), 120) ?: 'no description')];
            }
        }

        return array_slice(collect($photos)->unique('url')->values()->all(), 0, self::MAX_PHOTOS);
    }

    private function text(string $html): string
    {
        $html = preg_replace('#<(br|/p|/h\d|/li)\b[^>]*>#i', "\n", $html);

        return trim(preg_replace("/[ \t]+/u", ' ', preg_replace("/\n{2,}/", "\n", html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
    }
}
