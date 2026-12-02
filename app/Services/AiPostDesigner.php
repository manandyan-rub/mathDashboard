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
 * Sends an article to OpenAI and gets back an Instagram post design: a single
 * image or a carousel, which layout each slide uses (picked from the layouts'
 * "when to use" descriptions), the slide texts, the photo per slide, a caption
 * and hashtags — in the article's language.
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

    /**
     * @return array{format: string, caption: string, hashtags: list<string>, slides: list<array{layout_id: int, title: string, body: ?string, image_url: ?string}>}
     */
    /** AI chooses single or carousel. */
    public const AUTO = 'auto';

    /** Always a carousel of 3–8 slides (like cmsfly's "Generate Carousel"). */
    public const CAROUSEL = 'carousel';

    public function design(FeedItem $item, ?string $brand = null, string $format = self::AUTO): array
    {
        $format = $format === self::CAROUSEL ? self::CAROUSEL : self::AUTO;

        if (! $this->available()) {
            throw new RuntimeException('Set OPENAI_API_KEY in .env to use AI.');
        }

        $layouts = Layout::active()->orderBy('name')->get();
        if ($layouts->isEmpty()) {
            throw new RuntimeException('There are no active layouts.');
        }

        $photos = $this->photos($item);
        $language = self::LANGUAGES[$item->feed?->locale] ?? 'the same language as the article';

        $response = Http::withToken(config('services.openai.key'))
            ->baseUrl(rtrim(config('services.openai.base_url'), '/'))
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout(120)
            ->retry(2, 2000, fn ($e) => $e instanceof \Illuminate\Http\Client\ConnectionException, throw: false)
            ->post('/chat/completions', [
                'model' => config('services.openai.model'),
                'temperature' => 0.4,
                'messages' => [
                    ['role' => 'system', 'content' => $this->systemPrompt($language, $format)],
                    ['role' => 'user', 'content' => $this->userPrompt($item, $layouts, $photos, $brand)],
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

    private function systemPrompt(string $language, string $format = self::AUTO): string
    {
        $formatRules = $format === self::CAROUSEL
            ? <<<'RULES'
Make a CAROUSEL (format "carousel") of 3 to 8 slides — never a single image:
- Slide 1 is the cover: a short, strong headline that makes people swipe. Use a cover layout for it when there is one.
- The middle slides each carry one distinct point from the article: a fact, a number, a quote, a key moment, context or what it means.
- The last slide closes the story: the takeaway, what happens next, or a question for the audience. Use an outro layout for it when there is one.
- Use as many slides as the article really supports; short articles get 3 slides, rich ones up to 8.
RULES
            : <<<'RULES'
Decide the format:
- "single": one image. Use it for short news with one main fact.
- "carousel": 2 to 10 slides. Use it when the article has several distinct facts, numbers, quotes or steps that each deserve a slide. Most carousels have 3 to 6 slides; prefer a carousel when the article has enough substance.
RULES;

        return <<<PROMPT
You are the social media editor of a news account on Instagram. You turn one article into one Instagram post.

{$formatRules}

For every slide pick the layout whose description fits the slide's content, and follow that description exactly (for example, "first slide only" layouts go only on slide 1, quote layouts only hold real quotes from the article, score layouts put only the score in the title).

Rules:
- Write every text in {$language}.
- Use only facts that are in the article. Never invent quotes, numbers, names or results.
- Slide titles are short and punchy: at most about 70 characters. Slide bodies are at most about 220 characters; use null when the layout has no body or the slide needs none.
- Each slide adds something new; do not repeat the same sentence on several slides.
- Choose a photo by its number from the list, or null for no photo. The first photo is the article's main photo; prefer it for slide 1.
- The caption appears under the post title in the Instagram caption: 1 to 3 short paragraphs that make people want to swipe or read more. No links, no hashtags inside the caption.
- Give 3 to 8 relevant hashtags without the # sign, in the article's language or common English sports/news tags.
PROMPT;
    }

    /**
     * @param  list<array{url: string, alt: string}>  $photos
     */
    private function userPrompt(FeedItem $item, Collection $layouts, array $photos, ?string $brand): string
    {
        $text = $this->text($item->body ?: $item->summary ?: '');
        if (mb_strlen($text) < mb_strlen((string) $item->summary)) {
            $text = (string) $item->summary;
        }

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
            "ARTICLE TITLE:\n{$item->title}",
            $item->summary ? "SUMMARY:\n{$item->summary}" : null,
            "ARTICLE TEXT:\n".Str::limit($text, self::ARTICLE_MAX_CHARS),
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

        $slides = array_map(function (array $slide) use ($bySlug, $layouts, $photos) {
            $layout = $bySlug[$slide['layout'] ?? ''] ?? $layouts->first();
            $photo = $slide['photo'] ?? null;
            $body = isset($slide['body']) ? trim((string) $slide['body']) : null;

            return [
                'layout_id' => $layout->id,
                'title' => Str::limit(trim((string) ($slide['title'] ?? '')), PostFactory::SLIDE_TITLE_MAX),
                'body' => $layout->usesBody() && $body !== '' && $body !== null ? Str::limit($body, PostFactory::SLIDE_BODY_MAX) : null,
                'image_url' => is_int($photo) && isset($photos[$photo]) ? $photos[$photo]['url'] : null,
            ];
        }, $slides);

        return [
            'format' => count($slides) > 1 ? 'carousel' : 'single',
            'caption' => trim((string) ($design['caption'] ?? '')),
            'hashtags' => array_values(array_filter(array_map(fn ($t) => preg_replace('/[^\p{L}\p{N}_]/u', '', (string) $t), $design['hashtags'] ?? []))),
            'slides' => $slides,
        ];
    }

    /**
     * The main photo plus photos found in the article body.
     *
     * @return list<array{url: string, alt: string}>
     */
    private function photos(FeedItem $item): array
    {
        $photos = [];
        if ($item->image_url) {
            $photos[] = ['url' => $item->image_url, 'alt' => 'Main article photo'];
        }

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
            $photos[] = ['url' => $url, 'alt' => Str::limit(html_entity_decode($alt[1] ?? ''), 120)];
        }

        return array_slice(collect($photos)->unique('url')->values()->all(), 0, self::MAX_PHOTOS);
    }

    private function text(string $html): string
    {
        $html = preg_replace('#<(br|/p|/h\d|/li)\b[^>]*>#i', "\n", $html);

        return trim(preg_replace("/[ \t]+/u", ' ', preg_replace("/\n{2,}/", "\n", html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
    }
}
