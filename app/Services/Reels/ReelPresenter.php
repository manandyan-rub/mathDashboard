<?php

namespace App\Services\Reels;

use App\Services\Gemini;
use GdImage;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * The talking presenter: Gemini draws a character with the mouth closed,
 * then edits that same image to open the mouth. Only the mouth area of the
 * open version is blended in, so the face stays identical and the mouth
 * can flap in sync with the voice. Both frames become round badges.
 * Ported from cmsfly-postable's ReelAvatarService.
 */
class ReelPresenter
{
    private const SIZE = 600;

    private const BORDER = 14;

    private const GRID = 60;

    public function __construct(private Gemini $gemini) {}

    /**
     * @return array{closed: string, open: string} PNG paths
     */
    /** Why the built-in presenter was used instead of Gemini's, if it was. */
    public ?string $note = null;

    public function frames(?string $character, string $voice, string $script, string $workDir): array
    {
        $this->note = null;

        try {
            return $this->fromGemini($character, $voice, $script, $workDir);
        } catch (\Throwable $e) {
            // No Gemini images (e.g. the free plan has none): use the built-in presenter.
            $this->note = 'Used the built-in presenter: '.$e->getMessage();

            return $this->builtin(in_array($voice, Gemini::FEMALE_VOICES, true), $voice.'|'.$character, $workDir.'/presenter');
        }
    }

    /**
     * A built-in illustrated presenter (no AI needed): head and shoulders
     * with a headset microphone, mouth closed and open.
     *
     * @return array{closed: string, open: string}
     */
    public function builtin(bool $female, string $seed, string $directory): array
    {
        File::ensureDirectoryExists($directory);
        $hash = hexdec(substr(md5($seed), 0, 8));
        $pick = fn (array $list, int $shift) => $list[($hash >> $shift) % count($list)];

        $look = [
            'bg' => $pick([['#1d4ed8', '#60a5fa'], ['#7c3aed', '#c4b5fd'], ['#0f766e', '#5eead4'], ['#b45309', '#fcd34d'], ['#be123c', '#fda4af'], ['#1f2937', '#9ca3af']], 0),
            'skin' => $pick(['#f6d2b8', '#e9b894', '#c98b62', '#9a6142', '#6e4530'], 3),
            'hair' => $pick(['#1f1a17', '#4a2f1f', '#7a4a24', '#b9772e', '#d9b36c', '#2b2b2b'], 6),
            'outfit' => $pick(['#111827', '#1e3a8a', '#7f1d1d', '#065f46', '#4c1d95', '#334155'], 9),
        ];

        $frames = [];
        foreach (['closed' => false, 'open' => true] as $name => $open) {
            file_put_contents($svg = "{$directory}/{$name}.svg", $this->svg($female, $open, $look));
            $png = "{$directory}/{$name}-raw.png";
            \Illuminate\Support\Facades\Process::run(['magick', '-background', 'none', '-density', '192', $svg, '-resize', '600x600', $png]);
            if (! is_file($png)) {
                \Illuminate\Support\Facades\Process::run(['convert', '-background', 'none', '-density', '192', $svg, '-resize', '600x600', $png]);
            }
            if (! is_file($png)) {
                throw new RuntimeException('Could not draw the built-in presenter (ImageMagick is needed).');
            }
            $frames[$name] = $this->load((string) file_get_contents($png));
        }

        return $this->save($frames['closed'], $frames['open'], $directory);
    }

    private function svg(bool $female, bool $open, array $c): string
    {
        $hairBack = $female
            ? "<path d='M160 260 C130 40 470 40 440 260 L462 470 L138 470 Z' fill='{$c['hair']}'/>"
            : '';
        $hairFront = $female
            ? "<path d='M176 245 C150 20 450 20 424 245 C400 160 330 150 300 135 C260 165 200 175 176 245 Z' fill='{$c['hair']}'/>"
            : "<path d='M174 238 C150 30 450 30 426 238 C410 175 370 150 300 150 C230 150 190 175 174 238 Z' fill='{$c['hair']}'/>";
        $mouth = $open
            ? "<ellipse cx='300' cy='338' rx='34' ry='26' fill='#5b1220'/><rect x='274' y='314' width='52' height='9' rx='3' fill='#fff'/><ellipse cx='300' cy='352' rx='20' ry='9' fill='#e5677a'/>"
            : "<path d='M266 334 Q300 356 334 334' stroke='#7a2433' stroke-width='9' fill='none' stroke-linecap='round'/>";
        $lashes = $female ? "<path d='M228 247 l-10 -8 M372 247 l10 -8' stroke='#1f1a17' stroke-width='5' stroke-linecap='round'/>" : '';

        return <<<SVG
<svg xmlns='http://www.w3.org/2000/svg' width='600' height='600' viewBox='0 0 600 600'>
  <defs><radialGradient id='bg' cx='50%' cy='35%' r='75%'><stop offset='0' stop-color='{$c['bg'][1]}'/><stop offset='1' stop-color='{$c['bg'][0]}'/></radialGradient></defs>
  <rect width='600' height='600' fill='url(#bg)'/>
  {$hairBack}
  <path d='M95 600 C110 470 200 430 300 430 C400 430 490 470 505 600 Z' fill='{$c['outfit']}'/>
  <path d='M255 430 L300 500 L345 430 Z' fill='#f8fafc'/>
  <rect x='262' y='360' width='76' height='85' rx='30' fill='{$c['skin']}'/>
  <ellipse cx='185' cy='265' rx='22' ry='32' fill='{$c['skin']}'/>
  <ellipse cx='415' cy='265' rx='22' ry='32' fill='{$c['skin']}'/>
  <ellipse cx='300' cy='255' rx='120' ry='142' fill='{$c['skin']}'/>
  {$hairFront}
  <path d='M232 218 q22 -14 44 0 M324 218 q22 -14 44 0' stroke='{$c['hair']}' stroke-width='9' fill='none' stroke-linecap='round'/>
  <ellipse cx='254' cy='255' rx='20' ry='16' fill='#fff'/><ellipse cx='346' cy='255' rx='20' ry='16' fill='#fff'/>
  <circle cx='256' cy='256' r='10' fill='#2b1d16'/><circle cx='348' cy='256' r='10' fill='#2b1d16'/>
  <circle cx='260' cy='252' r='3.5' fill='#fff'/><circle cx='352' cy='252' r='3.5' fill='#fff'/>
  {$lashes}
  <path d='M300 268 q-12 30 -2 40 q8 4 16 -2' stroke='#00000033' stroke-width='6' fill='none' stroke-linecap='round'/>
  <ellipse cx='228' cy='305' rx='20' ry='12' fill='#f87171' opacity='.25'/><ellipse cx='372' cy='305' rx='20' ry='12' fill='#f87171' opacity='.25'/>
  {$mouth}
  <path d='M176 250 C176 110 424 110 424 250' stroke='#111827' stroke-width='10' fill='none'/>
  <rect x='160' y='238' width='34' height='58' rx='14' fill='#111827'/>
  <path d='M182 292 C200 345 230 352 258 350' stroke='#111827' stroke-width='7' fill='none' stroke-linecap='round'/>
  <rect x='250' y='340' width='24' height='18' rx='9' fill='#111827'/>
</svg>
SVG;
    }

    /** @return array{closed: string, open: string} */
    private function fromGemini(?string $character, string $voice, string $script, string $workDir): array
    {
        $character = trim((string) $character);

        if ($character === '') {
            // A fresh presenter that suits this reel.
            return $this->create(sprintf(
                'Invent an original, memorable presenter character who narrates this short social media video: "%s". The presenter is %s. Choose the look, age, style and art direction so it suits the topic.',
                mb_strimwidth(trim($script), 0, 400, '…'),
                in_array($voice, Gemini::FEMALE_VOICES, true) ? 'a woman' : 'a man',
            ), $workDir);
        }

        // A described character is drawn once and reused on every reel.
        $cache = storage_path('app/private/reel-presenters/'.md5(mb_strtolower($character)));
        if (is_file("{$cache}/closed.png") && is_file("{$cache}/open.png")) {
            return ['closed' => "{$cache}/closed.png", 'open' => "{$cache}/open.png"];
        }

        return $this->create("Draw this character: {$character}.", $cache);
    }

    /** @return array{closed: string, open: string} */
    private function create(string $character, string $directory): array
    {
        $closed = $this->gemini->image("{$character} Head-and-shoulders portrait, the character faces the camera, the face is centered and fills most of the frame, friendly expression, mouth fully closed, plain solid background, no text, no watermark.");
        $open = $this->gemini->image(
            "Edit this image: open the character's mouth as if speaking mid-word, showing a little of the teeth and tongue. Change only the mouth. Keep the face, head position, hair, clothes, lighting, framing and background exactly the same.",
            $closed,
        );

        return $this->save($this->load($closed), $this->load($open), $directory);
    }

    /**
     * Turns two square portraits (mouth closed / open) into round badges.
     *
     * @return array{closed: string, open: string}
     */
    public function save(GdImage $closed, GdImage $open, string $directory): array
    {
        File::ensureDirectoryExists($directory);
        file_put_contents("{$directory}/closed.png", $this->badge($closed));
        file_put_contents("{$directory}/open.png", $this->badge($this->mergeMouth($closed, $open)));

        return ['closed' => "{$directory}/closed.png", 'open' => "{$directory}/open.png"];
    }

    public function load(string $content): GdImage
    {
        $source = @imagecreatefromstring($content);
        if (! $source) {
            throw new RuntimeException('Could not read the presenter image.');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $image = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagecopyresampled($image, $source, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), self::SIZE, self::SIZE, $side, $side);

        return $image;
    }

    /** Keeps the closed face and blends in only the part that changed (the mouth). */
    private function mergeMouth(GdImage $closed, GdImage $open): GdImage
    {
        $closedGrid = imagescale($closed, self::GRID, self::GRID);
        $openGrid = imagescale($open, self::GRID, self::GRID);
        $cells = [];

        for ($y = 0; $y < self::GRID; $y++) {
            for ($x = 0; $x < self::GRID; $x++) {
                $a = imagecolorat($closedGrid, $x, $y);
                $b = imagecolorat($openGrid, $x, $y);
                $difference = abs(($a >> 16 & 255) - ($b >> 16 & 255)) + abs(($a >> 8 & 255) - ($b >> 8 & 255)) + abs(($a & 255) - ($b & 255));
                if ($difference > 90) {
                    $cells[] = [$x, $y];
                }
            }
        }

        $total = count($cells);
        if ($total === 0 || $total > self::GRID * self::GRID * 0.12) {
            return $open;
        }

        $xs = array_column($cells, 0);
        $ys = array_column($cells, 1);
        sort($xs);
        sort($ys);
        $trim = intdiv($total, 10);
        $cell = self::SIZE / self::GRID;
        $left = ($xs[$trim] - 3) * $cell;
        $right = ($xs[$total - 1 - $trim] + 4) * $cell;
        $top = ($ys[$trim] - 3) * $cell;
        $bottom = ($ys[$total - 1 - $trim] + 4) * $cell;
        $cx = ($left + $right) / 2;
        $cy = ($top + $bottom) / 2;
        $rx = max($cell, ($right - $left) / 2);
        $ry = max($cell, ($bottom - $top) / 2);

        $merged = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagecopy($merged, $closed, 0, 0, 0, 0, self::SIZE, self::SIZE);

        for ($y = max(0, (int) $top); $y < min(self::SIZE, (int) ceil($bottom)); $y++) {
            for ($x = max(0, (int) $left); $x < min(self::SIZE, (int) ceil($right)); $x++) {
                $distance = sqrt((($x - $cx) / $rx) ** 2 + (($y - $cy) / $ry) ** 2);
                $weight = $distance <= 0.75 ? 1 : max(0, (1 - $distance) / 0.25);
                if ($weight <= 0) {
                    continue;
                }
                $a = imagecolorat($closed, $x, $y);
                $b = imagecolorat($open, $x, $y);
                imagesetpixel($merged, $x, $y, imagecolorallocate(
                    $merged,
                    (int) round(($a >> 16 & 255) * (1 - $weight) + ($b >> 16 & 255) * $weight),
                    (int) round(($a >> 8 & 255) * (1 - $weight) + ($b >> 8 & 255) * $weight),
                    (int) round(($a & 255) * (1 - $weight) + ($b & 255) * $weight),
                ));
            }
        }

        return $merged;
    }

    /** Round badge with a white ring and a transparent outside. */
    private function badge(GdImage $image): string
    {
        $badge = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagealphablending($badge, false);
        imagesavealpha($badge, true);
        imagefill($badge, 0, 0, imagecolorallocatealpha($badge, 0, 0, 0, 127));

        $radius = self::SIZE / 2;
        $white = imagecolorallocatealpha($badge, 255, 255, 255, 0);

        for ($y = 0; $y < self::SIZE; $y++) {
            for ($x = 0; $x < self::SIZE; $x++) {
                $distance = hypot($x + 0.5 - $radius, $y + 0.5 - $radius);
                if ($distance > $radius - 1) {
                    continue;
                }
                imagesetpixel($badge, $x, $y, $distance > $radius - self::BORDER ? $white : imagecolorat($image, $x, $y));
            }
        }

        ob_start();
        imagepng($badge);

        return (string) ob_get_clean();
    }
}
