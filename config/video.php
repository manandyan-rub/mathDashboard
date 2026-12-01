<?php

return [
    /* Paths to the tools; empty = find them on the PATH. */
    'yt_dlp' => env('YT_DLP_PATH') ?: 'yt-dlp',
    'ffmpeg' => env('FFMPEG_PATH') ?: 'ffmpeg',
    'ffprobe' => env('FFPROBE_PATH') ?: 'ffprobe',
];
