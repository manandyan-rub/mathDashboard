<?php

namespace App\Services\Social;

use App\Models\InstagramAccount;
use App\Models\Post;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Telegram Bot API: posts to a channel or group the bot is an admin of.
 * `access_token` holds the bot token (from @BotFather), `ig_user_id` the
 * chat: "@channelname" or a numeric ID like -1001234567890. Files are sent
 * from the server, so the app does not need a public address for Telegram.
 */
class TelegramPublisher extends BasePublisher
{
    public const MAX_CAPTION = 1024;

    public const MAX_ITEMS = 10;

    public function verify(InstagramAccount $account): array
    {
        $bot = $this->call($account, 'getMe');
        $chat = $this->call($account, 'getChat', ['chat_id' => $account->ig_user_id]);
        $member = $this->call($account, 'getChatMember', ['chat_id' => $account->ig_user_id, 'user_id' => $bot['id']]);

        $status = $member['status'] ?? null;
        $isChannel = ($chat['type'] ?? '') === 'channel';
        // Channels only take posts from admins; groups from any member that may write.
        if ($isChannel ? ! in_array($status, ['administrator', 'creator'], true) : in_array($status, ['left', 'kicked'], true) || ($status === 'restricted' && ! ($member['can_send_messages'] ?? false))) {
            throw new RuntimeException("Make @{$bot['username']} ".($isChannel ? 'an admin' : 'a member')." of \"{$chat['title']}\" with permission to post messages.");
        }
        if ($isChannel && ($member['can_post_messages'] ?? true) === false) {
            throw new RuntimeException("@{$bot['username']} is an admin but may not post messages in \"{$chat['title']}\".");
        }

        // Keep the numeric chat ID: a channel's @name can change.
        $account->forceFill(['ig_user_id' => (string) $chat['id']])->save();

        return ['username' => $chat['username'] ?? null, 'name' => $chat['title'] ?? $chat['first_name'] ?? null];
    }

    public function publish(InstagramAccount $account, Post $post): array
    {
        $fit = CaptionFitter::fit((string) $post->caption, self::MAX_CAPTION, 'utf16');
        $common = ['chat_id' => $account->ig_user_id, 'disable_notification' => $account->setting('silent') ? 'true' : 'false'];

        if ($post->isVideo()) {
            $message = $this->call($account, 'sendVideo', [...$common, 'caption' => $fit['text'], 'supports_streaming' => 'true'], ['video' => ['video.mp4', $this->videoBytes($post)]]);
            $ids = [$message['message_id']];
        } else {
            $files = $this->imageFiles($post, self::MAX_ITEMS);
            if (! $files) {
                throw new RuntimeException('The post has no image.');
            }

            if (count($files) === 1) {
                $message = $this->call($account, 'sendPhoto', [...$common, 'caption' => $fit['text']], ['photo' => [$files[0]['name'], $files[0]['bytes']]]);
                $ids = [$message['message_id']];
            } else {
                $media = [];
                $attachments = [];
                foreach ($files as $i => $file) {
                    $media[] = ['type' => 'photo', 'media' => "attach://p{$i}", ...($i === 0 ? ['caption' => $fit['text']] : [])];
                    $attachments["p{$i}"] = [$file['name'], $file['bytes']];
                }
                $messages = $this->call($account, 'sendMediaGroup', [...$common, 'media' => json_encode($media, JSON_UNESCAPED_UNICODE)], $attachments);
                $ids = array_column($messages, 'message_id');
            }
        }

        return [
            'id' => implode(',', $ids),
            'permalink' => $this->permalink($account, $ids[0]),
            'note' => $this->joinNotes(
                $fit['changed'] ? 'The caption was shortened to fit Telegram (1024 characters under photos).' : null,
                $post->isVideo() ? null : $this->slidesNote($post, self::MAX_ITEMS, 'Telegram'),
            ),
        ];
    }

    public function delete(InstagramAccount $account, Post $post): void
    {
        $ids = array_map('intval', explode(',', (string) $post->ig_media_id));
        $this->call($account, 'deleteMessages', ['chat_id' => $account->ig_user_id, 'message_ids' => json_encode($ids)]);
    }

    private function permalink(InstagramAccount $account, int $messageId): ?string
    {
        if ($account->username) {
            return "https://t.me/{$account->username}/{$messageId}";
        }
        // Private channels and supergroups: -100<id> → t.me/c/<id>/<message>.
        if (str_starts_with($account->ig_user_id, '-100')) {
            return 'https://t.me/c/'.substr($account->ig_user_id, 4)."/{$messageId}";
        }

        return null;
    }

    /**
     * @param  array<string, array{0: string, 1: string}>  $files  field => [filename, bytes]
     */
    private function call(InstagramAccount $account, string $method, array $params = [], array $files = []): mixed
    {
        $url = 'https://api.telegram.org/bot'.$account->access_token.'/'.$method;
        $request = Http::timeout($files ? 300 : 30);

        $response = $files
            ? $this->withFiles($request, $files)->post($url, $params)
            : $request->asForm()->post($url, $params);

        if (! $response->json('ok')) {
            throw new RuntimeException('Telegram: '.$this->message($response));
        }

        return $response->json('result');
    }

    private function withFiles(PendingRequest $request, array $files): PendingRequest
    {
        foreach ($files as $field => [$name, $bytes]) {
            $request = $request->attach($field, $bytes, $name);
        }

        return $request;
    }

    private function message(Response $response): string
    {
        $text = $response->json('description') ?? "HTTP {$response->status()}";

        return match (true) {
            $response->status() === 401 => 'the bot token is wrong.',
            str_contains($text, 'chat not found') => 'the chat was not found. Use @channelname or the numeric ID, and add the bot to it.',
            default => $text,
        };
    }
}
