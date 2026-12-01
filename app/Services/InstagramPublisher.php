<?php

namespace App\Services;

use App\Models\InstagramAccount;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Instagram Graph API content publishing: create a media container from a
 * public image URL, wait until Instagram has fetched it, then publish.
 */
class InstagramPublisher
{
    private string $api;

    public function __construct()
    {
        $this->api = rtrim(config('instagram.graph_url'), '/');
    }

    /**
     * Publishes an MP4 as a Reel (also shown in the profile grid). Instagram
     * downloads and processes the video, which can take a few minutes.
     *
     * @return array{id: string, permalink: ?string}
     */
    public function publishReel(InstagramAccount $account, string $videoUrl, string $caption): array
    {
        $containerId = $this->id(Http::asForm()->post("{$this->api}/{$account->ig_user_id}/media", [
            'media_type' => 'REELS',
            'video_url' => $videoUrl,
            'caption' => mb_substr($caption, 0, config('instagram.caption_max_length')),
            'share_to_feed' => 'true',
            'access_token' => $account->access_token,
        ]), 'Could not create the Instagram Reel');

        $this->waitForContainer($containerId, $account, maxSeconds: 600, interval: 5);

        return $this->publishContainer($account, $containerId);
    }

    /**
     * @return array{id: string, permalink: ?string}
     */
    public function publishImage(InstagramAccount $account, string $imageUrl, string $caption): array
    {
        $containerId = $this->id(Http::asForm()->post("{$this->api}/{$account->ig_user_id}/media", [
            'image_url' => $imageUrl,
            'caption' => mb_substr($caption, 0, config('instagram.caption_max_length')),
            'access_token' => $account->access_token,
        ]), 'Could not create the Instagram media container');

        $this->waitForContainer($containerId, $account);

        return $this->publishContainer($account, $containerId);
    }

    /**
     * Publishes 2–10 images as one carousel post.
     *
     * @param  list<string>  $imageUrls
     * @return array{id: string, permalink: ?string}
     */
    public function publishCarousel(InstagramAccount $account, array $imageUrls, string $caption): array
    {
        if (count($imageUrls) < 2 || count($imageUrls) > 10) {
            throw new RuntimeException('A carousel needs 2 to 10 images.');
        }

        $children = [];
        foreach ($imageUrls as $i => $url) {
            $children[] = $childId = $this->id(Http::asForm()->post("{$this->api}/{$account->ig_user_id}/media", [
                'image_url' => $url,
                'is_carousel_item' => 'true',
                'access_token' => $account->access_token,
            ]), 'Could not upload carousel slide '.($i + 1));
            $this->waitForContainer($childId, $account);
        }

        $containerId = $this->id(Http::asForm()->post("{$this->api}/{$account->ig_user_id}/media", [
            'media_type' => 'CAROUSEL',
            'children' => implode(',', $children),
            'caption' => mb_substr($caption, 0, config('instagram.caption_max_length')),
            'access_token' => $account->access_token,
        ]), 'Could not create the Instagram carousel');

        $this->waitForContainer($containerId, $account);

        return $this->publishContainer($account, $containerId);
    }

    /** @return array{id: string, permalink: ?string} */
    private function publishContainer(InstagramAccount $account, string $containerId): array
    {
        $mediaId = $this->id(Http::asForm()->retry(3, 2000, throw: false)->post("{$this->api}/{$account->ig_user_id}/media_publish", [
            'creation_id' => $containerId,
            'access_token' => $account->access_token,
        ]), 'Instagram did not publish the post');

        $permalink = Http::get("{$this->api}/{$mediaId}", [
            'fields' => 'permalink',
            'access_token' => $account->access_token,
        ])->json('permalink');

        return ['id' => $mediaId, 'permalink' => $permalink];
    }

    /** Deletes a published post from Instagram. */
    public function deleteMedia(InstagramAccount $account, string $mediaId): void
    {
        $response = Http::delete("{$this->api}/{$mediaId}?".http_build_query(['access_token' => $account->access_token]));

        if ($response->failed() || $response->json('success') === false) {
            throw new RuntimeException($this->error($response, 'Instagram did not delete the post'));
        }
    }

    /**
     * Checks the token and account ID by reading the profile.
     *
     * @return array{username: ?string, name: ?string}
     */
    public function verify(InstagramAccount $account): array
    {
        $response = Http::get("{$this->api}/{$account->ig_user_id}", [
            'fields' => 'username,name',
            'access_token' => $account->access_token,
        ]);

        if ($response->failed()) {
            throw new RuntimeException($this->error($response, 'Instagram rejected the account ID or token'));
        }

        return ['username' => $response->json('username'), 'name' => $response->json('name')];
    }

    /**
     * Exchanges a token for a long-lived one (~60 days). Needs FACEBOOK_APP_ID
     * and FACEBOOK_APP_SECRET.
     *
     * @return array{token: string, expires_in: ?int}
     */
    public function exchangeForLongLivedToken(string $token): array
    {
        if (! config('instagram.app_id') || ! config('instagram.app_secret')) {
            throw new RuntimeException('Set FACEBOOK_APP_ID and FACEBOOK_APP_SECRET in .env to refresh tokens.');
        }

        $response = Http::get("{$this->api}/oauth/access_token", [
            'grant_type' => 'fb_exchange_token',
            'client_id' => config('instagram.app_id'),
            'client_secret' => config('instagram.app_secret'),
            'fb_exchange_token' => $token,
        ]);

        if ($response->failed() || ! $response->json('access_token')) {
            throw new RuntimeException($this->error($response, 'Token exchange failed'));
        }

        return ['token' => $response->json('access_token'), 'expires_in' => $response->json('expires_in')];
    }

    private function waitForContainer(string $containerId, InstagramAccount $account, int $maxSeconds = 60, int $interval = 2): void
    {
        for ($attempt = 0; $attempt < intdiv($maxSeconds, $interval); $attempt++) {
            $status = Http::get("{$this->api}/{$containerId}", [
                'fields' => 'status_code,status',
                'access_token' => $account->access_token,
            ])->json();

            $code = $status['status_code'] ?? null;

            if ($code === 'FINISHED' || $code === null) {
                return;
            }

            if (in_array($code, ['ERROR', 'EXPIRED'], true)) {
                throw new RuntimeException('Instagram could not process the media: '.($status['status'] ?? $code));
            }

            Sleep::for($interval)->seconds();
        }

        throw new RuntimeException('Instagram took too long to process the media.');
    }

    private function id(Response $response, string $context): string
    {
        $id = $response->json('id');

        if ($response->failed() || ! $id) {
            throw new RuntimeException($this->error($response, $context));
        }

        return (string) $id;
    }

    private function error(Response $response, string $context): string
    {
        $message = $response->json('error.error_user_msg')
            ?? $response->json('error.message')
            ?? "HTTP {$response->status()}";

        return "{$context}: {$message}";
    }
}
