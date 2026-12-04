<?php

namespace App\Services\Social;

use App\Models\InstagramAccount;
use App\Models\Post;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * X (Twitter) API v2 with OAuth 2.0 (PKCE). Up to 4 images or one video
 * per post, 280 characters. X charges per request (pay-per-use): a post
 * that contains a link costs much more, so links are left out by default
 * (account setting "strip_links").
 */
class XPublisher extends BasePublisher
{
    public const API = 'https://api.x.com/2';

    public const MAX_TEXT = 280;

    public const MAX_IMAGES = 4;

    public const SCOPES = 'tweet.read tweet.write users.read media.write offline.access';

    private const CHUNK = 4 * 1024 * 1024;

    public function configured(): bool
    {
        return filled(config('services.x.client_id'));
    }

    public function redirectUri(): string
    {
        return rtrim(config('app.url'), '/').'/accounts/x/callback';
    }

    public function authorizeUrl(string $state, string $verifier): string
    {
        return 'https://x.com/i/oauth2/authorize?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.x.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'scope' => self::SCOPES,
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** @return array{access_token: string, refresh_token: ?string, expires_in: ?int, scope: ?string} */
    public function exchangeCode(string $code, string $verifier): array
    {
        return $this->token([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri(),
            'code_verifier' => $verifier,
        ]);
    }

    /** Access tokens last 2 hours; X gives a new refresh token every time. */
    public function ensureFreshToken(InstagramAccount $account): void
    {
        if ($account->token_expires_at && $account->token_expires_at->isAfter(now()->addMinutes(5))) {
            return;
        }
        if (! $account->refresh_token) {
            throw new RuntimeException('The X login has expired. Use "Connect X" to sign in again.');
        }

        $tokens = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $account->refresh_token]);
        $account->update($this->tokenAttributes($tokens));
    }

    public function tokenAttributes(array $tokens): array
    {
        return [
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'] ?? null,
            'token_expires_at' => isset($tokens['expires_in']) ? now()->addSeconds((int) $tokens['expires_in']) : null,
        ];
    }

    /** @return array{id: string, username: string, name: ?string} */
    public function me(string $accessToken): array
    {
        $response = Http::withToken($accessToken)->get(self::API.'/users/me');
        $this->check($response, 'X did not return the profile', $this->message($response));

        return $response->json('data');
    }

    public function verify(InstagramAccount $account): array
    {
        $this->ensureFreshToken($account);
        $me = $this->me($account->access_token);

        return ['username' => $me['username'], 'name' => $me['name'] ?? null];
    }

    public function publish(InstagramAccount $account, Post $post): array
    {
        $this->ensureFreshToken($account);
        $stripLinks = (bool) $account->setting('strip_links', true);
        $fit = CaptionFitter::fit((string) $post->caption, self::MAX_TEXT, 'x', null, $stripLinks);

        $mediaIds = $post->isVideo()
            ? [$this->uploadVideo($account, $this->videoBytes($post))]
            : array_map(fn (array $file) => $this->uploadImage($account, $file['bytes'], $file['name']), $this->imageFiles($post, self::MAX_IMAGES));

        $response = $this->client($account)->post(self::API.'/tweets', [
            'text' => $fit['text'],
            ...($mediaIds ? ['media' => ['media_ids' => $mediaIds]] : []),
        ]);
        $this->check($response, 'X did not publish the post', $this->message($response));
        $id = (string) $response->json('data.id');

        return [
            'id' => $id,
            'permalink' => 'https://x.com/'.($account->username ?: 'i/web').'/status/'.$id,
            'note' => $this->joinNotes(
                $fit['changed'] ? 'The text was shortened to fit X (280 characters'.($stripLinks ? ', links left out' : '').').' : null,
                $post->isVideo() ? null : $this->slidesNote($post, self::MAX_IMAGES, 'X'),
            ),
        ];
    }

    public function delete(InstagramAccount $account, Post $post): void
    {
        $this->ensureFreshToken($account);
        $response = $this->client($account)->delete(self::API.'/tweets/'.$post->ig_media_id);
        $this->check($response, 'X did not delete the post', $this->message($response));
    }

    private function uploadImage(InstagramAccount $account, string $bytes, string $name): string
    {
        $response = $this->client($account)->timeout(120)
            ->attach('media', $bytes, $name)
            ->post(self::API.'/media/upload', ['media_category' => 'tweet_image']);
        $this->check($response, 'X did not accept the image', $this->message($response));

        return (string) $response->json('data.id');
    }

    /** Chunked upload: initialize, append in parts, finalize, wait for processing. */
    private function uploadVideo(InstagramAccount $account, string $bytes): string
    {
        $init = $this->client($account)->post(self::API.'/media/upload/initialize', [
            'media_type' => 'video/mp4',
            'total_bytes' => strlen($bytes),
            'media_category' => 'tweet_video',
        ]);
        $this->check($init, 'X did not start the video upload', $this->message($init));
        $id = (string) $init->json('data.id');

        foreach (str_split($bytes, self::CHUNK) as $index => $chunk) {
            $append = $this->client($account)->timeout(300)
                ->attach('media', $chunk, 'video.mp4')
                ->post(self::API."/media/upload/{$id}/append", ['segment_index' => $index]);
            $this->check($append, 'X stopped the video upload at part '.($index + 1), $this->message($append));
        }

        $final = $this->client($account)->post(self::API."/media/upload/{$id}/finalize");
        $this->check($final, 'X did not finish the video upload', $this->message($final));

        $info = $final->json('data.processing_info');
        for ($i = 0; $info && $i < 120; $i++) {
            if (($info['state'] ?? null) === 'succeeded') {
                break;
            }
            if (($info['state'] ?? null) === 'failed') {
                throw new RuntimeException('X could not process the video: '.($info['error']['message'] ?? 'unknown error'));
            }
            Sleep::for(max(1, (int) ($info['check_after_secs'] ?? 3)))->seconds();
            $info = $this->client($account)->get(self::API.'/media/upload', ['command' => 'STATUS', 'media_id' => $id])->json('data.processing_info');
        }

        return $id;
    }

    private function token(array $params): array
    {
        $request = Http::asForm();
        $secret = config('services.x.client_secret');
        $request = $secret
            ? $request->withBasicAuth(config('services.x.client_id'), $secret)
            : $request;

        $response = $request->post(self::API.'/oauth2/token', [...$params, 'client_id' => config('services.x.client_id')]);
        if ($response->failed() || ! $response->json('access_token')) {
            throw new RuntimeException('X sign-in failed: '.($response->json('error_description') ?? $response->json('error') ?? "HTTP {$response->status()}"));
        }

        return $response->json();
    }

    private function client(InstagramAccount $account): PendingRequest
    {
        return Http::withToken($account->access_token)->acceptJson();
    }

    private function message(Response $response): string
    {
        $detail = $response->json('detail') ?? $response->json('errors.0.message') ?? $response->json('title');

        return match (true) {
            $response->status() === 402 || str_contains((string) $detail, 'credits') => 'your X developer account has no credits left. Add credits in the X Developer Console.',
            $response->status() === 401 => 'the X login has expired. Use "Connect X" to sign in again.',
            $response->status() === 429 => 'X rate limit reached; it will work again later.',
            default => $detail ?? "HTTP {$response->status()}",
        };
    }
}
