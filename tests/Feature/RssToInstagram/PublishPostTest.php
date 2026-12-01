<?php

namespace Tests\Feature\RssToInstagram;

use App\Enums\PostStatus;
use App\Jobs\PublishPost;
use App\Models\Feed;
use App\Models\InstagramAccount;
use App\Models\Post;
use App\Services\InstagramPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class PublishPostTest extends TestCase
{
    use RefreshDatabase;

    private Post $post;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Sleep::fake();

        $feed = Feed::create(['name' => 'Example', 'url' => 'https://example.com/rss']);
        $item = $feed->items()->create(['guid' => '1', 'url' => 'https://example.com/1', 'title' => 'Hello']);
        $account = InstagramAccount::create(['name' => 'Brand', 'ig_user_id' => '1784', 'access_token' => 'secret-token']);

        $this->post = Post::create([
            'feed_item_id' => $item->id,
            'instagram_account_id' => $account->id,
            'caption' => 'Caption',
            'image_path' => 'posts/1.jpg',
            'status' => PostStatus::Queued,
        ]);
    }

    public function test_it_publishes_through_the_graph_api(): void
    {
        Http::fake([
            '*/1784/media' => Http::response(['id' => 'container-1']),
            '*/container-1*' => Http::response(['status_code' => 'FINISHED']),
            '*/1784/media_publish' => Http::response(['id' => 'media-9']),
            '*/media-9*' => Http::response(['permalink' => 'https://instagram.com/p/abc']),
        ]);

        (new PublishPost($this->post))->handle(app(InstagramPublisher::class));

        $post = $this->post->fresh();
        $this->assertSame(PostStatus::Published, $post->status);
        $this->assertSame('media-9', $post->ig_media_id);
        $this->assertSame('https://instagram.com/p/abc', $post->permalink);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/1784/media')
            && $r['image_url'] === Storage::disk('public')->url('posts/1.jpg')
            && $r['caption'] === 'Caption'
            && $r['access_token'] === 'secret-token');
    }

    public function test_api_errors_mark_the_post_failed_without_retrying(): void
    {
        Http::fake(['*/1784/media' => Http::response(['error' => ['message' => 'Invalid OAuth access token.']], 400)]);

        (new PublishPost($this->post))->handle(app(InstagramPublisher::class));

        $post = $this->post->fresh();
        $this->assertSame(PostStatus::Failed, $post->status);
        $this->assertStringContainsString('Invalid OAuth access token.', $post->error);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'media_publish'));
    }

    public function test_posts_that_are_no_longer_queued_are_skipped(): void
    {
        Http::fake();
        $this->post->update(['status' => PostStatus::Publishing]);

        (new PublishPost($this->post))->handle(app(InstagramPublisher::class));

        Http::assertNothingSent();
    }

    public function test_daily_limit_delays_the_post(): void
    {
        config(['instagram.daily_limit' => 0]);
        Http::fake();
        Queue::fake();

        (new PublishPost($this->post))->handle(app(InstagramPublisher::class));

        $this->assertSame(PostStatus::Queued, $this->post->fresh()->status);
        Queue::assertPushed(PublishPost::class);
        Http::assertNothingSent();
    }

    public function test_token_is_encrypted_at_rest(): void
    {
        $raw = \DB::table('instagram_accounts')->value('access_token');

        $this->assertNotSame('secret-token', $raw);
        $this->assertSame('secret-token', InstagramAccount::first()->access_token);
    }
}
