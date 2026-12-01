<?php

namespace App\Services;

/**
 * Rewrites thumbnail URLs from well-known image servers to the large,
 * clean version of the same photo.
 */
final class ImageUrlUpgrader
{
    public static function upgrade(?string $url): ?string
    {
        if (! $url) {
            return $url;
        }

        // BBC (ichef): size and style are in the path. Thumbnails are 240 px and
        // share images are "branded_*" with the BBC logo burned in; standard/1024
        // is the same photo, large and without the logo.
        $url = preg_replace(
            '#^(https?://ichef\.bbci\.co\.uk/(?:ace|news))/(?:standard|branded_[a-z]+|live-experience/cps)/\d+/#i',
            '$1/standard/1024/',
            $url,
        );

        // WordPress: "photo-300x200.jpg" is a resized copy of "photo.jpg".
        $url = preg_replace('#-\d{2,4}x\d{2,4}(\.(?:jpe?g|png|webp))(\?.*)?$#i', '$1$2', $url);

        return $url;
    }
}
