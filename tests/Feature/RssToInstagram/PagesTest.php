<?php

namespace Tests\Feature\RssToInstagram;

use App\Enums\PostStatus;
use App\Models\Feed;
use App\Models\InstagramAccount;
use App\Models\Layout;
use App\Models\Post;
use App\Models\Rule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->user = User::factory()->create();
        $this->app->instance(\App\Services\SlideRenderer::class, new FakeSlideRenderer);
    }

    private function seedAll(): Post
    {
        $feed = Feed::create(['name' => 'Example', 'url' => 'https://example.com/rss']);
        $account = InstagramAccount::create(['name' => 'Brand', 'ig_user_id' => '1784', 'access_token' => 't']);
        $layout = Layout::create(['name' => 'Dark', 'slug' => 'dark', 'template' => '<h2>:title</h2>']);
        $rule = Rule::create(['name' => 'R', 'feed_id' => $feed->id, 'instagram_account_id' => $account->id, 'layout_id' => $layout->id, 'caption_template' => '{title}']);
        $item = $feed->items()->create(['guid' => '1', 'url' => 'https://example.com/1', 'title' => 'Hello']);

        return Post::create(['feed_item_id' => $item->id, 'rule_id' => $rule->id, 'instagram_account_id' => $account->id, 'layout_id' => $layout->id, 'caption' => 'Hello', 'status' => PostStatus::Pending]);
    }

    public function test_all_pages_render(): void
    {
        $post = $this->seedAll();

        foreach ([
            route('dashboard'), route('posts.index'), route('posts.index', ['status' => 'all']), route('items.index'),
            route('feeds.index'), route('feeds.create'), route('feeds.edit', 1),
            route('accounts.index'), route('accounts.create'), route('accounts.edit', 1),
            route('layouts.index'), route('layouts.create'), route('layouts.edit', 1),
            route('rules.index'), route('rules.create'), route('rules.edit', 1),
        ] as $url) {
            $this->actingAs($this->user)->get($url)->assertOk();
        }

        $this->assertNotNull($post);
    }

    public function test_guests_are_redirected(): void
    {
        $this->get(route('posts.index'))->assertRedirect(route('login'));
    }

    public function test_layout_preview_and_thumbnail_return_jpegs(): void
    {
        $this->seedAll();

        $this->actingAs($this->user)
            ->postJson(route('layouts.preview'), ['template' => '<h2>:title</h2>', 'grayscale' => true])
            ->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $this->actingAs($this->user)->get(route('layouts.thumbnail', 1))
            ->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_sport_layouts_can_be_imported_and_edited(): void
    {
        $this->actingAs($this->user)->post(route('layouts.import-sport'))->assertRedirect();
        $this->assertSame(14, Layout::count());

        $layout = Layout::where('slug', 'sport-pulse-cover')->first();
        $this->actingAs($this->user)
            ->put(route('layouts.update', $layout), ['name' => 'Pulse', 'slug' => '', 'template' => '<b>:title</b>', 'grayscale' => false, 'active' => true])
            ->assertRedirect();

        $this->assertSame('pulse', $layout->fresh()->slug);
        $this->assertFalse($layout->fresh()->grayscale);
    }

    public function test_editing_slide_text_redraws_the_post(): void
    {
        $post = $this->seedAll();

        $this->actingAs($this->user)
            ->patch(route('posts.update', $post), ['caption' => 'New caption', 'slide_title' => 'ARS 2-1 CHE'])
            ->assertSessionHas('success', 'Saved and redrawn.');

        $this->assertSame('ARS 2-1 CHE', $post->fresh()->slide_title);
        $this->assertNotNull($post->fresh()->image_path);
    }

    public function test_feed_preview_reads_without_saving(): void
    {
        Http::fake(['*' => Http::response('<rss version="2.0"><channel><item><title>T</title><link>https://example.com/t</link><enclosure url="https://example.com/t.jpg" type="image/jpeg"/></item></channel></rss>')]);

        $this->actingAs($this->user)
            ->postJson(route('feeds.preview'), ['url' => 'https://example.com/rss'])
            ->assertOk()
            ->assertJsonPath('items.0.title', 'T')
            ->assertJsonPath('items.0.image_url', 'https://example.com/t.jpg');

        $this->assertSame(0, Feed::count());
    }

    public function test_publishing_a_pending_post_queues_it(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response('', 404)]);
        $post = $this->seedAll();

        $this->actingAs($this->user)->post(route('posts.publish', $post))->assertRedirect();

        $this->assertSame(PostStatus::Queued, $post->fresh()->status);
        $this->assertNotNull($post->fresh()->image_path, 'a missing image is drawn first');
    }

    public function test_account_save_reports_a_failed_instagram_check(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Bad token']], 400)]);

        $this->actingAs($this->user)
            ->post(route('accounts.store'), ['name' => 'B', 'ig_user_id' => '123', 'access_token' => 'x', 'active' => true])
            ->assertRedirect(route('accounts.index'))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Bad token'));

        $this->assertSame(1, InstagramAccount::count());
    }
}
