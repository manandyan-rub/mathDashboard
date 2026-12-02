<?php

namespace Tests\Feature\RssToInstagram;

use App\Services\SlideRenderer;
use Database\Seeders\SportLayoutSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SlideRendererTest extends TestCase
{
    use RefreshDatabase;




    public function test_every_sport_layout_renders_with_chrome(): void
    {
        $chrome = trim((string) shell_exec('command -v google-chrome || command -v chromium || command -v chromium-browser'));
        if ($chrome === '' && ! config('instagram.chrome_path')) {
            $this->markTestSkipped('Chrome/Chromium is not installed.');
        }

        $photo = imagecreatetruecolor(1200, 800);
        imagefill($photo, 0, 0, imagecolorallocate($photo, 30, 120, 60));
        ob_start();
        imagejpeg($photo);
        Http::fake(['*' => Http::response(ob_get_clean(), 200, ['Content-Type' => 'image/jpeg'])]);

        (new SportLayoutSeeder)->run();

        foreach (\App\Models\Layout::all() as $layout) {
            $jpeg = app(SlideRenderer::class)->render($layout->template, 'Արարատ 2-1 Pyunik', 'Late winner in Yerevan.', 'https://example.com/p.jpg', 'Sport.am', $layout->grayscale);

            $info = getimagesizefromstring($jpeg);
            $this->assertSame([1080, 1350, 'image/jpeg'], [$info[0], $info[1], $info['mime']], $layout->slug);
        }
    }
}
