<?php

namespace App\Http\Controllers;

use App\Enums\PostStatus;
use App\Models\Layout;
use App\Models\Post;
use App\Services\AiPostDesigner;
use App\Services\FeedImporter;
use App\Services\InstagramPublisher;
use App\Services\PostFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class PostController extends Controller
{
    public function index(Request $request): Response
    {
        $status = $request->string('status')->value() ?: 'pending';

        $posts = Post::query()
            ->with(['feedItem:id,feed_id,title,url,image_url', 'feedItem.feed:id,name', 'instagramAccount:id,platform,name,username', 'layout:id,name'])
            ->when($status !== 'all', fn ($q) => $q->whereIn('status', $status === 'queued'
                ? [PostStatus::Preparing, PostStatus::Queued, PostStatus::Publishing]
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
                'queued' => (int) (($counts['preparing'] ?? 0) + ($counts['queued'] ?? 0) + ($counts['publishing'] ?? 0)),
                'published' => (int) ($counts['published'] ?? 0),
                'failed' => (int) ($counts['failed'] ?? 0),
                'all' => (int) $counts->sum(),
            ],
            'layouts' => Layout::active()->orderBy('name')->get(['id', 'name', 'description', 'template', 'updated_at'])
                ->map(fn (Layout $l) => [
                    'id' => $l->id,
                    'name' => $l->name,
                    'description' => $l->description,
                    'uses_body' => $l->usesBody(),
                    'uses_image' => str_contains($l->template, ':image'),
                    'thumbnail' => route('layouts.thumbnail', ['layout' => $l->id, 'v' => $l->updated_at?->timestamp]),
                ]),
            'aiAvailable' => app(AiPostDesigner::class)->available(),
        ]);
    }

    /** Saves the caption and the slides (text, layout and photo of each), then redraws. */
    public function update(Request $request, Post $post, PostFactory $factory): RedirectResponse
    {
        abort_unless($post->status->isEditable(), 422, 'Only pending or failed posts can be edited.');

        if ($post->isVideo()) {
            $post->update($request->validate(['caption' => ['required', 'string', 'max:2200']]));

            return back()->with('success', 'Caption saved.');
        }

        $data = $request->validate([
            'caption' => ['required', 'string', 'max:'.config('instagram.caption_max_length')],
            'slides' => ['required', 'array', 'min:1', 'max:'.Post::MAX_SLIDES],
            'slides.*.layout_id' => ['required', Rule::exists('layouts', 'id')],
            'slides.*.title' => ['nullable', 'string', 'max:500'],
            'slides.*.body' => ['nullable', 'string', 'max:2000'],
            // A web address, or a photo uploaded in the app (/storage/...).
            'slides.*.image_url' => ['nullable', 'string', 'max:2048', 'regex:#^(https?://|/storage/)#i'],
            'slides.*.options' => ['nullable', 'array'],
            'slides.*.options.overlay' => ['nullable', 'boolean'],
            'slides.*.options.show_title' => ['nullable', 'boolean'],
            'slides.*.options.show_body' => ['nullable', 'boolean'],
            'slides.*.options.title_size' => ['nullable', 'integer', 'between:10,80'],
            'slides.*.options.body_size' => ['nullable', 'integer', 'between:8,48'],
            'slides.*.options.image_x' => ['nullable', 'numeric', 'between:0,100'],
            'slides.*.options.image_y' => ['nullable', 'numeric', 'between:0,100'],
            'slides.*.options.image_zoom' => ['nullable', 'integer', 'between:100,250'],
            'slides.*.options.brand' => ['nullable', 'string', 'max:40'],
        ], [
            'slides.*.image_url.regex' => 'A slide photo must be a web address or an uploaded photo.',
        ]);

        $slides = array_map(fn (array $s) => [
            'layout_id' => (int) $s['layout_id'],
            'title' => (string) ($s['title'] ?? ''),
            'body' => $s['body'] ?? null,
            'image_url' => $s['image_url'] ?? null,
            'options' => array_filter(
                array_intersect_key((array) ($s['options'] ?? []), array_flip(['overlay', 'show_title', 'show_body', 'title_size', 'body_size', 'image_x', 'image_y', 'image_zoom', 'brand'])),
                fn ($v) => $v !== null,
            ),
        ], array_values($data['slides']));

        $slidesChanged = $slides != ($post->slides ?? []);
        $post->update(['caption' => $data['caption'], 'slides' => $slides]);

        if ($slidesChanged && ! $factory->renderSlides($post)) {
            return back()->with('error', $post->fresh()->error);
        }

        if ($slidesChanged && $post->status === PostStatus::Failed) {
            $post->update(['status' => PostStatus::Pending]);
        }

        if ($request->boolean('publish')) {
            return $this->publish($post->fresh(), $factory);
        }

        return back()->with('success', $slidesChanged ? 'Saved and redrawn.' : 'Caption saved.');
    }

    /**
     * What the TikTok publish dialog needs: who it posts as, the privacy
     * levels and interactions TikTok allows for this creator right now.
     */
    public function tiktokInfo(Post $post, \App\Services\TikTokPublisher $tiktok): \Illuminate\Http\JsonResponse
    {
        $account = $post->instagramAccount;
        abort_unless($account?->isTikTok(), 422, 'This post is not for a TikTok account.');

        try {
            $info = $tiktok->creatorInfo($account);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            ...$info,
            'duration' => $post->isVideo() ? ($post->video_meta['duration'] ?? null) : null,
        ]);
    }

    public function publish(Request $request, Post $post, PostFactory $factory): RedirectResponse
    {
        if (! $post->status->canPublish()) {
            return back()->with('error', 'This post is already queued or published.');
        }

        // TikTok posts are published with the choices made in the publish
        // dialog (TikTok requires them for every post).
        if ($post->instagramAccount?->isTikTok() && $request->has('tiktok')) {
            $data = $request->validate([
                'tiktok.privacy_level' => ['required', 'in:PUBLIC_TO_EVERYONE,MUTUAL_FOLLOW_FRIENDS,FOLLOWER_OF_CREATOR,SELF_ONLY'],
                'tiktok.allow_comment' => ['boolean'],
                'tiktok.allow_duet' => ['boolean'],
                'tiktok.allow_stitch' => ['boolean'],
                'tiktok.disclose' => ['boolean'],
                'tiktok.brand_organic_toggle' => ['boolean'],
                'tiktok.brand_content_toggle' => ['boolean'],
                'caption' => ['required', 'string', 'max:'.($post->isVideo() ? 2200 : 4000)],
            ], [
                'tiktok.privacy_level.required' => 'Choose who can view this post.',
            ]);
            $t = $data['tiktok'];
            $disclose = (bool) ($t['disclose'] ?? false);
            $organic = $disclose && ($t['brand_organic_toggle'] ?? false);
            $branded = $disclose && ($t['brand_content_toggle'] ?? false);

            if ($disclose && ! $organic && ! $branded) {
                return back()->with('error', 'You need to indicate if your content promotes yourself, a third party, or both.');
            }
            if ($branded && $t['privacy_level'] === 'SELF_ONLY') {
                return back()->with('error', 'Branded content visibility cannot be set to private.');
            }

            $post->update([
                'caption' => $data['caption'],
                'tiktok_options' => [
                    'privacy_level' => $t['privacy_level'],
                    'allow_comment' => (bool) ($t['allow_comment'] ?? false),
                    'allow_duet' => (bool) ($t['allow_duet'] ?? false),
                    'allow_stitch' => (bool) ($t['allow_stitch'] ?? false),
                    'brand_organic_toggle' => $organic,
                    'brand_content_toggle' => $branded,
                ],
            ]);
        }

        if ($post->isVideo() && ! $post->video_url) {
            $post->update(['status' => PostStatus::Preparing, 'error' => null]);
            \App\Jobs\PrepareVideo::dispatch([$post->id], true);

            return back()->with('success', 'Downloading the video again; it will be posted when ready.');
        }

        if (! $post->isVideo() && empty($post->images) && ! $post->image_path && ! $factory->renderSlides($post)) {
            return back()->with('error', $post->fresh()->error);
        }

        $factory->queue($post);

        return back()->with('success', $post->instagramAccount?->isTikTok()
            ? 'Sent to TikTok. It may take a few minutes for TikTok to process it and show it on your profile.'
            : 'Queued for publishing to '.($post->instagramAccount?->platformLabel() ?? 'Instagram').'.');
    }

    /** Redraws all slides, optionally with one layout for every slide. */
    public function regenerate(Request $request, Post $post, PostFactory $factory, FeedImporter $importer): RedirectResponse
    {
        abort_unless($post->status->isEditable() && ! $post->isVideo(), 422, 'Only pending or failed image posts can be redrawn.');

        $data = $request->validate(['layout_id' => ['nullable', Rule::exists('layouts', 'id')]]);
        $layout = isset($data['layout_id']) ? Layout::find($data['layout_id']) : null;

        // Pick up a better photo from the article page, and use it on the
        // slides that showed the old one.
        $item = $post->feedItem;
        $before = $item->image_url;
        $importer->refreshImage($item);
        $after = $item->fresh()->image_url;
        if ($after !== $before && $post->slides) {
            $post->update(['slides' => array_map(
                fn (array $slide) => ($slide['image_url'] ?? null) === $before ? [...$slide, 'image_url' => $after] : $slide,
                $post->slides,
            )]);
        }

        if (! $factory->renderImage($post->fresh(), $layout)) {
            return back()->with('error', $post->fresh()->error);
        }

        if ($post->status === PostStatus::Failed) {
            $post->update(['status' => PostStatus::Pending]);
        }

        return back()->with('success', $layout ? "Redrawn with {$layout->name}." : 'Image redrawn.');
    }

    /** Lets OpenAI choose single or carousel and write the slides and caption. */
    public function designWithAi(Request $request, Post $post, PostFactory $factory): RedirectResponse
    {
        abort_unless($post->status->isEditable() && $post->feed_item_id && ! $post->isVideo(), 422, 'AI design works on pending or failed posts made from feed items.');

        try {
            $factory->applyAiDesign($post, $request->input('format') === 'carousel' ? AiPostDesigner::CAROUSEL : AiPostDesigner::AUTO);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        if (! $factory->renderSlides($post->fresh())) {
            return back()->with('error', $post->fresh()->error);
        }

        $post->refresh();
        if ($post->status === PostStatus::Failed) {
            $post->update(['status' => PostStatus::Pending]);
        }

        $count = count($post->images ?? []);

        return back()->with('success', $count > 1 ? "AI made a {$count}-slide carousel." : 'AI made a single-image post.');
    }

    /** Full-page editor for image posts (single photo or carousel). */
    public function studio(Post $post, AiPostDesigner $designer): Response|RedirectResponse
    {
        if ($post->isVideo()) {
            return to_route('posts.index');
        }

        $post->load(['feedItem.feed:id,name,type,locale', 'instagramAccount:id,platform,name,username,brand', 'layout:id,name']);
        $item = $post->feedItem;

        $photos = array_values(array_unique(array_filter([
            ...($item?->availablePhotos() ?? []),
            ...array_column($post->slides ?? [], 'image_url'),
        ])));

        return Inertia::render('Posts/Studio', [
            'post' => $post,
            'layouts' => Layout::active()->orderBy('name')->get(['id', 'name', 'slug', 'description', 'template', 'grayscale']),
            'photos' => $photos,
            'brand' => $post->instagramAccount?->brandName() ?? '',
            'aiAvailable' => $designer->available() && $post->feed_item_id,
            'editable' => $post->status->isEditable(),
            'reel' => fn () => $this->reelState($post->fresh()),
            'voices' => \App\Services\Gemini::VOICES,
            'geminiAvailable' => app(\App\Services\Gemini::class)->available(),
            'accounts' => \App\Models\InstagramAccount::where('active', true)->orderBy('platform')->orderBy('name')->get(['id', 'platform', 'name', 'username']),
        ]);
    }

    private function reelState(Post $post): array
    {
        return [
            'status' => $post->reel_status,
            'url' => $post->reel_url,
            'error' => $post->reel_error,
            'settings' => $post->reel_settings,
            'download' => $post->reel_url ? route('posts.download', $post) : null,
        ];
    }

    /** Photos uploaded in the studio, to use on slides. */
    public function uploadPhoto(Request $request, Post $post): \Illuminate\Http\JsonResponse
    {
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:15360']]);

        $path = $request->file('photo')->store('posts/uploads', 'public');

        return response()->json(['url' => '/storage/'.$path]);
    }

    public function destroy(Request $request, Post $post, InstagramPublisher $publisher): RedirectResponse
    {
        if (in_array($post->status, [PostStatus::Preparing, PostStatus::Queued, PostStatus::Publishing], true)) {
            return back()->with('error', 'Wait until preparing or publishing finishes before deleting.');
        }

        $account = $post->instagramAccount;
        $network = $account?->platformLabel() ?? 'Instagram';
        $fromInstagram = $request->boolean('from_instagram') && $post->status === PostStatus::Published && $post->ig_media_id && \App\Services\Social\Platforms::canDelete($account?->platform);

        if ($fromInstagram) {
            try {
                $other = \App\Services\Social\Platforms::publisher($account->platform);
                $other ? $other->delete($account, $post) : $publisher->deleteMedia($account, $post->ig_media_id);
            } catch (Throwable $e) {
                // Keep the post here, so it can be tried again.
                return back()->with('error', $e->getMessage());
            }
        }

        $video = $post->video_path;
        if ($post->reel_path) {
            Storage::disk(config('instagram.image_disk'))->delete($post->reel_path);
        }
        if (! $video) {
            Storage::disk(config('instagram.image_disk'))->delete(array_values(array_filter([...($post->images ?? []), $post->image_path])));
        }
        $post->delete();
        // Video files (and their cover) are shared; removed once no post needs them.
        \App\Services\VideoStorage::release($video);

        return back()->with('success', match (true) {
            (bool) $fromInstagram => "Post deleted here and on {$network}.",
            $post->status === PostStatus::Published => "Removed from this app. The post is still on {$network}.",
            default => 'Post deleted.',
        });
    }
}
