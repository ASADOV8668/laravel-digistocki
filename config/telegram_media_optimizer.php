<?php

return [
    'ffmpeg_binary' => env('TELEGRAM_MEDIA_FFMPEG_BINARY'),
    'video_timeout_seconds' => (int) env('TELEGRAM_MEDIA_VIDEO_TIMEOUT', 30),
];
