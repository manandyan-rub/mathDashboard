<?php

namespace App\Services;

use App\Models\InstagramAccount;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * TikTok Content Posting API: photo posts (1–35 images) published directly
 * to the creator's profile, pulled from public image URLs.
 *
 * Requirements on the TikTok side (developers.tiktok.com):
 *  - Login Kit + Content Posting API with Direct Post, scopes user.info.basic and video.publish
 *  - the redirect URI {APP_URL}/accounts/tiktok/callback
 *  - the image URL prefix (e.g. {APP_URL}/storage/posts/) verified under "URL properties"
 *  - until the app passes TikTok's audit, posts can only be private (SELF_ONLY)
 */
class TikTokPublisher
{
    public const PRIVACY_LABELS = [
        'PUBLIC_TO_EVERYONE' => 'Everyone',
        'MUTUAL_FOLLOW_FRIENDS' => 'Friends',
        'FOLLOWER_OF_CREATOR' => 'Followers',
        'SELF_ONLY' => 'Only me',
    ];

    public function configured(): bool
    {
        return filled(config('tiktok.client_key')) && filled(config('tiktok.client_secret'));
    }

    public function authorizeUrl(string $state): string
    {
        return config('tiktok.authorize_url').'?'.http_build_query([
            'client_key' => config('tiktok.client_key'),
            'scope' => config('tiktok.scopes'),
            'response_type' => 'code',
            'redirect_uri' => $this->redirectUri(),
            'state' => $state,
        ]);
    }

    public function redirectUri(): string
    {
        return rtrim(config('app.url'), '/').'/accounts/tiktok/callback';
    }

    /**
     * @return array{access_token: string, refresh_token: string, open_id: string, expires_in: int, refresh_expires_in: int, scope: string}
     */
    public function exchangeCode(string $code): array
    {
        return $this->tokenRequest([
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $this->redirectUri(),
        ]);
    }

    /** Access tokens last 24 hours; refresh tokens a year. Refreshes when close to expiry. */
    public function ensureFreshToken(InstagramAccount $account): void
    {
        if ($account->token_expires_at && $account->token_expires_at->isAfter(now()->addMinutes(10))) {
            return;
        }

        if (! $account->refresh_token) {
            throw new RuntimeException('The TikTok login has expired. Connect the account again.');
        }

        $tokens = $this->tokenRequest([
            'grant_type' => 'refresh_token',
            'refresh_token' => $account->refresh_token,
        ]);

        $account->update($this->tokenAttributes($tokens));
    }

    /** @return array<string, mixed> account attributes from a token response */
    public function tokenAttributes(array $tokens): array
    {
        return [
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'] ?? null,
            'token_expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 86400)),
            'refresh_expires_at' => isset($tokens['refresh_expires_in']) ? now()->addSeconds((int) $tokens['refresh_expires_in']) : null,
        ];
    }

    /** @return array{display_name: ?string, avatar_url: ?string} */
    public function userInfo(string $accessToken): array
    {
        $data = $this->data(Http::withToken($accessToken)->get($this->api('/user/info/'), [
            'fields' => 'open_id,display_name,avatar_url',
        ]), 'Could not read the TikTok profile');

        return ['display_name' => data_get($data, 'user.display_name'), 'avatar_url' => data_get($data, 'user.avatar_url')];
    }

    /**
     * What this creator may post right now: privacy options, nickname, etc.
     * Also proves the token works.
     *
     * @return array{creator_username: ?string, creator_nickname: ?string, privacy_level_options: list<string>, comment_disabled: bool}
     */
    public function creatorInfo(InstagramAccount $account): array
    {
        $this->ensureFreshToken($account);

        // TikTok wants an empty JSON object ({}); a plain post() would send an empty list ([]).
        $data = $this->data(
            $this->client($account)->withBody('{}', 'application/json; charset=UTF-8')->post($this->api('/post/publish/creator_info/query/')),
            'TikTok rejected the account',
        );

        return [
            'creator_username' => $data['creator_username'] ?? null,
            'creator_nickname' => $data['creator_nickname'] ?? null,
            'creator_avatar_url' => $data['creator_avatar_url'] ?? null,
            'privacy_level_options' => array_values($data['privacy_level_options'] ?? []),
            'comment_disabled' => (bool) ($data['comment_disabled'] ?? false),
            'duet_disabled' => (bool) ($data['duet_disabled'] ?? false),
            'stitch_disabled' => (bool) ($data['stitch_disabled'] ?? false),
            'max_video_post_duration_sec' => $data['max_video_post_duration_sec'] ?? null,
        ];
    }

    /**
     * Publishes 1–35 images as one TikTok photo post and waits for TikTok to
     * finish processing.
     *
     * @param  list<string>  $imageUrls
     * @return array{id: string, permalink: ?string, note: ?string}
     */
    public function publishPhotos(InstagramAccount $account, array $imageUrls, string $title, string $description, ?array $choices = null): array
    {
        if ($imageUrls === [] || count($imageUrls) > 35) {
            throw new RuntimeException('A TikTok photo post needs 1 to 35 images.');
        }

        $this->ensureFreshToken($account);
        $o = $this->options($account, $this->creatorInfo($account), $choices);

        $data = $this->data($this->client($account)->post($this->api('/post/publish/content/init/'), [
            'post_info' => [
                'title' => Str::limit($title, config('tiktok.title_max_length') - 1, '…'),
                'description' => mb_substr($description, 0, config('tiktok.description_max_length')),
                'privacy_level' => $o['privacy_level'],
                'disable_comment' => $o['disable_comment'],
                'auto_add_music' => (bool) $account->setting('auto_add_music', true),
                'brand_organic_toggle' => $o['brand_organic_toggle'],
                'brand_content_toggle' => $o['brand_content_toggle'],
            ],
            'source_info' => [
                'source' => 'PULL_FROM_URL',
                'photo_cover_index' => 0,
                'photo_images' => array_values($imageUrls),
            ],
            'post_mode' => 'DIRECT_POST',
            'media_type' => 'PHOTO',
        ]), 'TikTok did not accept the post');

        $publishId = $data['publish_id'] ?? null;
        if (! $publishId) {
            throw new RuntimeException('TikTok did not return a publish ID.');
        }

        return $this->waitForPublish($account, $publishId);
    }

    /**
     * Publishes an MP4 as a TikTok video. For videos, TikTok uses the
     * "title" as the caption (up to 2,200 characters).
     *
     * @return array{id: string, permalink: ?string, note: ?string}
     */
    public function publishVideo(InstagramAccount $account, string $videoUrl, string $caption, ?float $durationSeconds = null, ?array $choices = null): array
    {
        $this->ensureFreshToken($account);

        $info = $this->creatorInfo($account);
        $max = (int) ($info['max_video_post_duration_sec'] ?? 0);
        if ($max && $durationSeconds && $durationSeconds > $max) {
            throw new RuntimeException("TikTok allows videos up to {$max} seconds for this account; this one is ".round($durationSeconds).' seconds.');
        }

        $o = $this->options($account, $info, $choices);

        $data = $this->data($this->client($account)->post($this->api('/post/publish/video/init/'), [
            'post_info' => [
                'title' => mb_substr($caption, 0, 2200),
                'privacy_level' => $o['privacy_level'],
                'disable_comment' => $o['disable_comment'],
                'disable_duet' => $o['disable_duet'],
                'disable_stitch' => $o['disable_stitch'],
                'brand_organic_toggle' => $o['brand_organic_toggle'],
                'brand_content_toggle' => $o['brand_content_toggle'],
                'video_cover_timestamp_ms' => 1000,
            ],
            'source_info' => [
                'source' => 'PULL_FROM_URL',
                'video_url' => $videoUrl,
            ],
        ]), 'TikTok did not accept the video');

        $publishId = $data['publish_id'] ?? null;
        if (! $publishId) {
            throw new RuntimeException('TikTok did not return a publish ID.');
        }

        return $this->waitForPublish($account, $publishId, 'video', attempts: 100);
    }

    /** @return array{id: string, permalink: ?string, note: ?string} */
    /**
     * The settings for one post: what the user chose in the publish dialog,
     * or (for automatic posting) the account's defaults. Interactions the
     * creator turned off in TikTok stay off.
     *
     * @return array{privacy_level: string, disable_comment: bool, disable_duet: bool, disable_stitch: bool, brand_organic_toggle: bool, brand_content_toggle: bool}
     */
    private function options(InstagramAccount $account, array $info, ?array $choices): array
    {
        $privacy = $choices['privacy_level'] ?? $account->setting('privacy_level', 'SELF_ONLY');
        if ($info['privacy_level_options'] && ! in_array($privacy, $info['privacy_level_options'], true)) {
            throw new RuntimeException("TikTok does not allow the privacy \"{$privacy}\" for this account. Choose another one.");
        }

        $branded = (bool) ($choices['brand_content_toggle'] ?? false);
        if ($branded && $privacy === 'SELF_ONLY') {
            throw new RuntimeException('Branded content can\'t be private ("Only me"). Choose another privacy level.');
        }

        $allow = fn (string $what, bool $default) => $choices !== null ? (bool) ($choices["allow_{$what}"] ?? false) : $default;

        return [
            'privacy_level' => $privacy,
            'disable_comment' => $info['comment_disabled'] || ! $allow('comment', ! $account->setting('disable_comment', false)),
            'disable_duet' => $info['duet_disabled'] || ! $allow('duet', true),
            'disable_stitch' => $info['stitch_disabled'] || ! $allow('stitch', true),
            'brand_organic_toggle' => (bool) ($choices['brand_organic_toggle'] ?? false),
            'brand_content_toggle' => $branded,
        ];
    }

    private function waitForPublish(InstagramAccount $account, string $publishId, string $kind = 'photo', int $attempts = 40): array
    {
        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            $data = $this->data($this->client($account)->post($this->api('/post/publish/status/fetch/'), [
                'publish_id' => $publishId,
            ]), 'Could not check the TikTok post status');

            $status = $data['status'] ?? null;

            if ($status === 'PUBLISH_COMPLETE') {
                $postId = $data['publicaly_available_post_id'][0] ?? null;
                $username = $account->username;

                return [
                    'id' => (string) ($postId ?? $publishId),
                    'permalink' => $postId && $username ? "https://www.tiktok.com/@{$username}/{$kind}/{$postId}" : null,
                    'note' => $postId ? null : 'Published privately, so TikTok gives no public link.',
                ];
            }

            if ($status === 'FAILED') {
                throw new RuntimeException('TikTok could not publish the post: '.($data['fail_reason'] ?? 'unknown reason').$this->failHint($data['fail_reason'] ?? ''));
            }

            Sleep::for(3)->seconds();
        }

        return ['id' => $publishId, 'permalink' => null, 'note' => 'TikTok is still processing the post; check the TikTok app.'];
    }

    private function failHint(string $reason): string
    {
        return match (true) {
            str_contains($reason, 'url_ownership') || str_contains($reason, 'domain') => ' — verify the image URL prefix ('.rtrim(config('app.url'), '/').'/storage/posts/) under "URL properties" in the TikTok developer portal.',
            str_contains($reason, 'picture_size') || str_contains($reason, 'file_format') => ' — the image size or format was not accepted.',
            str_contains($reason, 'spam') || str_contains($reason, 'frequency') => ' — TikTok is limiting how often this account can post.',
            default => '',
        };
    }

    private function tokenRequest(array $params): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('Set TIKTOK_CLIENT_KEY and TIKTOK_CLIENT_SECRET in .env.');
        }

        $response = Http::asForm()->acceptJson()->post($this->api('/oauth/token/'), [
            'client_key' => config('tiktok.client_key'),
            'client_secret' => config('tiktok.client_secret'),
            ...$params,
        ]);

        if ($response->failed() || ! $response->json('access_token')) {
            throw new RuntimeException('TikTok login failed: '.($response->json('error_description') ?? $response->json('error') ?? 'HTTP '.$response->status()));
        }

        return $response->json();
    }

    private function client(InstagramAccount $account): PendingRequest
    {
        return Http::withToken($account->access_token)
            ->acceptJson()
            ->withHeaders(['Content-Type' => 'application/json; charset=UTF-8'])
            ->connectTimeout(10)
            ->timeout(60);
    }

    /** TikTok answers {data: {...}, error: {code: "ok" | ..., message}}. */
    /** TikTok error codes whose own message ("review our guidelines") does not say what to do. */
    private const EXPLAIN = [
        'unaudited_client_can_only_post_to_private_accounts' => 'until TikTok approves (audits) this app, it can only post to a TikTok account that is set to private. In the TikTok app: Profile → ☰ → Settings and privacy → Privacy → turn on "Private account", then try again.',
        'url_ownership_unverified' => 'the media address is not verified. Verify the site root (APP_URL/) as a URL prefix in the TikTok developer portal.',
        'spam_risk_too_many_posts' => 'TikTok\'s daily posting limit for this account was reached. Try again tomorrow.',
        'spam_risk_user_banned_from_posting' => 'TikTok does not allow this account to post right now.',
        'reached_active_user_cap' => 'this app reached TikTok\'s daily limit of users who can post. Try again later.',
        'privacy_level_option_mismatch' => 'the privacy level is not allowed for this account any more. Pick another one in the account settings.',
        'scope_not_authorized' => 'the video.publish permission is missing. Add it to the app in the TikTok portal, then connect the account again.',
        'access_token_invalid' => 'the TikTok login expired or was revoked. Connect the account again.',
    ];

    private function data(Response $response, string $context): array
    {
        $code = $response->json('error.code');

        if ($response->failed() || ($code && $code !== 'ok')) {
            $message = self::EXPLAIN[$code] ?? ($response->json('error.message') ?: 'HTTP '.$response->status());

            throw new RuntimeException("{$context}: {$message}".($code ? " ({$code})" : ''));
        }

        return (array) $response->json('data', []);
    }

    private function api(string $path): string
    {
        return rtrim(config('tiktok.api_url'), '/').$path;
    }
}
