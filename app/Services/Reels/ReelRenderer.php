<?php

namespace App\Services\Reels;

use App\Services\Gemini;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Voiceover reel (1080×1920 MP4) made from a post's layout slides:
 *  - Gemini reads the script aloud (text-to-speech),
 *  - the slides play one after another with a short crossfade, each over a
 *    blurred copy of itself,
 *  - an optional talking presenter badge whose mouth opens and closes with
 *    the loudness of the voice,
 *  - word-by-word subtitles with the spoken word highlighted.
 * Based on cmsfly-postable's VoiceoverReelService.
 */
class ReelRenderer
{
    public const MAX_SECONDS = 90;

    private const MIN_SECONDS = 3;

    private const FADE = 0.4;

    private const WORDS_PER_LINE = 4;

    private const MOUTH_FRAME = 1 / 15;

    private const PRESENTER_SIZE = 270;

    public function __construct(private Gemini $gemini, private ReelPresenter $presenter) {}

    /**
     * @param  list<string>  $slides  local paths of the rendered 1080×1350 slides
     */
    public function render(array $slides, string $script, string $voice, bool $presenter, ?string $character, string $workDir): string
    {
        $audio = $this->gemini->speech($script, $voice, "{$workDir}/speech.wav");
        $frames = $presenter ? $this->presenter->frames($character, $voice, $script, $workDir) : null;

        return $this->compose($slides, $script, $audio, $frames, $workDir);
    }

    /**
     * Puts the reel together from an existing voice track (and presenter frames).
     *
     * @param  list<string>  $slides
     * @param  array{closed: string, open: string}|null  $frames
     */
    public function compose(array $slides, string $script, string $audio, ?array $frames, string $workDir): string
    {
        if (! $slides) {
            throw new RuntimeException('The post has no slides to put in the reel.');
        }

        $duration = $this->duration($audio);
        if ($duration > self::MAX_SECONDS) {
            throw new RuntimeException('The voiceover is '.round($duration).' seconds; reels can be at most '.self::MAX_SECONDS.'. Shorten the script.');
        }

        $length = max(self::MIN_SECONDS, round($duration + 0.6, 2));
        $count = count($slides);
        $fade = $count > 1 ? self::FADE : 0;
        // Each scene is a little longer than its share, because crossfades overlap.
        $scene = round(($length + $fade * ($count - 1)) / $count, 3);

        $withPresenter = $frames !== null;
        $slideY = $withPresenter ? 36 : 285;
        file_put_contents($subtitles = "{$workDir}/captions.ass", $this->subtitles($script, $duration, $withPresenter ? 335 : 110));

        // Each scene (slide over a blurred copy of itself) is drawn ONCE as a
        // still 1080×1920 image; blurring it again on every frame was the slow part.
        $inputs = [];
        $filters = [];
        foreach (array_values($slides) as $i => $path) {
            $still = $this->sceneStill($path, $slideY, "{$workDir}/scene{$i}.png");
            array_push($inputs, '-loop', '1', '-framerate', '30', '-t', (string) $scene, '-i', $still);
            $filters[] = "[{$i}:v]format=yuv420p,trim=duration={$scene},setpts=PTS-STARTPTS,settb=AVTB,fps=30[s{$i}]";
        }

        // Crossfade the scenes into one stream.
        $last = 's0';
        for ($i = 1; $i < $count; $i++) {
            $offset = round($i * ($scene - $fade), 3);
            $filters[] = "[{$last}][s{$i}]xfade=transition=fade:duration={$fade}:offset={$offset}[x{$i}]";
            $last = "x{$i}";
        }

        $audioIndex = $count;
        array_push($inputs, '-i', $audio);

        if ($withPresenter) {
            $mouthIndex = $count + 1;
            array_push($inputs, '-f', 'concat', '-safe', '0', '-i', $this->mouthTimeline($audio, $length, $frames, $workDir));
            $size = self::PRESENTER_SIZE;
            $filters[] = "[{$mouthIndex}:v]fps=30,scale={$size}:-1,format=rgba[p]";
            $filters[] = "[{$last}][p]overlay=(W-w)/2:H-h-36:eof_action=repeat[withp]";
            $last = 'withp';
        }

        $fonts = resource_path('fonts');
        $filters[] = "[{$last}]ass=filename='{$subtitles}':fontsdir='{$fonts}',format=yuv420p[v]";

        $output = "{$workDir}/reel.mp4";
        $result = Process::timeout(900)->run([
            config('video.ffmpeg'), '-y', '-v', 'error',
            ...$inputs,
            '-filter_complex', implode(';', $filters),
            '-map', '[v]', '-map', "{$audioIndex}:a",
            '-t', (string) $length,
            '-r', '30',
            ...$this->encoder(),
            '-c:a', 'aac', '-b:a', '160k', '-ar', '44100',
            '-movflags', '+faststart',
            $output,
        ]);

        if ($result->failed() || ! is_file($output)) {
            throw new RuntimeException('Could not put the reel together: '.Str::limit(trim($result->errorOutput()), 400));
        }

        return $output;
    }

    /** One 1080×1920 frame: the slide over a blurred, darkened copy of itself. */
    private function sceneStill(string $slide, int $slideY, string $output): string
    {
        $result = Process::timeout(120)->run([
            config('video.ffmpeg'), '-y', '-v', 'error', '-i', $slide,
            '-filter_complex', "[0:v]split=2[bg][fg];[bg]scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920,boxblur=24:6,eq=brightness=-0.08,setsar=1[b];[fg]scale=1080:-2,setsar=1[f];[b][f]overlay=0:{$slideY}",
            '-frames:v', '1', $output,
        ]);

        if ($result->failed() || ! is_file($output)) {
            throw new RuntimeException('Could not prepare a reel scene: '.Str::limit(trim($result->errorOutput()), 300));
        }

        return $output;
    }

    public function duration(string $path): float
    {
        $duration = (float) trim(Process::run([
            config('video.ffprobe'), '-v', 'error', '-show_entries', 'format=duration', '-of', 'default=nw=1:nk=1', $path,
        ])->output());

        if ($duration <= 0) {
            throw new RuntimeException('Could not read the voice audio.');
        }

        return $duration;
    }

    /** ffconcat list that switches between the closed and open mouth with the voice's loudness. */
    private function mouthTimeline(string $audio, float $length, array $frames, string $workDir): string
    {
        ['closed' => $closed, 'open' => $open] = $frames;
        $levels = $this->loudness($audio);
        $threshold = max(500, max($levels ?: [0]) * 0.2);
        $segments = [];
        $openRun = 0;

        foreach ($levels as $level) {
            $openRun = $level > $threshold ? $openRun + 1 : 0;
            // While talking, close briefly every 4th frame so it reads as speech.
            $frame = $openRun > 0 && $openRun % 4 !== 0 ? $open : $closed;
            if ($segments && end($segments)[0] === $frame) {
                $segments[array_key_last($segments)][1]++;
            } else {
                $segments[] = [$frame, 1];
            }
        }

        $segments[] = [$closed, max(1, (int) ceil(($length - count($levels) * self::MOUTH_FRAME) / self::MOUTH_FRAME) + 15)];

        $lines = ['ffconcat version 1.0'];
        foreach ($segments as [$frame, $count]) {
            $lines[] = "file '{$frame}'";
            $lines[] = 'duration '.round($count * self::MOUTH_FRAME, 4);
        }
        $lines[] = "file '{$closed}'";

        file_put_contents($path = "{$workDir}/mouth.txt", implode("\n", $lines)."\n");

        return $path;
    }

    /** RMS loudness of a 16-bit WAV, one value per mouth frame. */
    private function loudness(string $path): array
    {
        $wav = (string) file_get_contents($path);
        $fmt = strpos($wav, 'fmt ');
        $data = strpos($wav, 'data');
        if ($fmt === false || $data === false) {
            return [];
        }

        $format = unpack('vchannels/VsampleRate/x6/vbits', substr($wav, $fmt + 10, 16));
        if (($format['bits'] ?? 0) !== 16) {
            return [];
        }

        $window = 2 * max(1, (int) round($format['sampleRate'] * $format['channels'] * self::MOUTH_FRAME));
        $levels = [];
        for ($offset = $data + 8; $offset < strlen($wav); $offset += $window) {
            $samples = unpack('s*', substr($wav, $offset, $window));
            if (! $samples) {
                break;
            }
            $levels[] = sqrt(array_sum(array_map(fn (int $s) => $s * $s, $samples)) / count($samples));
        }

        return $levels;
    }

    /** Word-by-word subtitles: short lines, the spoken word highlighted in gold. */
    private function subtitles(string $text, float $duration, int $marginBottom): string
    {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        $weights = array_map(fn (string $w) => mb_strlen($w) + 1 + ($this->endsPhrase($w) ? 4 : 0), $words);
        $start = 0.15;
        $perWeight = max(0.1, $duration - $start - 0.3) / max(1, array_sum($weights));

        $events = [];
        $line = [];
        $time = $start;

        foreach ($words as $index => $word) {
            $line[] = ['word' => $word, 'start' => $time, 'end' => $time += $weights[$index] * $perWeight];

            if (count($line) === self::WORDS_PER_LINE || $this->endsPhrase($word) || $index === array_key_last($words)) {
                foreach ($line as $current => $item) {
                    $events[] = sprintf(
                        'Dialogue: 0,%s,%s,Caption,,0,0,0,,%s',
                        $this->timestamp($item['start']),
                        $this->timestamp($line[$current + 1]['start'] ?? $item['end']),
                        implode(' ', array_map(
                            fn (array $other, int $position) => $position === $current
                                ? '{\c&H00D7FF&}'.$this->escape($other['word']).'{\c&HFFFFFF&}'
                                : $this->escape($other['word']),
                            $line,
                            array_keys($line),
                        )),
                    );
                }
                $line = [];
            }
        }

        return implode("\n", [
            '[Script Info]',
            'ScriptType: v4.00+',
            'PlayResX: 1080',
            'PlayResY: 1920',
            'WrapStyle: 0',
            '',
            '[V4+ Styles]',
            'Format: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding',
            "Style: Caption,Noto Sans,68,&H00FFFFFF,&H00FFFFFF,&H00000000,&H80000000,1,0,0,0,100,100,0,0,1,5,2,2,70,70,{$marginBottom},1",
            '',
            '[Events]',
            'Format: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text',
            ...$events,
        ])."\n";
    }

    private function endsPhrase(string $word): bool
    {
        return (bool) preg_match('/[.,!?;:։՝…]$/u', $word);
    }

    private function escape(string $text): string
    {
        return str_replace(['\\', '{', '}'], ['\\\\', '(', ')'], $text);
    }

    private function timestamp(float $seconds): string
    {
        $cs = (int) round($seconds * 100);

        return sprintf('%d:%02d:%02d.%02d', intdiv($cs, 360000), intdiv($cs, 6000) % 60, intdiv($cs, 100) % 60, $cs % 100);
    }

    private function encoder(): array
    {
        return str_contains(Process::run([config('video.ffmpeg'), '-hide_banner', '-encoders'])->output(), 'libx264')
            ? ['-c:v', 'libx264', '-preset', 'veryfast', '-tune', 'stillimage', '-profile:v', 'high', '-crf', '21']
            : ['-c:v', 'libopenh264', '-b:v', '6M'];
    }
}
