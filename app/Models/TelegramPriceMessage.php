<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramPriceMessage extends Model
{
    protected $fillable = [
        'channel_id', 'channel_username', 'message_id', 'message_date', 'text', 'status',
        'reviewed_by', 'reviewed_at', 'listing_ids', 'video_path', 'video_original_name',
        'video_mime_type', 'video_size_bytes',
    ];

    protected function casts(): array
    {
        return ['message_date' => 'immutable_datetime', 'reviewed_at' => 'immutable_datetime', 'listing_ids' => 'array'];
    }
}
