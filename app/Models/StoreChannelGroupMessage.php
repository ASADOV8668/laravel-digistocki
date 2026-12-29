<?php

namespace App\Models;

use App\Services\ImageService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreChannelGroupMessage extends Model
{
    protected $fillable = ['store_channel_group_id', 'user_id', 'body', 'image_path', 'is_pinned'];

    protected function casts(): array
    {
        return ['is_pinned' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::deleting(function (StoreChannelGroupMessage $message): void {
            if ($message->image_path) {
                app(ImageService::class)->delete($message->image_path);
            }
        });
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(StoreChannelGroup::class, 'store_channel_group_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
