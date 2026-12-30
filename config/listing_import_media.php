<?php

return [
    // Deliberately off until a privacy-approved media provider is installed
    // and wired into the import queue.
    'enabled' => (bool) env('IMPORT_MEDIA_ANALYSIS_ENABLED', false),
    'images_enabled' => (bool) env('IMPORT_IMAGE_ANALYSIS_ENABLED', true),
    'videos_enabled' => (bool) env('IMPORT_VIDEO_ANALYSIS_ENABLED', true),
    'provider' => env('IMPORT_ANALYSIS_PROVIDER', 'none'),
    'tesseract_binary' => env('IMPORT_TESSERACT_BINARY'),
    'ffmpeg_binary' => env('IMPORT_MEDIA_FFMPEG_BINARY'),
    'ffprobe_binary' => env('IMPORT_MEDIA_FFPROBE_BINARY'),
    'image_max_bytes' => (int) env('IMPORT_IMAGE_ANALYSIS_MAX_BYTES', 12000000),
    'video_max_bytes' => (int) env('IMPORT_VIDEO_ANALYSIS_MAX_BYTES', 30000000),
    'video_max_duration_seconds' => (int) env('IMPORT_VIDEO_ANALYSIS_MAX_DURATION', 90),
    'video_max_frames' => (int) env('IMPORT_VIDEO_ANALYSIS_MAX_FRAMES', 8),
    'video_sample_interval_seconds' => (int) env('IMPORT_VIDEO_ANALYSIS_SAMPLE_INTERVAL', 5),
    'frame_max_dimension' => (int) env('IMPORT_VIDEO_ANALYSIS_FRAME_MAX_DIMENSION', 1280),
    'timeout_seconds' => (int) env('IMPORT_MEDIA_ANALYSIS_TIMEOUT', 45),
    'max_concurrent_jobs' => (int) env('IMPORT_MEDIA_ANALYSIS_MAX_CONCURRENT', 1),
];
