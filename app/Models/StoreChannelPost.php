<?php

namespace App\Models;

use App\Services\ImageService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StoreChannelPost extends Model
{
    protected $fillable = ['store_channel_id', 'author_id', 'type', 'body', 'image_path', 'is_pinned', 'published_at'];

    protected function casts(): array
    {
        return ['is_pinned' => 'boolean', 'published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleting(function (StoreChannelPost $post): void {
            if ($post->image_path) {
                app(ImageService::class)->delete($post->image_path);
            }
        });
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(StoreChannel::class, 'store_channel_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(StoreChannelPostListing::class);
    }
}
