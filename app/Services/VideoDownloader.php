<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Downloads a video from a page link with yt-dlp and converts it with ffmpeg
 * to a vertical 1080×1920 MP4 (H.264/AAC) that Instagram Reels and TikTok
 * accept: the video fitted in the middle over a blurred copy of itself.
 * Ported from cmsfly-postable.
 */
class VideoDownloader
{
    /** Instagram Reels allow up to 15 minutes through the API. */
    public const MAX_SECONDS = 900;

    public const MIN_SECONDS = 3;

    public function download(string $url, string $directory): string
    {
        $result = Process::timeout(900)->run([
            config('video.yt_dlp'), '--no-playlist', '--no-progress', '--no-warnings', '--max-filesize', '500M',
            '-f', 'bv*+ba/b', '-S', 'vcodec:h264,res:1920,acodec:m4a',
            '--merge-output-format', 'mp4',
            '-o', $directory.'/source.%(ext)s',
            // TikTok embed links are not downloadable; the video page is.
            preg_replace('#tiktok\.com/embed/v\d/(\d+)#', 'tiktok.com/@/video/$1', $url),
        ]);

        $source = collect(glob($directory.'/source.*'))->reject(fn ($f) => str_ends_with($f, '.part'))->first();

        if ($result->failed() || ! $source) {
            $error = trim($result->errorOutput() ?: $result->output());
            throw new RuntimeException('Could not download the video: '.Str::limit(preg_replace('/^ERROR:\s*/m', '', $error) ?: 'yt-dlp gave no reason.', 300));
        }

        return $source;
    }

    /** @return array{duration: float, width: int, height: int} */
    public function probe(string $file): array
    {
        $out = Process::run([
            config('video.ffprobe'), '-v', 'error', '-select_streams', 'v:0',
            '-show_entries', 'stream=width,height:format=duration', '-of', 'json', $file,
        ])->output();
        $info = json_decode($out, true) ?: [];

        return [
            'duration' => (float) ($info['format']['duration'] ?? 0),
            'width' => (int) ($info['streams'][0]['width'] ?? 0),
            'height' => (int) ($info['streams'][0]['height'] ?? 0),
        ];
    }

    /** Converts to 1080×1920 vertical with a blurred background. */
    public function toVertical(string $source, string $target): void
    {
        $info = $this->probe($source);

        if ($info['duration'] <= 0) {
            throw new RuntimeException('Could not read the downloaded video.');
        }
        if ($info['duration'] < self::MIN_SECONDS) {
            throw new RuntimeException('The video is shorter than '.self::MIN_SECONDS.' seconds.');
        }
        if ($info['duration'] > self::MAX_SECONDS) {
            throw new RuntimeException('The video is too long: at most '.(self::MAX_SECONDS / 60).' minutes.');
        }

        $result = Process::timeout(1800)->run([
            config('video.ffmpeg'), '-y', '-v', 'error', '-i', $source,
            '-filter_complex', '[0:v]split=2[bg][fg];[bg]scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920,boxblur=20:5[b];[fg]scale=1080:1920:force_original_aspect_ratio=decrease[f];[b][f]overlay=(W-w)/2:(H-h)/2,fps=30,format=yuv420p[v]',
            '-map', '[v]', '-map', '0:a?',
            ...$this->videoEncoder(),
            '-c:a', 'aac', '-b:a', '128k', '-ar', '44100',
            '-movflags', '+faststart',
            $target,
        ]);

        if ($result->failed() || ! is_file($target)) {
            throw new RuntimeException('Could not convert the video: '.Str::limit(trim($result->errorOutput()), 300));
        }
    }

    /** A JPEG frame for previews (1 second in, or the first frame). */
    public function thumbnail(string $video, string $target): void
    {
        Process::timeout(60)->run([config('video.ffmpeg'), '-y', '-v', 'error', '-ss', '1', '-i', $video, '-frames:v', '1', '-q:v', '3', $target]);

        if (! is_file($target)) {
            Process::timeout(60)->run([config('video.ffmpeg'), '-y', '-v', 'error', '-i', $video, '-frames:v', '1', '-q:v', '3', $target]);
        }
    }

    private function videoEncoder(): array
    {
        return str_contains(Process::run([config('video.ffmpeg'), '-hide_banner', '-encoders'])->output(), 'libx264')
            ? ['-c:v', 'libx264', '-preset', 'veryfast', '-profile:v', 'high', '-crf', '23', '-maxrate', '8M', '-bufsize', '16M']
            : ['-c:v', 'libopenh264', '-b:v', '6M'];
    }
}
