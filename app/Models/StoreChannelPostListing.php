<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreChannelPostListing extends Model
{
    protected $fillable = [
        'store_channel_post_id', 'listing_id', 'listing_title', 'price_at_publish',
        'price_on_request_at_publish', 'availability_at_publish',
    ];

    protected function casts(): array
    {
        return ['price_at_publish' => 'integer', 'price_on_request_at_publish' => 'boolean'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(StoreChannelPost::class, 'store_channel_post_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
