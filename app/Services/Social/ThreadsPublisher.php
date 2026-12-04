<?php

namespace App\Services\Social;

use App\Models\InstagramAccount;
use App\Models\Post;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Threads API: like Instagram, a media container is made from a public
 * image or video URL, then published. Up to 20 items per carousel, text
 * up to 500 characters, one hashtag (it becomes the post's topic).
 */
class ThreadsPublisher extends BasePublisher
{
    public const API = 'https://graph.threads.net/v1.0';

    public const MAX_TEXT = 500;

    public const MAX_ITEMS = 20;

    public function verify(InstagramAccount $account): array
    {
        $response = Http::get(self::API.'/me', ['fields' => 'id,username,name', 'access_token' => $account->access_token]);
        $this->check($response, 'Threads rejected the token', $this->message($response));

        // The token decides the profile; keep its ID for publishing.
        $account->forceFill(['ig_user_id' => (string) $response->json('id')])->save();

        return ['username' => $response->json('username'), 'name' => $response->json('name')];
    }

    public function publish(InstagramAccount $account, Post $post): array
    {
        $fit = CaptionFitter::fit((string) $post->caption, self::MAX_TEXT, 'chars', 1);
        $text = $fit['text'];
        $user = $account->ig_user_id;
        $token = $account->access_token;

        if ($post->isVideo()) {
            $container = $this->container($user, $token, ['media_type' => 'VIDEO', 'video_url' => $post->publicVideoUrl(), 'text' => $text], 'Threads did not accept the video');
            $this->wait($container, $token, 600, 5);
        } else {
            $urls = array_slice($post->publicImageUrls(), 0, self::MAX_ITEMS);
            if (! $urls) {
                throw new RuntimeException('The post has no image.');
            }

            if (count($urls) === 1) {
                $container = $this->container($user, $token, ['media_type' => 'IMAGE', 'image_url' => $urls[0], 'text' => $text], 'Threads did not accept the image');
            } else {
                $children = [];
                foreach ($urls as $i => $url) {
                    $children[] = $this->container($user, $token, ['media_type' => 'IMAGE', 'image_url' => $url, 'is_carousel_item' => 'true'], 'Threads did not accept image '.($i + 1));
                }
                foreach ($children as $child) {
                    $this->wait($child, $token);
                }
                $container = $this->container($user, $token, ['media_type' => 'CAROUSEL', 'children' => implode(',', $children), 'text' => $text], 'Threads did not accept the carousel');
            }
            $this->wait($container, $token);
        }

        $response = Http::asForm()->retry(3, 3000, throw: false)->post(self::API."/{$user}/threads_publish", ['creation_id' => $container, 'access_token' => $token]);
        $id = $response->json('id');
        if ($response->failed() || ! $id) {
            throw new RuntimeException('Threads did not publish the post: '.$this->message($response));
        }

        $permalink = Http::get(self::API."/{$id}", ['fields' => 'permalink', 'access_token' => $token])->json('permalink');

        return [
            'id' => (string) $id,
            'permalink' => $permalink,
            'note' => $this->joinNotes(
                $fit['changed'] ? 'The text was shortened to fit Threads (500 characters, one hashtag).' : null,
                $post->isVideo() ? null : $this->slidesNote($post, self::MAX_ITEMS, 'Threads'),
            ),
        ];
    }

    public function delete(InstagramAccount $account, Post $post): void
    {
        $response = Http::delete(self::API."/{$post->ig_media_id}?".http_build_query(['access_token' => $account->access_token]));
        if ($response->failed() || $response->json('success') === false) {
            throw new RuntimeException('Threads did not delete the post: '.$this->message($response));
        }
    }

    /**
     * Swaps a long-lived token (60 days) for a fresh one. Needs no app secret.
     *
     * @return array{token: string, expires_in: ?int}
     */
    public function refreshToken(InstagramAccount $account): array
    {
        $response = Http::get('https://graph.threads.net/refresh_access_token', [
            'grant_type' => 'th_refresh_token',
            'access_token' => $account->access_token,
        ]);
        if ($response->failed() || ! $response->json('access_token')) {
            throw new RuntimeException('Threads did not extend the token: '.$this->message($response).' Short-lived tokens can\'t be extended this way; generate a long-lived one.');
        }

        return ['token' => $response->json('access_token'), 'expires_in' => $response->json('expires_in')];
    }

    private function container(string $user, string $token, array $params, string $context): string
    {
        $response = Http::asForm()->post(self::API."/{$user}/threads", [...$params, 'access_token' => $token]);
        $id = $response->json('id');
        if ($response->failed() || ! $id) {
            throw new RuntimeException("{$context}: ".$this->message($response));
        }

        return (string) $id;
    }

    private function wait(string $container, string $token, int $maxSeconds = 90, int $interval = 3): void
    {
        for ($i = 0; $i < intdiv($maxSeconds, $interval); $i++) {
            $status = Http::get(self::API."/{$container}", ['fields' => 'status,error_message', 'access_token' => $token])->json();
            $code = $status['status'] ?? null;

            if ($code === 'FINISHED' || $code === 'PUBLISHED' || $code === null) {
                return;
            }
            if (in_array($code, ['ERROR', 'EXPIRED'], true)) {
                throw new RuntimeException('Threads could not process the media: '.($status['error_message'] ?? $code));
            }

            Sleep::for($interval)->seconds();
        }

        throw new RuntimeException('Threads took too long to process the media.');
    }

    private function message(Response $response): string
    {
        return $response->json('error.error_user_msg') ?? $response->json('error.message') ?? "HTTP {$response->status()}";
    }
}
