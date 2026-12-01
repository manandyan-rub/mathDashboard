<?php

namespace App\Jobs;

use App\Models\Layout;
use App\Services\LayoutThumbnails;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Draws a layout's gallery thumbnail ahead of time, so the gallery opens fast. */
class WarmLayoutThumbnail implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public Layout $layout) {}

    public function handle(LayoutThumbnails $thumbnails): void
    {
        $thumbnails->get($this->layout);
    }
}
