<?php

namespace App\Http\Controllers;

use App\Models\Feed;
use App\Models\FeedItem;
use App\Models\Rule;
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
            ->with(['feed:id,name', 'posts:id,feed_item_id,instagram_account_id,status', 'posts.instagramAccount:id,name'])
            ->when($request->integer('feed'), fn ($q, $id) => $q->where('feed_id', $id))
            ->when($request->string('search')->trim()->value(), fn ($q, $search) => $q->where('title', 'like', "%{$search}%"))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(25, ['id', 'feed_id', 'url', 'title', 'summary', 'image_url', 'published_at', 'created_at'])
            ->withQueryString();

        return Inertia::render('Items/Index', [
            'items' => $items,
            'feeds' => Feed::orderBy('name')->get(['id', 'name']),
            'rules' => Rule::with('instagramAccount:id,name')->get(['id', 'name', 'feed_id', 'instagram_account_id']),
            'filters' => ['feed' => $request->integer('feed') ?: null, 'search' => $request->string('search')->value()],
        ]);
    }

    /** Makes a post from an item by hand, using one of the feed's rules. */
    public function createPost(Request $request, FeedItem $item, PostFactory $factory): RedirectResponse
    {
        $data = $request->validate([
            'rule_id' => ['required', ValidationRule::exists('rules', 'id')->where('feed_id', $item->feed_id)],
        ]);

        $rule = Rule::findOrFail($data['rule_id']);
        // Manual posts always wait for approval, whatever the rule says.
        $rule->auto_publish = false;

        $post = $factory->fromRule($item, $rule);

        return $post
            ? to_route('posts.index')->with('success', 'Post created. Review it and publish when ready.')
            : back()->with('error', 'This item already has a post for that Instagram account.');
    }
}
