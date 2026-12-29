<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreChannelListingAnnouncement extends Model
{
    protected $fillable = ['store_channel_id', 'listing_id', 'store_channel_post_id', 'event_type', 'dedupe_key'];

    public function channel(): BelongsTo
    {
        return $this->belongsTo(StoreChannel::class, 'store_channel_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(StoreChannelPost::class, 'store_channel_post_id');
    }
}
