<?php

namespace App\Http\Controllers;

use App\Models\Feed;
use App\Models\FeedItem;
use App\Models\Rule;
use App\Services\AiPostDesigner;
use App\Services\FeedImporter;
use App\Services\PostFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule as ValidationRule;
use Inertia\Inertia;
use Inertia\Response;

class FeedItemController extends Controller
{
    public function index(Request $request): Response
    {
        $items = FeedItem::query()
            ->with(['feed:id,name,type', 'posts:id,feed_item_id,instagram_account_id,status', 'posts.instagramAccount:id,platform,name'])
            ->when($request->integer('feed'), fn ($q, $id) => $q->where('feed_id', $id))
            ->when($request->string('search')->trim()->value(), fn ($q, $search) => $q->where('title', 'like', "%{$search}%"))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(25, ['id', 'feed_id', 'url', 'title', 'summary', 'image_url', 'photos', 'video_url', 'published_at', 'created_at'])
            ->withQueryString();

        return Inertia::render('Items/Index', [
            'items' => $items,
            'feeds' => Feed::orderBy('name')->get(['id', 'name', 'type']),
            'rules' => Rule::with('instagramAccount:id,platform,name,username')->where('active', true)->get(['id', 'name', 'feed_id', 'instagram_account_id', 'use_ai']),
            'aiAvailable' => app(AiPostDesigner::class)->available(),
            'filters' => ['feed' => $request->integer('feed') ?: null, 'search' => $request->string('search')->value()],
        ]);
    }

    /**
     * Makes a post from an item by hand, using one of the feed's rules.
     * With "ai", OpenAI decides single image or carousel and writes the
     * slides and caption; otherwise the rule's layout is used.
     */
    public function createPost(Request $request, FeedItem $item, PostFactory $factory, FeedImporter $importer, AiPostDesigner $designer): RedirectResponse
    {
        $data = $request->validate([
            'rule_id' => ['required', ValidationRule::exists('rules', 'id')->where('feed_id', $item->feed_id)],
            'ai' => ['boolean'],
            'as' => ['nullable', 'in:image,video'],
            'ai_format' => ['nullable', 'in:auto,carousel'],
        ]);

        $useAi = $request->boolean('ai');
        if ($useAi && ! $designer->available()) {
            return back()->with('error', 'Add OPENAI_API_KEY to .env (and restart the server) to create posts with AI.');
        }

        $rule = Rule::with('instagramAccount', 'layout')->findOrFail($data['rule_id']);
        // Manual posts always wait for approval, whatever the rule says.
        $rule->auto_publish = false;
        $rule->use_ai = $useAi;
        $rule->ai_format = $request->input('ai_format', 'auto');

        $importer->refreshImage($item);
        $asVideo = match ($data['as'] ?? null) {
            'video' => true,
            'image' => false,
            default => $useAi ? false : null,
        };
        $post = $factory->fromRule($item->fresh(), $rule, $asVideo);

        if (! $post) {
            return back()->with('error', 'This item already has a post for '.$rule->instagramAccount->name.'.');
        }

        $post->refresh();
        $slides = count($post->images ?? []);

        if ($post->isVideo()) {
            return to_route('posts.index', ['status' => 'queued'])->with('success', 'Downloading the video. It will wait for your approval when ready.');
        }

        if ($post->error) {
            return to_route('posts.index', ['status' => $post->status->value])->with('error', $post->error);
        }

        $what = $useAi
            ? ($slides > 1 ? "AI made a {$slides}-slide carousel" : 'AI made a single-image post')
            : 'Post created';

        return to_route('posts.studio', $post)->with('success', "{$what}. Fine-tune it here, then publish.");
    }
}
