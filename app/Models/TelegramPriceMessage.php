<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramPriceMessage extends Model
{
    protected $fillable = [
        'channel_id', 'channel_username', 'message_id', 'message_date', 'text', 'status',
        'reviewed_by', 'reviewed_at', 'listing_ids', 'video_path', 'video_original_name',
        'video_mime_type', 'video_size_bytes', 'media_items',
    ];

    protected function casts(): array
    {
        return [
            'message_date' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'listing_ids' => 'array',
            'media_items' => 'array',
        ];
    }

    /** @return array<int, array{index:int,path:string,name:string,source_name:string,mime_type:string,size_bytes:int,original_size_bytes:int,compression_status:string,kind:string}> */
    public function reviewMediaItems(): array
    {
        $items = $this->media_items ?? [];
        if ($items === [] && filled($this->video_path)) {
            $items = [[
                'path' => $this->video_path,
                'name' => $this->video_original_name ?: 'telegram-video',
                'mime_type' => $this->video_mime_type ?: 'video/mp4',
                'size_bytes' => (int) ($this->video_size_bytes ?? 0),
            ]];
        }

        return collect($items)->filter(fn ($item): bool => is_array($item) && filled($item['path'] ?? null))
            ->values()->map(function (array $item, int $index): array {
                $mime = (string) ($item['mime_type'] ?? 'application/octet-stream');

                return [
                    'index' => $index,
                    'path' => (string) $item['path'],
                    'name' => (string) ($item['name'] ?? 'telegram-media'),
                    'source_name' => (string) ($item['source_name'] ?? $item['name'] ?? 'telegram-media'),
                    'mime_type' => $mime,
                    'size_bytes' => (int) ($item['size_bytes'] ?? 0),
                    'original_size_bytes' => (int) ($item['original_size_bytes'] ?? $item['size_bytes'] ?? 0),
                    'compression_status' => (string) ($item['compression_status'] ?? 'unchanged'),
                    'kind' => str_starts_with($mime, 'video/') ? 'video' : 'image',
                ];
            })->all();
    }
}
