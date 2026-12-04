<?php

namespace Tests\Feature\RssToInstagram;

use App\Enums\PostStatus;
use App\Jobs\PublishPost;
use App\Models\InstagramAccount;
use App\Models\Post;
use App\Models\User;
use App\Services\Social\BlueskyPublisher;
use App\Services\Social\CaptionFitter;
use App\Services\Social\FacebookPublisher;
use App\Services\Social\TelegramPublisher;
use App\Services\Social\ThreadsPublisher;
use App\Services\Social\XPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SocialPublishersTest extends TestCase
{
    use RefreshDatabase;

    private const CAPTION = "Ararat win the derby 2-1 in stoppage time\n\nA late header settled a tense match in Yerevan.\n\nRead more: https://example.com/derby\n\n#football #armenia #ararat";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['instagram.image_disk' => 'public']);
    }

    private function account(string $platform, array $attributes = []): InstagramAccount
    {
        return InstagramAccount::create([
            'platform' => $platform,
            'name' => ucfirst($platform),
            'ig_user_id' => '123',
            'access_token' => 'token',
            'active' => true,
            ...$attributes,
        ]);
    }

    private function makePost(InstagramAccount $account, int $slides = 3, string $caption = self::CAPTION): Post
    {
        $paths = [];
        for ($i = 1; $i <= $slides; $i++) {
            $img = imagecreatetruecolor(20, 25);
            ob_start();
            imagejpeg($img);
            Storage::disk('public')->put($paths[] = "posts/slide-{$i}.jpg", ob_get_clean());
        }

        return Post::create([
            'instagram_account_id' => $account->id,
            'caption' => $caption,
            'images' => $paths,
            'image_path' => $paths[0],
            'slides' => [['title' => 'Ararat win the derby']],
            'status' => PostStatus::Queued,
        ]);
    }

    public function test_captions_are_fitted_the_way_each_network_counts(): void
    {
        $this->assertSame(['text' => 'Short #one', 'changed' => false], CaptionFitter::fit('Short #one', 300));

        $threads = CaptionFitter::fit(self::CAPTION, 500, 'chars', 1);
        $this->assertStringEndsWith('#football', $threads['text']);
        $this->assertStringNotContainsString('#armenia', $threads['text']);

        $x = CaptionFitter::fit(self::CAPTION, 280, 'x', null, true);
        $this->assertStringNotContainsString('https://', $x['text']);
        $this->assertStringNotContainsString('Read more', $x['text']);
        $this->assertLessThanOrEqual(280, CaptionFitter::xLength($x['text']));

        $long = CaptionFitter::fit(str_repeat('Բառ ', 200).'#tag', 300, 'graphemes');
        $this->assertStringEndsWith('…', $long['text']);
        $this->assertLessThanOrEqual(300, CaptionFitter::length($long['text'], 'graphemes'));

        $this->assertSame(23, CaptionFitter::xLength('https://example.com/a/very/long/path'));
        $this->assertSame(2, CaptionFitter::xLength('😀'));
        $this->assertSame(3, CaptionFitter::xLength('Բառ'));
    }

    public function test_facebook_posts_several_photos_as_one_post(): void
    {
        $n = 0;
        Http::fake([
            '*/123/photos' => function () use (&$n) {
                return Http::response(['id' => 'photo'.(++$n)]);
            },
            '*/123/feed' => Http::response(['id' => '123_999']),
            '*/123_999*' => Http::response(['permalink_url' => 'https://www.facebook.com/123/posts/999']),
        ]);

        $result = app(FacebookPublisher::class)->publish($account = $this->account('facebook'), $this->makePost($account));

        $this->assertSame('123_999', $result['id']);
        $this->assertSame('https://www.facebook.com/123/posts/999', $result['permalink']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/photos') && $r['published'] === 'false');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/feed')
            && $r['attached_media[2]'] === '{"media_fbid":"photo3"}'
            && $r['message'] === self::CAPTION);
    }

    public function test_threads_makes_a_carousel_with_one_hashtag(): void
    {
        $n = 0;
        Http::fake([
            'graph.threads.net/v1.0/123/threads' => function () use (&$n) {
                return Http::response(['id' => 'c'.(++$n)]);
            },
            'graph.threads.net/v1.0/123/threads_publish' => Http::response(['id' => 'm1']),
            'graph.threads.net/v1.0/c*' => Http::response(['status' => 'FINISHED']),
            'graph.threads.net/v1.0/m1*' => Http::response(['permalink' => 'https://www.threads.com/@b/post/x']),
        ]);

        $result = app(ThreadsPublisher::class)->publish($account = $this->account('threads'), $this->makePost($account));

        $this->assertSame('m1', $result['id']);
        $this->assertStringContainsString('one hashtag', $result['note']);
        Http::assertSent(fn (Request $r) => ($r['media_type'] ?? null) === 'CAROUSEL'
            && $r['children'] === 'c1,c2,c3'
            && str_ends_with($r['text'], '#football'));
    }

    public function test_telegram_sends_an_album_with_the_caption_under_the_first_photo(): void
    {
        Http::fake(['api.telegram.org/bottoken/sendMediaGroup' => Http::response(['ok' => true, 'result' => [['message_id' => 7], ['message_id' => 8], ['message_id' => 9]]])]);

        $account = $this->account('telegram', ['ig_user_id' => '-1001234', 'username' => 'armsport']);
        $result = app(TelegramPublisher::class)->publish($account, $this->makePost($account));

        $this->assertSame('7,8,9', $result['id']);
        $this->assertSame('https://t.me/armsport/7', $result['permalink']);
        Http::assertSent(function (Request $r) {
            if (! str_ends_with($r->url(), '/sendMediaGroup') || ! $r->isMultipart()) {
                return false;
            }
            $parts = collect($r->data())->keyBy('name');
            $media = json_decode($parts['media']['contents'], true);

            return count($media) === 3 && $media[0]['caption'] === self::CAPTION && ! isset($media[1]['caption'])
                && $media[2]['media'] === 'attach://p2' && $parts->has('p2') && $parts['chat_id']['contents'] === '-1001234';
        });
    }

    public function test_bluesky_posts_four_images_with_clickable_links_and_tags(): void
    {
        Http::fake([
            'bsky.social/xrpc/com.atproto.server.createSession' => Http::response(['accessJwt' => 'a', 'refreshJwt' => 'r', 'did' => 'did:plc:abc', 'handle' => 'armsport.bsky.social']),
            'bsky.social/xrpc/com.atproto.repo.uploadBlob' => Http::response(['blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafk'], 'mimeType' => 'image/jpeg', 'size' => 100]]),
            'bsky.social/xrpc/com.atproto.repo.createRecord' => Http::response(['uri' => 'at://did:plc:abc/app.bsky.feed.post/3kxyz', 'cid' => 'c']),
        ]);

        $account = $this->account('bluesky', ['username' => 'armsport.bsky.social', 'ig_user_id' => 'armsport.bsky.social']);
        $result = app(BlueskyPublisher::class)->publish($account, $this->makePost($account, 6));

        $this->assertSame('https://bsky.app/profile/armsport.bsky.social/post/3kxyz', $result['permalink']);
        $this->assertStringContainsString('slides 5–6 were left out', $result['note']);
        $this->assertSame('did:plc:abc', $account->fresh()->ig_user_id);
        Http::assertSentCount(1 + 4 + 1);

        Http::assertSent(function (Request $r) {
            if (! str_ends_with($r->url(), 'createRecord')) {
                return false;
            }
            $record = $r['record'];
            $features = collect($record['facets'])->pluck('features.0.$type')->countBy();
            $link = collect($record['facets'])->firstWhere('features.0.$type', 'app.bsky.richtext.facet#link');

            return count($record['embed']['images']) === 4
                && $features['app.bsky.richtext.facet#tag'] === 3
                && substr($record['text'], $link['index']['byteStart'], $link['index']['byteEnd'] - $link['index']['byteStart']) === 'https://example.com/derby';
        });
    }

    public function test_x_refreshes_the_login_uploads_four_images_and_leaves_out_links(): void
    {
        config(['services.x.client_id' => 'cid', 'services.x.client_secret' => 'secret']);
        $m = 0;
        Http::fake([
            'api.x.com/2/oauth2/token' => Http::response(['access_token' => 'new', 'refresh_token' => 'r2', 'expires_in' => 7200]),
            'api.x.com/2/media/upload' => function () use (&$m) {
                return Http::response(['data' => ['id' => 'media'.(++$m)]]);
            },
            'api.x.com/2/tweets' => Http::response(['data' => ['id' => '555', 'text' => '…']], 201),
        ]);

        $account = $this->account('x', ['username' => 'armsport', 'refresh_token' => 'r1', 'token_expires_at' => now()->subMinute(), 'settings' => ['strip_links' => true]]);
        $result = app(XPublisher::class)->publish($account, $this->makePost($account, 5));

        $this->assertSame('https://x.com/armsport/status/555', $result['permalink']);
        $this->assertSame('r2', $account->fresh()->refresh_token);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/oauth2/token') && $r['grant_type'] === 'refresh_token' && $r->hasHeader('Authorization', 'Basic '.base64_encode('cid:secret')));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/2/tweets')
            && $r['media']['media_ids'] === ['media1', 'media2', 'media3', 'media4']
            && ! str_contains($r['text'], 'https://')
            && $r->hasHeader('Authorization', 'Bearer new'));
    }

    public function test_the_publish_job_uses_the_network_and_keeps_the_note(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 42]])]);
        $account = $this->account('telegram', ['ig_user_id' => '@armsport', 'username' => 'armsport']);
        $post = $this->makePost($account, 1, str_repeat('Long text ', 150));

        PublishPost::dispatchSync($post);

        $post->refresh();
        $this->assertSame(PostStatus::Published, $post->status);
        $this->assertSame('42', $post->ig_media_id);
        $this->assertStringContainsString('shortened to fit Telegram', $post->error);
    }

    public function test_bluesky_skips_video_posts_with_a_clear_message(): void
    {
        $account = $this->account('bluesky', ['username' => 'a.bsky.social']);
        $post = $this->makePost($account, 1);
        $post->update(['media_type' => Post::VIDEO, 'video_path' => 'videos/a.mp4']);
        Storage::disk('public')->put('videos/a.mp4', 'x');

        PublishPost::dispatchSync($post);

        $this->assertSame(PostStatus::Failed, $post->fresh()->status);
        $this->assertStringContainsString('Bluesky video posts are not supported', $post->fresh()->error);
    }

    public function test_accounts_are_added_and_checked_per_network(): void
    {
        Http::fake([
            'api.telegram.org/bot123456789:*/getMe' => Http::response(['ok' => true, 'result' => ['id' => 9, 'username' => 'armbot']]),
            'api.telegram.org/bot123456789:*/getChat' => Http::response(['ok' => true, 'result' => ['id' => -1005, 'title' => 'ArmSport', 'username' => 'armsport', 'type' => 'channel']]),
            'api.telegram.org/bot123456789:*/getChatMember' => Http::response(['ok' => true, 'result' => ['status' => 'administrator', 'can_post_messages' => true]]),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('accounts.store'), [
            'platform' => 'telegram',
            'name' => 'ArmSport channel',
            'access_token' => '123456789:AAHfakeTokenForTestsOnly_1234567890abc',
            'ig_user_id' => '@armsport',
            'silent' => true,
            'active' => true,
        ])->assertRedirect(route('accounts.index'))->assertSessionHas('success', 'Account added. Connected to @armsport.');

        $account = InstagramAccount::sole();
        $this->assertSame('-1005', $account->ig_user_id);
        $this->assertTrue($account->setting('silent'));

        $this->actingAs($user)->post(route('accounts.store'), ['platform' => 'telegram', 'name' => 'x', 'access_token' => 'nope', 'ig_user_id' => 'armsport'])
            ->assertSessionHasErrors(['access_token', 'ig_user_id']);

        $this->actingAs($user)->post(route('accounts.store'), ['platform' => 'x', 'name' => 'x'])->assertSessionHasErrors('platform');
        $this->actingAs($user)->get(route('accounts.create', ['platform' => 'bluesky']))->assertOk();
        $this->actingAs($user)->get(route('accounts.create', ['platform' => 'myspace']))->assertNotFound();
    }

    public function test_x_sign_in_creates_the_account(): void
    {
        config(['services.x.client_id' => 'cid', 'services.x.client_secret' => 'secret', 'app.url' => 'https://arm.test']);
        Http::fake([
            'api.x.com/2/oauth2/token' => Http::response(['access_token' => 'at', 'refresh_token' => 'rt', 'expires_in' => 7200, 'scope' => XPublisher::SCOPES]),
            'api.x.com/2/users/me' => Http::response(['data' => ['id' => '777', 'username' => 'armsport', 'name' => 'ArmSport']]),
        ]);
        $user = User::factory()->create();

        $location = $this->actingAs($user)->post(route('accounts.x.connect'), [], ['X-Inertia' => 'true'])->headers->get('X-Inertia-Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertStringStartsWith('https://x.com/i/oauth2/authorize', $location);
        $this->assertSame('https://arm.test/accounts/x/callback', $query['redirect_uri']);
        $this->assertSame('S256', $query['code_challenge_method']);

        $this->actingAs($user)->get(route('accounts.x.callback', ['code' => 'c', 'state' => $query['state']]))->assertRedirect();

        $account = InstagramAccount::sole();
        $this->assertSame(['x', '777', 'armsport', 'rt'], [$account->platform, $account->ig_user_id, $account->username, $account->refresh_token]);
        $this->assertTrue($account->setting('strip_links'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/oauth2/token') && $r['code_verifier'] !== null && $r['grant_type'] === 'authorization_code');
    }
}
