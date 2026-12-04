<?php

namespace App\Services\Social;

/**
 * Shortens a caption for networks with small text limits (X, Bluesky,
 * Threads, Telegram photo captions): keeps whole words, ends with "…",
 * keeps as many hashtags as fit (and as the network allows), and can drop
 * links. Counts the way each network counts.
 */
class CaptionFitter
{
    public const ELLIPSIS = '…';

    /**
     * @param  'chars'|'graphemes'|'utf16'|'x'  $counter
     * @return array{text: string, changed: bool}
     */
    public static function fit(string $caption, int $limit, string $counter = 'chars', ?int $maxHashtags = null, bool $stripLinks = false): array
    {
        $original = trim($caption);
        $text = $original;

        // Leave captions that already fit exactly as they are.
        $tagCount = preg_match_all('/(?<![\p{L}\p{N}_])#[\p{L}\p{N}_]+/u', $original);
        $hasLinks = (bool) preg_match('~https?://\S+~u', $original);
        if (self::length($original, $counter) <= $limit && ($maxHashtags === null || $tagCount <= $maxHashtags) && ! ($stripLinks && $hasLinks)) {
            return ['text' => $original, 'changed' => false];
        }

        if ($stripLinks) {
            $text = preg_replace('~https?://\S+~u', '', $text);
            // Lines that only introduced the link ("Read more:") go too.
            $text = preg_replace('~^[^\n#]{0,30}:\s*$~mu', '', $text);
        }

        // Hashtags: keep the first ones the network allows, take them off the text.
        preg_match_all('/(?<![\p{L}\p{N}_])#[\p{L}\p{N}_]+/u', $text, $m);
        $tags = array_values(array_unique($m[0]));
        $text = preg_replace('/(?<![\p{L}\p{N}_])#[\p{L}\p{N}_]+/u', '', $text);
        if ($maxHashtags !== null) {
            $tags = array_slice($tags, 0, max(0, $maxHashtags));
        }
        $text = self::tidy($text);

        $count = fn (string $s) => self::length($s, $counter);
        $join = fn (string $body, array $tags) => trim($body.($tags ? "\n\n".implode(' ', $tags) : ''));

        // Drop hashtags from the end until the text fits with them…
        $result = $join($text, $tags);
        while ($tags && $count($result) > $limit) {
            array_pop($tags);
            $result = $join($text, $tags);
        }

        // …then shorten the text itself, at a word boundary.
        if ($count($result) > $limit) {
            $result = self::cut($text, $limit, $count);
        }

        return ['text' => $result, 'changed' => $result !== $original];
    }

    /** Text length as the network counts it. */
    public static function length(string $text, string $counter = 'chars'): int
    {
        return match ($counter) {
            'graphemes' => function_exists('grapheme_strlen') ? (int) grapheme_strlen($text) : mb_strlen($text),
            'x' => self::xLength($text),
            // Telegram counts UTF-16 code units (an emoji is 2).
            'utf16' => intdiv(strlen((string) mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2),
            default => mb_strlen($text),
        };
    }

    /**
     * X's weighted length: most Latin, Cyrillic and Armenian characters count
     * 1, others (CJK, emoji) 2, and every link counts 23.
     */
    public static function xLength(string $text): int
    {
        $text = preg_replace('~https?://\S+~u', str_repeat('x', 23), $text);
        $length = 0;
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $char) {
            $cp = mb_ord($char);
            $light = $cp <= 0x10FF || ($cp >= 0x2000 && $cp <= 0x200D) || ($cp >= 0x2010 && $cp <= 0x201F) || ($cp >= 0x2032 && $cp <= 0x2037);
            $length += $light ? 1 : 2;
        }

        return $length;
    }

    private static function cut(string $text, int $limit, callable $count): string
    {
        $budget = $limit - 1; // room for "…"
        $words = preg_split('/(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = '';
        foreach ($words as $part) {
            if ($count($out.$part) > $budget) {
                break;
            }
            $out .= $part;
        }

        // A single very long word: cut inside it.
        if (trim($out) === '') {
            $out = '';
            foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $char) {
                if ($count($out.$char) > $budget) {
                    break;
                }
                $out .= $char;
            }
        }

        return rtrim($out, " \t\n,;:—-").self::ELLIPSIS;
    }

    private static function tidy(string $text): string
    {
        $text = preg_replace('/[ \t]+/u', ' ', $text);
        $text = preg_replace('/ *\n */u', "\n", $text);

        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }
}
