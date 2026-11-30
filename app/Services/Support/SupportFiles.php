<?php

namespace App\Services\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class SupportFiles
{
    public const IMAGE = 'nullable|image|mimes:jpg,jpeg,png,webp,gif|extensions:jpg,jpeg,png,webp,gif|max:5120';

    public const ATTACHMENT = 'nullable|file|mimes:jpg,jpeg,png,webp,gif,pdf,txt|extensions:jpg,jpeg,png,webp,gif,pdf,txt|max:10240';

    public function save(array $data, array $fields, callable $persist): mixed
    {
        $stored = [];
        try {
            foreach ($fields as $field) {
                $file = $data[$field] ?? null;
                unset($data[$field]);
                if ($file instanceof UploadedFile) {
                    $path = $file->store('private/support', 'local');
                    if (! $path) {
                        throw new RuntimeException('Could not store support file.');
                    }
                    $stored[$field] = $data[$field] = $path;
                }
            }
            $result = $persist($data);
        } catch (Throwable $exception) {
            $this->delete($stored);
            throw $exception;
        }

        return $result;
    }

    public function delete(array $paths): void
    {
        Storage::disk('local')->delete(array_filter($paths));
    }

    public function response(?string $path, bool $download = true)
    {
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        $headers = ['Cache-Control' => 'private, no-store'];

        return $download
            ? Storage::disk('local')->download($path, null, $headers)
            : Storage::disk('local')->response($path, null, $headers);
    }
}
