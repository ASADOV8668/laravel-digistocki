<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

class TelegramMediaOptimizer
{
    /** @return array{path:string,name:string,mime_type:string,size_bytes:int,original_size_bytes:int,compression_status:string} */
    public function storeForReview(UploadedFile $file): array
    {
        $mime = (string) $file->getMimeType();
        $originalName = basename($file->getClientOriginalName());
        $originalSize = (int) $file->getSize();

        if (str_starts_with($mime, 'image/') && $mime !== 'image/gif') {
            $manager = $this->imageManager();
            if ($manager === null) {
                return $this->storeOriginal($file, $originalName, $mime, $originalSize, 'unsupported');
            }

            try {
                $encoded = (string) $manager
                    ->read($file->getRealPath())
                    ->scaleDown(width: 1600, height: 1600)
                    ->toWebp(quality: 80, strip: true);

                if ($encoded !== '' && strlen($encoded) < $originalSize) {
                    $path = 'telegram-price-media/'.Str::uuid().'.webp';
                    if (! Storage::disk('local')->put($path, $encoded)) {
                        throw new \RuntimeException('Could not store optimized Telegram image.');
                    }

                    return [
                        'path' => $path,
                        'name' => pathinfo($originalName, PATHINFO_FILENAME).'.webp',
                        'source_name' => $originalName,
                        'mime_type' => 'image/webp',
                        'size_bytes' => strlen($encoded),
                        'original_size_bytes' => $originalSize,
                        'compression_status' => 'compressed',
                    ];
                }

                return $this->storeOriginal($file, $originalName, $mime, $originalSize, 'unchanged');
            } catch (Throwable $exception) {
                Log::warning('Telegram review image optimization failed; original will be retained.', [
                    'mime_type' => $mime,
                    'error' => $exception->getMessage(),
                ]);

                return $this->storeOriginal($file, $originalName, $mime, $originalSize, 'failed');
            }
        }

        if (str_starts_with($mime, 'video/')) {
            $binary = $this->ffmpegBinary();
            if ($binary === null) {
                return $this->storeOriginal($file, $originalName, $mime, $originalSize, 'unsupported');
            }

            $optimized = $this->encodeVideo($file, $binary);
            if ($optimized === null) {
                return $this->storeOriginal($file, $originalName, $mime, $originalSize, 'failed');
            }
            if ($optimized !== null && filesize($optimized) < $originalSize) {
                try {
                    $path = 'telegram-price-media/'.Str::uuid().'.mp4';
                    $stream = fopen($optimized, 'rb');
                    if ($stream === false) {
                        throw new \RuntimeException('Could not read optimized Telegram video.');
                    }
                    try {
                        if (! Storage::disk('local')->put($path, $stream)) {
                            throw new \RuntimeException('Could not store optimized Telegram video.');
                        }
                    } finally {
                        fclose($stream);
                    }

                    return [
                        'path' => $path,
                        'name' => pathinfo($originalName, PATHINFO_FILENAME).'.mp4',
                        'source_name' => $originalName,
                        'mime_type' => 'video/mp4',
                        'size_bytes' => (int) filesize($optimized),
                        'original_size_bytes' => $originalSize,
                        'compression_status' => 'compressed',
                    ];
                } finally {
                    @unlink($optimized);
                }
            }

            if ($optimized !== null) {
                @unlink($optimized);
            }

            return $this->storeOriginal($file, $originalName, $mime, $originalSize, 'unchanged');
        }

        return $this->storeOriginal($file, $originalName, $mime, $originalSize, 'unsupported');
    }

    private function ffmpegBinary(): ?string
    {
        $configuredBinary = trim((string) config('telegram_media_optimizer.ffmpeg_binary', ''));
        $binary = $configuredBinary !== '' ? $configuredBinary : (new ExecutableFinder)->find('ffmpeg');

        return $binary && function_exists('proc_open') ? $binary : null;
    }

    private function imageManager(): ?ImageManager
    {
        if (extension_loaded('imagick') && class_exists(\Imagick::class)) {
            return new ImageManager(new ImagickDriver, autoOrientation: true, decodeAnimation: false);
        }

        if (function_exists('imagecreatefromstring') && function_exists('imagewebp')) {
            return new ImageManager(new GdDriver, autoOrientation: true, decodeAnimation: false);
        }

        return null;
    }

    private function encodeVideo(UploadedFile $file, string $binary): ?string
    {

        $output = tempnam(sys_get_temp_dir(), 'digistock-video-');
        if ($output === false) {
            return null;
        }
        @unlink($output);
        $output .= '.mp4';

        try {
            $process = new Process([
                $binary, '-nostdin', '-y', '-i', $file->getRealPath(),
                '-map_metadata', '-1', '-vf', 'scale=min(1280\,iw):-2',
                '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '28',
                '-c:a', 'aac', '-b:a', '96k', '-movflags', '+faststart',
                '-f', 'mp4', $output,
            ]);
            $process->setTimeout((float) config('telegram_media_optimizer.video_timeout_seconds', 120));
            $process->run();

            return $process->isSuccessful() && is_file($output) ? $output : null;
        } catch (Throwable $exception) {
            Log::notice('Telegram review video was retained without re-encoding.', [
                'error' => $exception->getMessage(),
            ]);

            return null;
        } finally {
            if (is_file($output) && (! isset($process) || ! $process->isSuccessful())) {
                @unlink($output);
            }
        }
    }

    /** @return array{path:string,name:string,source_name:string,mime_type:string,size_bytes:int,original_size_bytes:int,compression_status:string} */
    private function storeOriginal(UploadedFile $file, string $name, string $mime, int $originalSize, string $status): array
    {
        $extension = strtolower((string) $file->extension()) ?: 'bin';
        $safeName = pathinfo($name, PATHINFO_FILENAME).'.'.$extension;
        $path = $file->storeAs('telegram-price-media', Str::uuid().'.'.$extension, 'local');
        if (! is_string($path) || $path === '') {
            throw new \RuntimeException('Could not store Telegram review media.');
        }

        return [
            'path' => $path,
            'name' => $safeName,
            'source_name' => $name,
            'mime_type' => $mime,
            'size_bytes' => (int) Storage::disk('local')->size($path),
            'original_size_bytes' => $originalSize,
            'compression_status' => $status,
        ];
    }
}
