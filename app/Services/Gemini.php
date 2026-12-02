<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Minimal Google Gemini client for reels: text (narration scripts), speech
 * (text-to-speech voices) and images (the talking presenter). Uses the
 * same "interactions" API requests as the laravel/ai package cmsfly uses.
 */
class Gemini
{
    /** Prebuilt Gemini voices (as in cmsfly), with how they sound. */
    public const VOICES = [
        'Kore' => 'Firm · female',
        'Puck' => 'Upbeat · male',
        'Zephyr' => 'Bright · female',
        'Charon' => 'Informative · male',
        'Fenrir' => 'Excitable · male',
        'Aoede' => 'Breezy · female',
        'Orus' => 'Firm · male',
        'Leda' => 'Youthful · female',
        'Iapetus' => 'Clear · male',
        'Callirrhoe' => 'Easy-going · female',
        'Enceladus' => 'Breathy · male',
        'Autonoe' => 'Bright · female',
        'Umbriel' => 'Easy-going · male',
    ];

    public const FEMALE_VOICES = ['Kore', 'Zephyr', 'Aoede', 'Leda', 'Callirrhoe', 'Autonoe'];

    public function available(): bool
    {
        return filled(config('services.gemini.key'));
    }

    /**
     * Short text (reel scripts). Busy models are common, so each model gets
     * one quick try and then the next one is used.
     */
    public function text(string $prompt): string
    {
        $models = array_values(array_unique(array_filter([
            config('services.gemini.text_model'),
            config('services.gemini.fallback_model'),
            'gemini-2.5-flash',
        ])));
        $errors = [];

        foreach ($models as $model) {
            try {
                $data = $this->interact(['model' => $model, 'input' => $prompt], 'Gemini could not write the text', 30, attempts: 1);
                $text = trim(implode('', array_map(fn (array $b) => (string) ($b['text'] ?? ''), $this->blocks($data, 'text'))));
                if ($text !== '') {
                    return $text;
                }
                $errors[] = "{$model}: no text";
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }

        throw new RuntimeException('Gemini is busy or unavailable right now; try again in a minute. ('.implode(' | ', array_slice($errors, -2)).')');
    }

    /** Text to speech; writes a 16-bit PCM WAV file and returns its path. */
    public function speech(string $text, string $voice, string $path): string
    {
        $data = $this->interact([
            'model' => config('services.gemini.tts_model'),
            'input' => $text,
            'response_format' => ['type' => 'audio'],
            'generation_config' => ['speech_config' => [['voice' => array_key_exists($voice, self::VOICES) ? $voice : 'Kore']]],
        ], 'Gemini could not create the voice', 120, attempts: 3);

        $block = $this->blocks($data, 'audio')[0] ?? null;
        $pcm = $block ? base64_decode((string) ($block['data'] ?? ''), true) : false;

        if (! $pcm) {
            throw new RuntimeException('Gemini returned no audio.');
        }

        file_put_contents($path, $this->wav($pcm, (int) ($block['sample_rate'] ?? 24000), (int) ($block['channels'] ?? 1)));

        return $path;
    }

    /** Generates (or, with a reference image, edits) a square image; returns the image bytes. */
    public function image(string $prompt, ?string $reference = null): string
    {
        $input = [['type' => 'text', 'text' => $prompt]];
        if ($reference !== null) {
            $input[] = ['type' => 'image', 'mime_type' => (new \finfo(FILEINFO_MIME_TYPE))->buffer($reference) ?: 'image/png', 'data' => base64_encode($reference)];
        }

        $data = $this->interact([
            'model' => config('services.gemini.image_model'),
            'input' => $input,
            'response_format' => ['type' => 'image', 'image_size' => '1K', 'aspect_ratio' => '1:1'],
        ], 'Gemini could not draw the presenter', 120, attempts: 2);

        $block = $this->blocks($data, 'image')[0] ?? null;
        $bytes = $block ? base64_decode((string) ($block['data'] ?? ''), true) : false;

        if (! $bytes) {
            throw new RuntimeException('Gemini returned no image.');
        }

        return $bytes;
    }

    private function interact(array $body, string $context, int $timeout, int $attempts = 3): array
    {
        if (! $this->available()) {
            throw new RuntimeException('Add GEMINI_API_KEY to .env to make reels.');
        }

        // Busy, rate-limited or not answering: wait a little and try again.
        for ($attempt = 1; ; $attempt++) {
            try {
                $response = $this->client($timeout)->post('interactions', ['store' => false, ...$body]);
            } catch (ConnectionException) {
                if ($attempt >= $attempts) {
                    throw new RuntimeException("{$context}: Gemini did not answer within {$timeout} seconds.");
                }
                Sleep::for($attempt * 3)->seconds();

                continue;
            }

            if ($response->successful()) {
                return (array) $response->json();
            }

            // "limit: 0 … Free Tier" never succeeds on retry.
            $hopeless = $response->status() === 429 && str_contains((string) $response->body(), 'limit: 0');
            if ($hopeless || $attempt >= $attempts || ! in_array($response->status(), [429, 500, 502, 503, 504], true)) {
                throw new RuntimeException($this->error($response, $context));
            }

            Sleep::for($attempt * 5)->seconds();
        }
    }

    private function client(int $timeout): PendingRequest
    {
        return Http::baseUrl(rtrim(config('services.gemini.url'), '/').'/')
            ->withHeaders(['x-goog-api-key' => (string) config('services.gemini.key')])
            ->acceptJson()
            ->connectTimeout(15)
            ->timeout($timeout);
    }

    /** @return list<array<string, mixed>> content blocks of one type from all steps */
    private function blocks(array $data, string $type): array
    {
        $blocks = [];
        foreach ($data['steps'] ?? [] as $step) {
            foreach ($step['content'] ?? [] as $block) {
                if (is_array($block) && ($block['type'] ?? '') === $type) {
                    $blocks[] = $block;
                }
            }
        }

        return $blocks;
    }

    private function wav(string $pcm, int $rate, int $channels): string
    {
        return 'RIFF'.pack('V', 36 + strlen($pcm)).'WAVE'
            .'fmt '.pack('VvvVVvv', 16, 1, $channels, $rate, $rate * $channels * 2, $channels * 2, 16)
            .'data'.pack('V', strlen($pcm)).$pcm;
    }

    private function error(Response $response, string $context): string
    {
        $message = $response->json('error.message') ?? $response->json('0.error.message') ?? 'HTTP '.$response->status();

        if ($response->status() === 403) {
            $message .= ' Check that GEMINI_API_KEY is right and the Gemini API is enabled for it.';
        }
        if ($response->status() === 429 && str_contains((string) $response->body(), 'limit: 0')) {
            $message = 'this model is not included in the free Gemini plan. Enable billing for the key in Google AI Studio to use it.';
        }

        return "{$context}: {$message}";
    }
}
