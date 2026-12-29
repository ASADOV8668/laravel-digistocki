<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreChannelMembership extends Model
{
    protected $fillable = ['store_channel_id', 'user_id', 'notifications_muted', 'last_read_at'];

    protected function casts(): array
    {
        return ['notifications_muted' => 'boolean', 'last_read_at' => 'datetime'];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(StoreChannel::class, 'store_channel_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
