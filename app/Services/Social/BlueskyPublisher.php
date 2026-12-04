<?php

namespace App\Services\Social;

use App\Models\InstagramAccount;
use App\Models\Post;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Bluesky (AT Protocol): signs in with the handle and an app password,
 * uploads up to 4 images as blobs and writes an app.bsky.feed.post record.
 * `ig_user_id` holds the account's DID, `username` its handle,
 * `access_token` the app password and `refresh_token` the session's
 * refresh token. Images are sent from the server.
 */
class BlueskyPublisher extends BasePublisher
{
    public const MAX_TEXT = 300;

    public const MAX_IMAGES = 4;

    /** Bluesky's servers accept 2 MB; other servers may only take 1 MB. */
    public const MAX_IMAGE_BYTES = 950_000;

    public function verify(InstagramAccount $account): array
    {
        $session = $this->createSession($account);

        return ['username' => $session['handle'], 'name' => null];
    }

    public function publish(InstagramAccount $account, Post $post): array
    {
        if ($post->isVideo()) {
            throw new RuntimeException('Video posts to Bluesky are not supported yet. Post photo slides instead.');
        }

        $session = $this->session($account);
        $pds = $this->pds($account);
        $fit = CaptionFitter::fit((string) $post->caption, self::MAX_TEXT, 'graphemes');

        $images = [];
        foreach ($this->imageFiles($post, self::MAX_IMAGES) as $i => $file) {
            $bytes = self::shrink($file['bytes']);
            $size = @getimagesizefromstring($bytes) ?: [1080, 1350];
            $blob = $this->check(
                Http::withToken($session['accessJwt'])->withBody($bytes, 'image/jpeg')->timeout(120)->post("{$pds}/xrpc/com.atproto.repo.uploadBlob"),
                'Bluesky did not accept image '.($i + 1),
            )->json('blob');
            $images[] = ['image' => $blob, 'alt' => $i === 0 ? mb_substr((string) ($post->slides[0]['title'] ?? ''), 0, 1000) : '', 'aspectRatio' => ['width' => $size[0], 'height' => $size[1]]];
        }

        $record = [
            '$type' => 'app.bsky.feed.post',
            'text' => $fit['text'],
            'createdAt' => now()->utc()->format('Y-m-d\TH:i:s.v\Z'),
            ...(($facets = self::facets($fit['text'])) ? ['facets' => $facets] : []),
            ...($images ? ['embed' => ['$type' => 'app.bsky.embed.images', 'images' => $images]] : []),
            ...($account->setting('lang') ? ['langs' => [$account->setting('lang')]] : []),
        ];

        $response = Http::withToken($session['accessJwt'])->post("{$pds}/xrpc/com.atproto.repo.createRecord", [
            'repo' => $session['did'],
            'collection' => 'app.bsky.feed.post',
            'record' => $record,
        ]);
        $this->check($response, 'Bluesky did not publish the post', $this->message($response));

        $uri = (string) $response->json('uri');
        $rkey = substr($uri, strrpos($uri, '/') + 1);

        return [
            'id' => $uri,
            'permalink' => "https://bsky.app/profile/{$session['handle']}/post/{$rkey}",
            'note' => $this->joinNotes(
                $fit['changed'] ? 'The text was shortened to fit Bluesky (300 characters).' : null,
                $this->slidesNote($post, self::MAX_IMAGES, 'Bluesky'),
            ),
        ];
    }

    public function delete(InstagramAccount $account, Post $post): void
    {
        $session = $this->session($account);
        $uri = (string) $post->ig_media_id;
        $response = Http::withToken($session['accessJwt'])->post($this->pds($account).'/xrpc/com.atproto.repo.deleteRecord', [
            'repo' => $session['did'],
            'collection' => 'app.bsky.feed.post',
            'rkey' => substr($uri, strrpos($uri, '/') + 1),
        ]);
        $this->check($response, 'Bluesky did not delete the post', $this->message($response));
    }

    /**
     * Links and #hashtags as rich-text facets (byte offsets in UTF-8), so
     * they are clickable.
     */
    public static function facets(string $text): array
    {
        $facets = [];

        preg_match_all('~https?://[^\s<>"]+[^\s<>".,;:!?)\]]~u', $text, $links, PREG_OFFSET_CAPTURE);
        foreach ($links[0] as [$url, $start]) {
            $facets[] = [
                'index' => ['byteStart' => $start, 'byteEnd' => $start + strlen($url)],
                'features' => [['$type' => 'app.bsky.richtext.facet#link', 'uri' => $url]],
            ];
        }

        preg_match_all('/(?<![\p{L}\p{N}_#])#([\p{L}\p{N}_]*\p{L}[\p{L}\p{N}_]*)/u', $text, $tags, PREG_OFFSET_CAPTURE);
        foreach ($tags[0] as $i => [$tag, $start]) {
            $facets[] = [
                'index' => ['byteStart' => $start, 'byteEnd' => $start + strlen($tag)],
                'features' => [['$type' => 'app.bsky.richtext.facet#tag', 'tag' => $tags[1][$i][0]]],
            ];
        }

        return $facets;
    }

    /** Re-encodes a JPEG smaller until it fits Bluesky's size limit. */
    public static function shrink(string $bytes): string
    {
        if (strlen($bytes) <= self::MAX_IMAGE_BYTES) {
            return $bytes;
        }

        $image = imagecreatefromstring($bytes);
        foreach ([85, 78, 70, 60] as $quality) {
            ob_start();
            imagejpeg($image, null, $quality);
            $out = (string) ob_get_clean();
            if (strlen($out) <= self::MAX_IMAGE_BYTES) {
                return $out;
            }
        }

        $scaled = imagescale($image, (int) (imagesx($image) * 0.75));
        ob_start();
        imagejpeg($scaled, null, 70);

        return (string) ob_get_clean();
    }

    /** @return array{accessJwt: string, did: string, handle: string} */
    private function session(InstagramAccount $account): array
    {
        $key = "bluesky-session:{$account->id}";
        if ($cached = Cache::get($key)) {
            return $cached;
        }

        if ($account->refresh_token) {
            $response = Http::withToken($account->refresh_token)->post($this->pds($account).'/xrpc/com.atproto.server.refreshSession');
            if ($response->successful()) {
                return $this->remember($account, $response->json());
            }
        }

        return $this->createSession($account);
    }

    /** Signs in with the app password (limited by Bluesky to 30 times per 5 minutes). */
    private function createSession(InstagramAccount $account): array
    {
        $response = Http::post($this->pds($account).'/xrpc/com.atproto.server.createSession', [
            'identifier' => $account->username ?: $account->ig_user_id,
            'password' => $account->access_token,
        ]);
        $this->check($response, 'Bluesky sign-in failed', $this->message($response));

        return $this->remember($account, $response->json());
    }

    private function remember(InstagramAccount $account, array $session): array
    {
        $account->forceFill([
            'ig_user_id' => $session['did'],
            'username' => $session['handle'],
            'refresh_token' => $session['refreshJwt'] ?? $account->refresh_token,
        ])->save();

        $short = ['accessJwt' => $session['accessJwt'], 'did' => $session['did'], 'handle' => $session['handle']];
        // Access tokens last about 2 hours.
        Cache::put("bluesky-session:{$account->id}", $short, now()->addMinutes(90));

        return $short;
    }

    private function pds(InstagramAccount $account): string
    {
        return rtrim($account->setting('pds') ?: 'https://bsky.social', '/');
    }

    private function message(Response $response): string
    {
        return match ($response->json('error')) {
            'AuthenticationRequired' => 'wrong handle or app password.',
            'AuthFactorTokenRequired' => 'this account asks for an email code at sign-in. Use an app password (Settings → Privacy and security → App passwords).',
            'RateLimitExceeded' => 'too many attempts; try again in a few minutes.',
            default => $response->json('message') ?? "HTTP {$response->status()}",
        };
    }
}
