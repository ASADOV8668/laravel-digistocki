<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PriceList extends Model
{
    protected $fillable = [
        'seller_id', 'store_id', 'city_id', 'title', 'original_text', 'content_hash',
        'status', 'published_at', 'edited_at',
    ];

    protected function casts(): array
    {
        return ['published_at' => 'immutable_datetime', 'edited_at' => 'immutable_datetime'];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(SellerStore::class, 'store_id');
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(\Sadegh19b\LaravelIranCities\Models\City::class, 'city_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class)->orderBy('sort_order');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(PriceListReport::class);
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        $maxAge = max(1, (int) config('price_lists.public_max_age_hours', 24));

        return $query->where('status', 'published')
            ->where('published_at', '>=', now('UTC')->subHours($maxAge))
            ->whereHas('store', fn (Builder $store) => $store->where('is_enabled', true)
                ->where('is_admin_disabled', false)->where('approval_status', 'approved'))
            ->whereHas('seller', fn (Builder $seller) => $seller->where('is_active', true));
    }
}
