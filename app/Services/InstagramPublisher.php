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

    private function waitForContainer(string $containerId, InstagramAccount $account): void
    {
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $status = Http::get("{$this->api}/{$containerId}", [
                'fields' => 'status_code,status',
                'access_token' => $account->access_token,
            ])->json();

            $code = $status['status_code'] ?? null;

            if ($code === 'FINISHED' || $code === null) {
                return;
            }

            if (in_array($code, ['ERROR', 'EXPIRED'], true)) {
                throw new RuntimeException('Instagram could not process the image: '.($status['status'] ?? $code));
            }

            Sleep::for(2)->seconds();
        }

        throw new RuntimeException('Instagram took too long to process the image.');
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
