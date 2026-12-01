<?php

namespace App\Http\Controllers;

use App\Enums\PostStatus;
use App\Models\Layout;
use App\Models\Post;
use App\Services\PostFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PostController extends Controller
{
    public function index(Request $request): Response
    {
        $status = $request->string('status')->value() ?: 'pending';

        $posts = Post::query()
            ->with(['feedItem:id,feed_id,title,url,summary,body', 'feedItem.feed:id,name', 'instagramAccount:id,name,username', 'layout:id,name'])
            ->when($status !== 'all', fn ($q) => $q->whereIn('status', $status === 'queued'
                ? [PostStatus::Queued, PostStatus::Publishing]
                : [PostStatus::tryFrom($status) ?? PostStatus::Pending]))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        $counts = Post::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('Posts/Index', [
            'posts' => $posts,
            'status' => $status,
            'counts' => [
                'pending' => (int) ($counts['pending'] ?? 0),
                'queued' => (int) (($counts['queued'] ?? 0) + ($counts['publishing'] ?? 0)),
                'published' => (int) ($counts['published'] ?? 0),
                'failed' => (int) ($counts['failed'] ?? 0),
                'all' => (int) $counts->sum(),
            ],
            'layouts' => Layout::active()->orderBy('name')->get(['id', 'name', 'template'])
                ->map(fn (Layout $l) => ['id' => $l->id, 'name' => $l->name, 'uses_body' => $l->usesBody()]),
        ]);
    }

    public function update(Request $request, Post $post, PostFactory $factory): RedirectResponse
    {
        abort_unless($post->status->isEditable(), 422, 'Only pending or failed posts can be edited.');

        $data = $request->validate([
            'caption' => ['required', 'string', 'max:'.config('instagram.caption_max_length')],
            'slide_title' => ['nullable', 'string', 'max:500'],
            'slide_body' => ['nullable', 'string', 'max:2000'],
        ]);

        $textChanged = ($data['slide_title'] ?? null) !== $post->slide_title || ($data['slide_body'] ?? null) !== $post->slide_body;
        $post->update($data);

        if ($textChanged && ! $factory->renderImage($post)) {
            return back()->with('error', $post->fresh()->error);
        }

        if ($textChanged && $post->status === PostStatus::Failed) {
            $post->update(['status' => PostStatus::Pending]);
        }

        return back()->with('success', $textChanged ? 'Saved and redrawn.' : 'Caption saved.');
    }

    public function publish(Post $post, PostFactory $factory): RedirectResponse
    {
        if (! $post->status->canPublish()) {
            return back()->with('error', 'This post is already queued or published.');
        }

        if (! $post->image_path && ! $factory->renderImage($post)) {
            return back()->with('error', $post->fresh()->error);
        }

        $factory->queue($post);

        return back()->with('success', 'Queued for publishing.');
    }

    public function regenerate(Request $request, Post $post, PostFactory $factory): RedirectResponse
    {
        abort_unless($post->status->isEditable(), 422, 'Only pending or failed posts can be changed.');

        $data = $request->validate(['layout_id' => ['nullable', Rule::exists('layouts', 'id')]]);
        $layout = isset($data['layout_id']) ? Layout::find($data['layout_id']) : null;

        if (! $factory->renderImage($post, $layout)) {
            return back()->with('error', $post->fresh()->error);
        }

        if ($post->status === PostStatus::Failed) {
            $post->update(['status' => PostStatus::Pending]);
        }

        return back()->with('success', 'Image redrawn.');
    }

    public function destroy(Post $post): RedirectResponse
    {
        if (in_array($post->status, [PostStatus::Queued, PostStatus::Publishing], true)) {
            return back()->with('error', 'Wait until publishing finishes before deleting.');
        }

        if ($post->image_path) {
            Storage::disk(config('instagram.image_disk'))->delete($post->image_path);
        }
        $post->delete();

        return back()->with('success', $post->status === PostStatus::Published
            ? 'Removed from this app. The post is still on Instagram.'
            : 'Post deleted.');
    }
}
