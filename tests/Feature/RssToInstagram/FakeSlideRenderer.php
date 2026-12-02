<?php

namespace Tests\Feature\RssToInstagram;

use App\Services\SlideRenderer;

/** Records what would be drawn and returns a tiny JPEG, without Chrome. */
class FakeSlideRenderer extends SlideRenderer
{
    /** @var list<array<string, mixed>> */
    public array $calls = [];

    public function render(string $template, string $title, ?string $body = null, ?string $imageUrl = null, string $brand = '', bool $grayscale = true, array $options = [], int $number = 1): string
    {
        $this->calls[] = compact('template', 'title', 'body', 'imageUrl', 'brand', 'grayscale');

        $img = imagecreatetruecolor(4, 5);
        ob_start();
        imagejpeg($img);

        return ob_get_clean();
    }
}
