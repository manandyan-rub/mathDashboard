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

    private const TEMPLATE = '<div style="text-transform:uppercase">'
        .'{{no-image}}<i>none</i>{{/no-image}}'
        .'{{image}}{{overlay}}<img src=":image" class="bw">{{/overlay}}{{no-overlay}}<img src=":image" class="color">{{/no-overlay}}{{/image}}'
        .'<span>:brand</span><h2 contenteditable="true">:title</h2>{{body}}<p>:body</p>{{/body}}</div>';

    public function test_fill_toggles_blocks_and_escapes_text(): void
    {
        $html = (new SlideRenderer)->fill(self::TEMPLATE, 'Ա<b>և</b>', null, 'data:image/png;base64,AA', 'Brand & Co', true);

        $this->assertStringContainsString('<img src="data:image/png;base64,AA" class="bw">', $html);
        $this->assertStringNotContainsString('class="color"', $html);
        $this->assertStringNotContainsString('none', $html);
        $this->assertStringNotContainsString('<p>', $html, 'body block removed when there is no body');
        $this->assertStringContainsString('<h2>Ա&lt;b&gt;եվ&lt;/b&gt;</h2>', $html, 'escaped, և spelled եվ, contenteditable dropped');
        $this->assertStringContainsString('Brand &amp; Co', $html);
        $this->assertStringNotContainsString('{{', $html);
    }

    public function test_fill_without_image_uses_the_placeholder_block(): void
    {
        $html = (new SlideRenderer)->fill(self::TEMPLATE, 'T', 'Body', null, '', false);

        $this->assertStringContainsString('<i>none</i>', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('<p>Body</p>', $html);
    }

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
