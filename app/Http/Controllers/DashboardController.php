<?php

namespace App\Http\Controllers;

use App\Enums\PostStatus;
use App\Models\Feed;
use App\Models\InstagramAccount;
use App\Models\Layout;
use App\Models\Post;
use App\Models\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $counts = Post::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $publishedSince = fn ($days) => Post::where('status', PostStatus::Published)->where('published_at', '>=', now()->subDays($days))->count();

        return Inertia::render('Dashboard', [
            'stats' => [
                'feeds' => Feed::count(),
                'accounts' => InstagramAccount::count(),
                'layouts' => Layout::count(),
                'rules' => Rule::where('active', true)->count(),
                'pending' => (int) ($counts[PostStatus::Pending->value] ?? 0),
                'queued' => (int) (($counts[PostStatus::Queued->value] ?? 0) + ($counts[PostStatus::Publishing->value] ?? 0)),
                'failed' => (int) ($counts[PostStatus::Failed->value] ?? 0),
                'publishedToday' => $publishedSince(1),
                'publishedMonth' => $publishedSince(30),
                'itemsToday' => \App\Models\FeedItem::where('created_at', '>=', now()->subDay())->count(),
            ],
            'feeds' => Feed::withCount([
                'items',
                'rules' => fn ($q) => $q->where('active', true),
                'items as items_today_count' => fn ($q) => $q->where('created_at', '>=', now()->subDay()),
            ])->orderByDesc('active')->orderBy('name')->limit(6)->get(),
            'accounts' => InstagramAccount::withCount([
                'posts as published_count' => fn ($q) => $q->where('status', PostStatus::Published),
                'posts as pending_count' => fn ($q) => $q->where('status', PostStatus::Pending),
            ])->orderBy('platform')->orderBy('name')->get(['id', 'platform', 'name', 'username', 'active', 'token_expires_at', 'refresh_expires_at']),
            'pendingPosts' => Post::with(['feedItem:id,feed_id,title', 'feedItem.feed:id,name', 'instagramAccount:id,platform,name'])
                ->where('status', PostStatus::Pending)->latest()->limit(4)->get(),
        ]);
    }
}
