<?php

namespace App\Http\Controllers;

use App\Models\Feed;
use App\Services\FeedEntry;
use App\Services\FeedImporter;
use App\Services\TelegramChannelReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class FeedController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Feeds/Index', [
            'feeds' => Feed::withCount(['items', 'rules'])->orderBy('name')->get(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Feeds/Form', ['feed' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $feed = Feed::create($this->validated($request));

        return to_route('feeds.edit', $feed)->with('success', 'Feed added. Its current items will be recorded on the first check; only items published after that become posts.');
    }

    public function edit(Feed $feed): Response
    {
        return Inertia::render('Feeds/Form', ['feed' => $feed]);
    }

    public function update(Request $request, Feed $feed): RedirectResponse
    {
        $feed->update($this->validated($request));

        return back()->with('success', 'Feed saved.');
    }

    public function destroy(Feed $feed): RedirectResponse
    {
        $feed->delete();

        return to_route('feeds.index')->with('success', 'Feed deleted.');
    }

    public function check(Feed $feed, FeedImporter $importer): RedirectResponse
    {
        $wasFirst = $feed->last_checked_at === null;
        $result = $importer->import($feed);

        if ($feed->last_error) {
            return back()->with('error', "Feed check failed: {$feed->last_error}");
        }

        $message = $wasFirst
            ? "Recorded {$result['new']} existing item(s). New items from now on will become posts."
            : "{$result['new']} new item(s), {$result['posts']} post(s) created.";

        return back()->with('success', $message);
    }

    /** Reads a feed (with the given selectors) without saving anything. */
    public function preview(Request $request, FeedImporter $importer): JsonResponse
    {
        $this->normalizeChannel($request);

        $feed = new Feed($request->validate([
            'type' => ['required', 'in:rss,telegram'],
            'url' => ['required', 'url', 'max:2048'],
            'body_selector' => ['nullable', 'string', 'max:255'],
            'image_selector' => ['nullable', 'string', 'max:255'],
        ]));

        try {
            $entries = $importer->preview($feed);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['items' => array_map(fn (FeedEntry $entry) => [
            'title' => $entry->title,
            'url' => $entry->url,
            'summary' => $entry->summary,
            'image_url' => $entry->imageUrl,
            'body_length' => mb_strlen(strip_tags((string) $entry->body)),
            'photos' => count($entry->photos),
            'has_video' => (bool) $entry->videoUrl,
            'published_at' => $entry->publishedAt?->toIso8601String(),
        ], $entries)]);
    }

    private function validated(Request $request): array
    {
        $this->normalizeChannel($request);

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:rss,telegram'],
            'url' => ['required', 'url', 'max:2048'],
            'locale' => ['required', 'string', 'max:8'],
            'body_selector' => ['nullable', 'string', 'max:255'],
            'image_selector' => ['nullable', 'string', 'max:255'],
            'active' => ['boolean'],
        ]);
    }

    /**
     * For Telegram feeds, accept @name, t.me links and Telegram Web links,
     * and store the channel's public preview URL.
     */
    private function normalizeChannel(Request $request): void
    {
        if ($request->input('type') !== Feed::TELEGRAM) {
            return;
        }

        $channel = TelegramChannelReader::channelName((string) $request->input('url'));

        if (! $channel) {
            throw ValidationException::withMessages([
                'url' => 'Enter a public channel: @name, t.me/name or a Telegram Web link like web.telegram.org/k/#@name. Private channels and invite links can\'t be read.',
            ]);
        }

        $request->merge(['url' => TelegramChannelReader::previewUrl($channel)]);
    }
}
