<?php

namespace App\Http\Controllers;

use App\Enums\PostStatus;
use App\Jobs\RenderReel;
use App\Models\InstagramAccount;
use App\Models\Post;
use App\Services\Gemini;
use App\Services\Reels\ReelRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Voiceover reels made from a post's slides: Gemini writes the script and
 * speaks it, a talking presenter is optional, and the MP4 can be downloaded
 * or posted as an Instagram Reel / TikTok video.
 */
class ReelController extends Controller
{
    private const LANGUAGES = ['hy' => 'Armenian', 'en' => 'English', 'ru' => 'Russian'];

    /** Gemini writes a short narration from the slides and the article. */
    public function script(Post $post, Gemini $gemini): JsonResponse
    {
        abort_if($post->isVideo(), 422);

        $item = $post->feedItem;
        $slides = collect($post->slides ?? [])
            ->map(fn (array $s, int $i) => 'Slide '.($i + 1).': '.trim(($s['title'] ?? '').' — '.($s['body'] ?? ''), ' —'))
            ->implode("\n");
        $article = $item ? Str::limit(trim(strip_tags((string) ($item->summary ?: $item->body))), 2500) : '';
        $language = self::LANGUAGES[$item?->feed?->locale] ?? 'the language of the slides';

        $prompt = <<<PROMPT
Write the voiceover for a 15–30 second vertical news video (Instagram Reel / TikTok). A presenter reads it aloud while these slides are shown in order:

{$slides}

Article:
{$article}

Rules:
- Write in {$language}.
- 40 to 70 words. Short, spoken sentences. Start with a hook that makes people keep watching.
- Follow the order of the slides.
- Use only facts from the slides and the article; never invent anything.
- No hashtags, emojis, links, stage directions or quotation marks around the whole text.
- Reply with the voiceover text only.
PROMPT;

        try {
            $script = trim($gemini->text($prompt), " \n\"'«»");
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['script' => $script]);
    }

    /** Saves the reel settings and starts making the video in the background. */
    public function store(Request $request, Post $post, Gemini $gemini): RedirectResponse
    {
        abort_if($post->isVideo(), 422);

        $data = $request->validate([
            'script' => ['required', 'string', 'min:10', 'max:1500'],
            'voice' => ['required', Rule::in(array_keys(Gemini::VOICES))],
            'presenter' => ['boolean'],
            'character' => ['nullable', 'string', 'max:300'],
        ], ['script.min' => 'Write a few sentences for the voice to read.']);

        if (! $gemini->available()) {
            return back()->with('error', 'Add GEMINI_API_KEY to .env (and restart the server and queue worker) to make reels.');
        }

        $post->update([
            'reel_settings' => [...$data, 'presenter' => $request->boolean('presenter'), 'started_at' => now()->toIso8601String()],
            'reel_status' => 'rendering',
            'reel_error' => null,
        ]);

        RenderReel::dispatch($post->id);

        return back()->with('success', 'Making the reel. It usually takes under a minute; you can keep editing.');
    }

    /** Download the reel (or a video post's video) to your computer. */
    public function download(Post $post): StreamedResponse
    {
        $path = $post->isVideo() ? $post->video_path : ($post->reel_status === 'ready' ? $post->reel_path : null);
        $disk = Storage::disk(config('instagram.image_disk'));
        abort_unless($path && $disk->exists($path), 404, 'The video is not available any more.');

        $name = Str::slug(Str::limit($post->display_title, 60, '')) ?: 'video';

        return $disk->download($path, ($post->isVideo() ? $name : "{$name}-reel").'.mp4');
    }

    /** Turns the reel into video posts (Instagram Reel, TikTok, Facebook, Threads, Telegram, X) waiting for approval. */
    public function publish(Request $request, Post $post, ReelRenderer $renderer): RedirectResponse
    {
        abort_unless($post->reel_status === 'ready' && $post->reel_path, 422, 'Make the reel first.');

        $data = $request->validate([
            'accounts' => ['required', 'array', 'min:1'],
            'accounts.*' => ['integer', 'exists:instagram_accounts,id'],
        ], ['accounts.required' => 'Pick at least one account.']);

        $disk = Storage::disk(config('instagram.image_disk'));
        $folder = 'posts/videos/'.Str::uuid();
        $disk->copy($post->reel_path, "{$folder}/video.mp4");
        if ($post->images[0] ?? null) {
            $disk->copy($post->images[0], "{$folder}/cover.jpg");
        }
        $duration = $renderer->duration($disk->path("{$folder}/video.mp4"));

        $accounts = InstagramAccount::whereIn('id', $data['accounts'])->where('active', true)->get()
            ->filter(fn (InstagramAccount $a) => \App\Services\Social\Platforms::supportsVideo($a->platform));
        foreach ($accounts as $account) {
            Post::create([
                'instagram_account_id' => $account->id,
                'media_type' => Post::VIDEO,
                'title' => Str::limit($post->display_title, 480),
                'source_url' => $post->feedItem?->url,
                'caption' => mb_substr((string) $post->caption, 0, 2200),
                'video_path' => "{$folder}/video.mp4",
                'video_meta' => ['duration' => $duration, 'width' => 1080, 'height' => 1920, 'size' => $disk->size("{$folder}/video.mp4")],
                'image_path' => $disk->exists("{$folder}/cover.jpg") ? "{$folder}/cover.jpg" : null,
                'images' => $disk->exists("{$folder}/cover.jpg") ? ["{$folder}/cover.jpg"] : [],
                'status' => PostStatus::Pending,
            ]);
        }

        return to_route('posts.index')->with('success', 'Reel added to the queue for '.$accounts->pluck('name')->implode(', ').'. Review and publish it there.');
    }
}
