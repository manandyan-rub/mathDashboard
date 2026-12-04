<?php

namespace App\Http\Controllers;

use App\Enums\PostStatus;
use App\Jobs\PrepareVideo;
use App\Models\InstagramAccount;
use App\Models\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Custom video posts: paste a link to a video page, and a background job
 * downloads it (yt-dlp), converts it (ffmpeg) and posts it as an Instagram
 * Reel and/or TikTok video.
 */
class CustomPostController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Posts/Custom', [
            // Only networks that take videos (Bluesky can't yet).
            'accounts' => InstagramAccount::where('active', true)->orderBy('platform')->orderBy('name')->get(['id', 'platform', 'name', 'username', 'settings'])
                ->filter(fn (InstagramAccount $a) => \App\Services\Social\Platforms::supportsVideo($a->platform))->values(),
            'tools' => [
                'yt_dlp' => $this->toolWorks([config('video.yt_dlp'), '--version']),
                'ffmpeg' => $this->toolWorks([config('video.ffmpeg'), '-version']),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['required', 'url:http,https', 'max:2048'],
            'accounts' => ['required', 'array', 'min:1'],
            'accounts.*' => ['integer', 'exists:instagram_accounts,id'],
            'caption' => ['required', 'string', 'max:2200'],
            'auto_publish' => ['boolean'],
            'rights' => ['accepted'],
        ], [
            'accounts.required' => 'Pick at least one account.',
            'rights.accepted' => 'Confirm you may post this video.',
        ]);

        $accounts = InstagramAccount::whereIn('id', $data['accounts'])->where('active', true)->get()
            ->filter(fn (InstagramAccount $a) => \App\Services\Social\Platforms::supportsVideo($a->platform));

        $posts = DB::transaction(fn () => $accounts->map(fn (InstagramAccount $account) => Post::create([
            'instagram_account_id' => $account->id,
            'media_type' => Post::VIDEO,
            'title' => strtok($data['caption'], "\n") ?: null,
            'source_url' => $data['url'],
            'caption' => $data['caption'],
            'status' => PostStatus::Preparing,
        ])));

        PrepareVideo::dispatch($posts->pluck('id')->all(), $request->boolean('auto_publish'));

        $where = $accounts->map(fn ($a) => match ($a->platform) {
            InstagramAccount::TIKTOK => 'TikTok',
            InstagramAccount::INSTAGRAM => 'Instagram Reel',
            default => $a->platformLabel(),
        }.' ('.$a->name.')')->implode(', ');

        return to_route('posts.index', ['status' => 'queued'])->with('success', "Downloading the video for {$where}. ".($request->boolean('auto_publish') ? 'It will be posted when ready.' : 'It will wait for your approval when ready.'));
    }

    private function toolWorks(array $command): bool
    {
        try {
            return Process::timeout(10)->run($command)->successful();
        } catch (\Throwable) {
            return false;
        }
    }
}
