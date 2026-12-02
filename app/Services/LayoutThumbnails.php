<?php

namespace App\Services;

use App\Models\Layout;
use Illuminate\Support\Facades\Storage;

/** Sample renders of layouts for the gallery, cached by template content. */
class LayoutThumbnails
{
    public const SAMPLE_TITLE = 'Ararat win the derby 2-1 in stoppage time';

    public const SAMPLE_BODY = 'A late header settled a tense match in Yerevan. The win lifts the club to second place.';

    public function __construct(private SlideRenderer $renderer) {}

    /** @return string JPEG bytes */
    public function get(Layout $layout): string
    {
        $disk = Storage::disk('local');
        $path = $this->path($layout);

        if (! $disk->exists($path)) {
            $disk->put($path, $this->renderer->render(
                $layout->template,
                self::SAMPLE_TITLE,
                $layout->usesBody() ? self::SAMPLE_BODY : null,
                null,
                \App\Models\InstagramAccount::previewBrand(),
                $layout->grayscale,
            ));
        }

        return $disk->get($path);
    }

    private function path(Layout $layout): string
    {
        return 'layout-thumbnails/'.$layout->id.'-'.md5($layout->template.(int) $layout->grayscale.\App\Models\InstagramAccount::previewBrand()).'.jpg';
    }
}
