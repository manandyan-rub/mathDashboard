<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * OpenAI text embeddings. Vectors come back at unit length, so the cosine
 * similarity of two vectors is their dot product.
 */
class Embeddings
{
    /** Characters sent per text: the title and the start of the article are enough to tell stories apart. */
    public const MAX_CHARS = 2000;

    public function available(): bool
    {
        return filled(config('services.openai.key'));
    }

    /**
     * @param  list<string>  $texts
     * @return list<list<float>> one vector per text, in the same order
     */
    public function embed(array $texts): array
    {
        if ($texts === []) {
            return [];
        }

        if (! $this->available()) {
            throw new RuntimeException('Set OPENAI_API_KEY in .env to group stories.');
        }

        $response = Http::withToken(config('services.openai.key'))
            ->baseUrl(rtrim(config('services.openai.base_url'), '/'))
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout(60)
            ->retry(2, 2000, fn ($e) => $e instanceof ConnectionException, throw: false)
            ->post('/embeddings', [
                'model' => config('services.openai.embedding_model'),
                'input' => array_map(fn (string $t) => mb_substr($t, 0, self::MAX_CHARS) ?: ' ', array_values($texts)),
            ]);

        if ($response->failed()) {
            throw new RuntimeException('OpenAI embeddings: '.($response->json('error.message') ?? 'HTTP '.$response->status()));
        }

        $data = collect($response->json('data', []))->sortBy('index')->pluck('embedding')->values()->all();
        if (count($data) !== count($texts)) {
            throw new RuntimeException('OpenAI embeddings: expected '.count($texts).' vectors, got '.count($data).'.');
        }

        return array_map(fn (array $v) => self::normalize($v), $data);
    }

    /** @param  list<float>  $v */
    public static function normalize(array $v): array
    {
        $norm = sqrt(array_sum(array_map(fn ($x) => $x * $x, $v))) ?: 1.0;

        return array_map(fn ($x) => round($x / $norm, 6), $v);
    }

    /** Cosine similarity of two unit vectors. */
    public static function similarity(array $a, array $b): float
    {
        $sum = 0.0;
        $n = min(count($a), count($b));
        for ($i = 0; $i < $n; $i++) {
            $sum += $a[$i] * $b[$i];
        }

        return $sum;
    }
}
