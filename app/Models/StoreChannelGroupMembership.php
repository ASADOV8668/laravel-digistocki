<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreChannelGroupMembership extends Model
{
    protected $fillable = [
        'store_channel_group_id', 'user_id', 'notifications_muted', 'is_restricted', 'is_banned', 'last_read_at',
    ];

    protected function casts(): array
    {
        return [
            'notifications_muted' => 'boolean',
            'is_restricted' => 'boolean',
            'is_banned' => 'boolean',
            'last_read_at' => 'datetime',
        ];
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
