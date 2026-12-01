<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Renders a cmsfly-postable HTML layout to a 1080×1350 JPEG with headless
 * Chrome, so posts can be drawn on the server without anyone's browser open.
 *
 * Template syntax (same as cmsfly-postable's renderTemplate):
 *  - :title, :body, :brand  text placeholders
 *  - src=":image"           the article photo
 *  - {{image}}…{{/image}}, {{no-image}}…{{/no-image}}, {{body}}…{{/body}},
 *    {{overlay}}…{{/overlay}}, {{no-overlay}}…{{/no-overlay}}  conditional blocks
 */
class SlideRenderer
{
    /** The size cmsfly layouts are designed at. */
    public const SLIDE_WIDTH = 468;

    public const SLIDE_HEIGHT = 585;

    public const WIDTH = 1080;

    public const HEIGHT = 1350;

    private const MAX_IMAGE_BYTES = 15 * 1024 * 1024;

    /**
     * @return string JPEG bytes
     */
    public function render(
        string $template,
        string $title,
        ?string $body = null,
        ?string $imageUrl = null,
        string $brand = '',
        bool $grayscale = true,
    ): string {
        $image = $imageUrl ? $this->imageDataUri($imageUrl) : null;
        $html = $this->document($this->fill($template, $title, $body, $image, $brand, $grayscale));

        return $this->screenshot($html);
    }

    /** Applies the placeholders and conditional blocks. */
    public function fill(string $template, string $title, ?string $body, ?string $image, string $brand, bool $grayscale): string
    {
        $markup = $this->section($template, 'body', $body !== null && $body !== '');
        $markup = $this->section($markup, 'image', (bool) $image);
        $markup = $this->section($markup, 'no-image', ! $image);
        $markup = $this->section($markup, 'overlay', $image && $grayscale);
        $markup = $this->section($markup, 'no-overlay', $image && ! $grayscale);

        // Armenian "և" has no capital form; cmsfly spells it "եվ" in uppercase titles.
        if (str_contains($markup, 'text-transform:uppercase')) {
            $title = str_replace('և', 'եվ', $title);
        }

        $markup = preg_replace('/\scontenteditable="[^"]*"/', '', $markup);
        $markup = str_replace('src=":image"', 'src="'.e((string) $image).'"', $markup);

        return strtr($markup, [
            ':title' => e($title),
            ':body' => e((string) $body),
            ':brand' => e($brand),
        ]);
    }

    private function section(string $markup, string $name, bool $show): string
    {
        $quoted = preg_quote($name, '/');

        return preg_replace("/{{{$quoted}}}([\\s\\S]*?){{\\/{$quoted}}}/", $show ? '$1' : '', $markup);
    }

    private function document(string $slide): string
    {
        $latin = 'file://'.resource_path('fonts/NotoSans.ttf');
        $armenian = 'file://'.resource_path('fonts/NotoSansArmenian.ttf');
        $w = self::SLIDE_WIDTH;
        $h = self::SLIDE_HEIGHT;

        // Layouts ask for 'Google Sans'; map it to the bundled Noto fonts so
        // rendering is the same on every server, Armenian included.
        return <<<HTML
<!doctype html>
<html><head><meta charset="utf-8">
<style>
@font-face { font-family: 'Google Sans'; src: url('{$latin}'); font-weight: 100 900; }
@font-face { font-family: 'Google Sans'; src: url('{$armenian}'); font-weight: 100 900; unicode-range: U+0530-058F, U+FB13-FB17; }
html, body { margin: 0; padding: 0; width: {$w}px; height: {$h}px; overflow: hidden; background: #000; }
.slide { position: relative; width: {$w}px; height: {$h}px; overflow: hidden; }
</style></head>
<body><div class="slide">{$slide}</div></body></html>
HTML;
    }

    private function screenshot(string $html): string
    {
        $dir = storage_path('app/private/render/'.Str::uuid());
        File::ensureDirectoryExists($dir);

        try {
            File::put("{$dir}/slide.html", $html);

            $result = Process::timeout(60)->run([
                $this->chrome(),
                '--headless=new',
                '--disable-gpu',
                '--hide-scrollbars',
                '--mute-audio',
                '--no-first-run',
                '--no-default-browser-check',
                '--disable-extensions',
                '--allow-file-access-from-files',
                '--user-data-dir='.$dir.'/profile',
                '--force-device-scale-factor='.(self::WIDTH / self::SLIDE_WIDTH),
                '--window-size='.self::SLIDE_WIDTH.','.self::SLIDE_HEIGHT,
                '--virtual-time-budget=10000',
                '--screenshot='.$dir.'/slide.png',
                'file://'.$dir.'/slide.html',
            ]);

            if (! is_file("{$dir}/slide.png")) {
                throw new RuntimeException('Chrome did not produce an image: '.Str::limit(trim($result->errorOutput()), 300));
            }

            return $this->toJpeg((string) file_get_contents("{$dir}/slide.png"));
        } finally {
            File::deleteDirectory($dir);
        }
    }

    private function toJpeg(string $png): string
    {
        $source = imagecreatefromstring($png);
        $canvas = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, self::WIDTH, self::HEIGHT, imagesx($source), imagesy($source));

        ob_start();
        imagejpeg($canvas, null, 92);

        return (string) ob_get_clean();
    }

    /**
     * Downloads the photo here instead of letting Chrome fetch it: avoids
     * hotlink blocks, lets us check it is really an image, and keeps Chrome
     * off the network.
     */
    private function imageDataUri(string $url): ?string
    {
        try {
            $response = Http::withUserAgent(FeedReader::USER_AGENT)->timeout(20)->get($url);
            $bytes = $response->successful() ? $response->body() : '';
            if ($bytes === '' || strlen($bytes) > self::MAX_IMAGE_BYTES) {
                return null;
            }

            $info = @getimagesizefromstring($bytes);
            if (! $info || ! str_starts_with($info['mime'], 'image/')) {
                return null;
            }

            return 'data:'.$info['mime'].';base64,'.base64_encode($bytes);
        } catch (Throwable) {
            return null;
        }
    }

    private function chrome(): string
    {
        $configured = config('instagram.chrome_path');
        if ($configured) {
            return $configured;
        }

        foreach (['google-chrome', 'google-chrome-stable', 'chromium', 'chromium-browser'] as $binary) {
            $path = trim((string) shell_exec('command -v '.escapeshellarg($binary).' 2>/dev/null'));
            if ($path !== '') {
                return $path;
            }
        }

        foreach (['/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', '/Applications/Chromium.app/Contents/MacOS/Chromium'] as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        throw new RuntimeException('Google Chrome or Chromium is needed to draw post images. Install it or set CHROME_PATH in .env.');
    }
}
