<?php

namespace Tests\Feature\RssToInstagram;

use App\Enums\PostStatus;
use App\Models\Feed;
use App\Models\FeedItem;
use App\Models\InstagramAccount;
use App\Models\Layout;
use App\Models\Post;
use App\Models\Rule;
use App\Services\FeedImporter;
use App\Services\SlideRenderer;
use App\Services\StoryPoster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StoryGroupingTest extends TestCase
{
    use RefreshDatabase;

    private Feed $english;

    private Feed $armenian;

    private Rule $rule;

    /** @var array<string, list<string>> host => titles the fake feed lists, newest first */
    private array $feeds = ['en.example' => [], 'hy.example' => []];

    /** @var list<array<string, mixed>> chat requests sent to OpenAI */
    private array $chats = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.openai.key' => 'sk-test',
            'services.openai.cover_photo' => false,
            'services.stories.threshold' => 0.6,
            'services.stories.hold_minutes' => 45,
        ]);

        Storage::fake('public');
        Queue::fake();
        $this->app->instance(SlideRenderer::class, new FakeSlideRenderer);

        Http::fake(function (Request $request) {
            $url = $request->url();

            if (str_ends_with($url, '/embeddings')) {
                // "Final" articles point one way, everything else another.
                $data = collect($request['input'])->map(fn (string $text, int $i) => [
                    'index' => $i,
                    'embedding' => str_contains($text, 'final') || str_contains($text, 'եզրափակիչ') ? [1, 0.1, 0] : [0, 0.1, 1],
                ])->all();

                return Http::response(['data' => $data]);
            }

            if (str_ends_with($url, '/chat/completions')) {
                $this->chats[] = $request->data();

                return Http::response(['choices' => [['message' => ['content' => json_encode([
                    'angle' => 'Compares how both outlets covered the final.',
                    'format' => 'carousel',
                    'headline' => 'Ararat win the cup — what two outlets saw',
                    'caption' => 'Two reports, one final.',
                    'hashtags' => ['football'],
                    'slides' => [
                        ['layout' => 'headline', 'title' => 'Cover', 'body' => null, 'photo' => 0],
                        ['layout' => 'headline', 'title' => 'Why it matters', 'body' => 'First cup in 10 years.', 'photo' => 1],
                    ],
                ])]]]]);
            }

            if (str_ends_with($url, '.jpg')) {
                return Http::response('', 404);
            }

            $host = parse_url($url, PHP_URL_HOST);
            $items = collect($this->feeds[$host] ?? [])->map(fn (string $title) => sprintf(
                '<item><title>%1$s</title><link>https://%2$s/%3$s</link><guid>%2$s-%3$s</guid><description>About: %1$s</description><enclosure url="https://%2$s/%3$s.jpg" type="image/jpeg"/></item>',
                $title, $host, md5($title),
            ))->implode('');

            return Http::response("<rss version=\"2.0\"><channel>{$items}</channel></rss>");
        });

        $this->english = Feed::create(['name' => 'English News', 'url' => 'https://en.example/rss', 'locale' => 'en']);
        $this->armenian = Feed::create(['name' => 'Armenian News', 'url' => 'https://hy.example/rss', 'locale' => 'hy']);
        $account = InstagramAccount::create(['name' => 'Brand', 'ig_user_id' => '1784', 'access_token' => 'token']);
        $layout = Layout::create(['name' => 'Headline', 'slug' => 'headline', 'template' => '<h2>:title</h2>{{body}}<p>:body</p>{{/body}}<img src=":image">', 'grayscale' => false]);

        $this->rule = Rule::create([
            'name' => 'English → Brand',
            'feed_id' => $this->english->id,
            'instagram_account_id' => $account->id,
            'layout_id' => $layout->id,
            'caption_template' => Rule::DEFAULT_CAPTION,
            'use_ai' => true,
            'group_stories' => true,
            'auto_publish' => true,
        ]);

        // First checks only record what is already there.
        app(FeedImporter::class)->import($this->english);
        app(FeedImporter::class)->import($this->armenian);
    }

    private function fetch(): void
    {
        app(FeedImporter::class)->import($this->english->fresh());
        app(FeedImporter::class)->import($this->armenian->fresh());
    }

    public function test_articles_about_the_same_event_become_one_story(): void
    {
        $this->feeds['en.example'] = ['Ararat win the cup final', 'Parliament passes budget'];
        $this->feeds['hy.example'] = ['Արարատը հաղթեց եզրափակիչում'];
        $this->fetch();

        $final = FeedItem::where('title', 'Ararat win the cup final')->first();
        $armenian = FeedItem::where('title', 'Արարատը հաղթեց եզրափակիչում')->first();
        $budget = FeedItem::where('title', 'Parliament passes budget')->first();

        $this->assertNotNull($final->story_id);
        $this->assertSame($final->story_id, $armenian->story_id);
        $this->assertNotSame($final->story_id, $budget->story_id);
        $this->assertCount(3, $final->fresh()->embedding);
    }

    public function test_group_rules_wait_then_make_one_post_from_all_sources(): void
    {
        $this->feeds['en.example'] = ['Ararat win the cup final'];
        $this->feeds['hy.example'] = ['Արարատը հաղթեց եզրափակիչում'];
        $this->fetch();

        // Nothing is posted while the story is still collecting sources.
        $this->assertSame(0, Post::count());
        $this->assertSame(0, app(StoryPoster::class)->postReady());

        $this->travel(46)->minutes();
        $this->assertSame(1, app(StoryPoster::class)->postReady());

        $post = Post::sole();
        $final = FeedItem::where('title', 'Ararat win the cup final')->first();
        $this->assertSame($final->id, $post->feed_item_id, 'the rule\'s own feed is the main source');
        $this->assertSame($final->story_id, $post->story_id);
        $this->assertSame('Compares how both outlets covered the final.', $post->ai_angle);
        $this->assertStringStartsWith('Ararat win the cup — what two outlets saw', $post->caption);
        $this->assertNull($post->slides[0]['image_url'], 'no publisher photo on the cover');
        $this->assertNotNull($post->slides[1]['image_url']);
        $this->assertSame(PostStatus::Queued, $post->status);

        // Both articles went to the AI, the main one first.
        $prompt = $this->chats[0]['messages'][1]['content'];
        $this->assertStringContainsString('SOURCE 1 (English News)', $prompt);
        $this->assertStringContainsString('SOURCE 2 (Armenian News)', $prompt);
        $this->assertLessThan(strpos($prompt, 'SOURCE 2'), strpos($prompt, 'SOURCE 1'));
        $this->assertStringContainsString('2 SOURCES', $this->chats[0]['messages'][0]['content']);

        // Once per story and account.
        $this->assertSame(0, app(StoryPoster::class)->postReady());
    }

    public function test_stories_only_reported_by_other_feeds_get_no_post(): void
    {
        $this->feeds['hy.example'] = ['Արարատը հաղթեց եզրափակիչում'];
        $this->fetch();

        $this->travel(46)->minutes();

        $this->assertSame(0, app(StoryPoster::class)->postReady());
    }

    public function test_rules_without_grouping_still_post_each_article_right_away(): void
    {
        $this->rule->update(['group_stories' => false, 'auto_publish' => false]);
        $this->feeds['en.example'] = ['Ararat win the cup final'];
        $this->fetch();

        $post = Post::sole();
        $this->assertNull($post->story_id);
        $this->assertSame('Ararat win the cup — what two outlets saw', strtok($post->caption, "\n"));
        $this->assertStringContainsString('one SOURCE article', $this->chats[0]['messages'][0]['content']);
    }
}
