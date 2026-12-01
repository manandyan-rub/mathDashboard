<?php

namespace Tests\Feature\RssToInstagram;

use App\Enums\PostStatus;
use App\Jobs\PublishPost;
use App\Models\Feed;
use App\Models\InstagramAccount;
use App\Models\Layout;
use App\Models\Post;
use App\Models\Rule;
use App\Services\FeedImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PipelineTest extends TestCase
{
    use RefreshDatabase;

    private Feed $feed;

    private Rule $rule;

    private FakeSlideRenderer $renderer;

    /** @var list<string> guids the fake feed currently lists, newest first */
    private array $guids = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Queue::fake();

        // One fake for the whole test; fakeFeed() only changes what it serves.
        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '.jpg')) {
                return Http::response($this->jpeg(), 200, ['Content-Type' => 'image/jpeg']);
            }

            $items = collect($this->guids)->map(fn ($g) => "<item><title>Title {$g}</title><link>https://example.com/{$g}</link><guid>{$g}</guid><description>Summary {$g}</description><enclosure url=\"https://example.com/{$g}.jpg\" type=\"image/jpeg\"/></item>")->implode('');

            return Http::response("<rss version=\"2.0\"><channel>{$items}</channel></rss>");
        });

        $this->feed = Feed::create(['name' => 'Example', 'url' => 'https://example.com/rss', 'locale' => 'en']);
        $account = InstagramAccount::create(['name' => 'Brand', 'ig_user_id' => '1784', 'access_token' => 'token']);
        $this->renderer = new FakeSlideRenderer;
        $this->app->instance(\App\Services\SlideRenderer::class, $this->renderer);

        $account->update(['brand' => 'Sport.am']);
        $layout = Layout::create(['name' => 'Headline', 'slug' => 'headline', 'template' => '<h2>:title</h2>{{body}}<p>:body</p>{{/body}}', 'grayscale' => false]);
        $this->rule = Rule::create([
            'name' => 'Example → Brand',
            'feed_id' => $this->feed->id,
            'instagram_account_id' => $account->id,
            'layout_id' => $layout->id,
            'caption_template' => Rule::DEFAULT_CAPTION,
            'hashtags' => 'news, #armenia news',
        ]);
    }

    private function fakeFeed(array $guids): void
    {
        $this->guids = $guids;
    }

    private function jpeg(): string
    {
        $img = imagecreatetruecolor(800, 600);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 50, 50));
        ob_start();
        imagejpeg($img);

        return ob_get_clean();
    }

    public function test_first_check_only_records_existing_items(): void
    {
        $this->fakeFeed(['b', 'a']);

        $result = app(FeedImporter::class)->import($this->feed);

        $this->assertSame(['new' => 2, 'posts' => 0], $result);
        $this->assertSame(0, Post::count());
        $this->assertNotNull($this->feed->fresh()->last_checked_at);
    }

    public function test_new_items_become_pending_posts_with_image_and_caption(): void
    {
        $this->fakeFeed(['a']);
        app(FeedImporter::class)->import($this->feed);

        $this->fakeFeed(['c', 'b', 'a']);
        $result = app(FeedImporter::class)->import($this->feed->fresh());

        $this->assertSame(['new' => 2, 'posts' => 2], $result);

        $posts = Post::orderBy('id')->get();
        $this->assertSame(['Title b', 'Title c'], $posts->map->feedItem->pluck('title')->all(), 'oldest first');

        $post = $posts->first();
        $this->assertSame(PostStatus::Pending, $post->status);
        $this->assertSame("Title b\n\nSummary b\n\nRead more: https://example.com/b\n\n#news #armenia", $post->caption);
        Storage::disk('public')->assertExists($post->image_path);

        $this->assertCount(2, $this->renderer->calls);
        $this->assertSame([
            'title' => 'Title b',
            'body' => 'Summary b',
            'imageUrl' => 'https://example.com/b.jpg',
            'brand' => 'Sport.am',
            'grayscale' => false,
        ], array_diff_key($this->renderer->calls[0], ['template' => true]));

        Queue::assertNothingPushed();

        // Running again creates nothing new.
        $this->assertSame(['new' => 0, 'posts' => 0], app(FeedImporter::class)->import($this->feed->fresh()));
    }

    public function test_auto_publish_rules_queue_the_post(): void
    {
        $this->rule->update(['auto_publish' => true]);
        $this->fakeFeed([]);
        app(FeedImporter::class)->import($this->feed);
        $this->fakeFeed(['x']);

        app(FeedImporter::class)->import($this->feed->fresh());

        $this->assertSame(PostStatus::Queued, Post::first()->status);
        Queue::assertPushed(PublishPost::class);
    }

    public function test_inactive_accounts_get_no_posts(): void
    {
        $this->rule->instagramAccount->update(['active' => false]);
        $this->fakeFeed([]);
        app(FeedImporter::class)->import($this->feed);
        $this->fakeFeed(['x']);

        $this->assertSame(['new' => 1, 'posts' => 0], app(FeedImporter::class)->import($this->feed->fresh()));
    }

    public function test_layouts_without_body_get_no_body_and_edits_override_the_text(): void
    {
        $this->rule->layout->update(['template' => '<h2>:title</h2>']);
        $this->fakeFeed([]);
        app(FeedImporter::class)->import($this->feed);
        $this->fakeFeed(['x']);
        app(FeedImporter::class)->import($this->feed->fresh());

        $this->assertNull($this->renderer->calls[0]['body']);

        $post = Post::first();
        $post->update(['slide_title' => 'ARS 2-1 CHE']);
        app(\App\Services\PostFactory::class)->renderImage($post->fresh());

        $this->assertSame('ARS 2-1 CHE', $this->renderer->calls[1]['title']);
    }

    public function test_feed_errors_are_recorded(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['example.com/rss' => Http::response('nope', 500)]);

        app(FeedImporter::class)->import($this->feed);

        $this->assertStringContainsString('HTTP 500', $this->feed->fresh()->last_error);
    }

}
