<?php

namespace App\Services\Social;

use App\Models\InstagramAccount;
use App\Models\Post;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Facebook Pages API: photos (one, or several in one post), and videos.
 * `ig_user_id` holds the Page ID and `access_token` a Page access token
 * with pages_manage_posts (and publish_video for videos).
 */
class FacebookPublisher extends BasePublisher
{
    private string $api;

    public function __construct()
    {
        $this->api = rtrim(config('instagram.graph_url'), '/');
    }

    public function verify(InstagramAccount $account): array
    {
        $response = Http::get("{$this->api}/{$account->ig_user_id}", [
            'fields' => 'name,username,link',
            'access_token' => $account->access_token,
        ]);
        $this->check($response, 'Facebook rejected the Page ID or token', $this->message($response));

        return ['username' => $response->json('username'), 'name' => $response->json('name')];
    }

    public function publish(InstagramAccount $account, Post $post): array
    {
        $page = $account->ig_user_id;
        $token = $account->access_token;
        $caption = (string) $post->caption;

        if ($post->isVideo()) {
            $id = $this->id(Http::asForm()->timeout(300)->post("{$this->api}/{$page}/videos", [
                'file_url' => $post->publicVideoUrl(),
                'description' => $caption,
                'access_token' => $token,
            ]), 'Facebook did not accept the video');

            return ['id' => $id, 'permalink' => $this->permalink($id, $token)];
        }

        $urls = $post->publicImageUrls();
        if (! $urls) {
            throw new RuntimeException('The post has no image.');
        }

        if (count($urls) === 1) {
            $response = Http::asForm()->post("{$this->api}/{$page}/photos", [
                'url' => $urls[0],
                'message' => $caption,
                'published' => 'true',
                'access_token' => $token,
            ]);
            $id = $response->json('post_id') ?: $this->id($response, 'Facebook did not publish the photo');

            return ['id' => (string) $id, 'permalink' => $this->permalink((string) $id, $token)];
        }

        // Several photos in one post: upload each unpublished, then attach them.
        $attached = [];
        foreach ($urls as $i => $url) {
            $photoId = $this->id(Http::asForm()->post("{$this->api}/{$page}/photos", [
                'url' => $url,
                'published' => 'false',
                'access_token' => $token,
            ]), 'Facebook did not accept photo '.($i + 1));
            $attached["attached_media[{$i}]"] = json_encode(['media_fbid' => $photoId]);
        }

        $id = $this->id(Http::asForm()->post("{$this->api}/{$page}/feed", [
            'message' => $caption,
            ...$attached,
            'access_token' => $token,
        ]), 'Facebook did not publish the post');

        return ['id' => $id, 'permalink' => $this->permalink($id, $token)];
    }

    public function delete(InstagramAccount $account, Post $post): void
    {
        $response = Http::delete("{$this->api}/{$post->ig_media_id}?".http_build_query(['access_token' => $account->access_token]));
        if ($response->failed() || $response->json('success') === false) {
            throw new RuntimeException('Facebook did not delete the post: '.$this->message($response));
        }
    }

    private function permalink(string $id, string $token): ?string
    {
        $url = Http::get("{$this->api}/{$id}", ['fields' => 'permalink_url', 'access_token' => $token])->json('permalink_url');

        return $url ? (str_starts_with($url, 'http') ? $url : 'https://www.facebook.com'.$url) : "https://www.facebook.com/{$id}";
    }

    private function id(Response $response, string $context): string
    {
        $id = $response->json('id');
        if ($response->failed() || ! $id) {
            throw new RuntimeException("{$context}: ".$this->message($response));
        }

        return (string) $id;
    }

    private function message(Response $response): string
    {
        return $response->json('error.error_user_msg') ?? $response->json('error.message') ?? "HTTP {$response->status()}";
    }
}
