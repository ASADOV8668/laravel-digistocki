<?php

namespace App\Models;

use App\Services\ImageService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class StoreChannel extends Model
{
    protected $fillable = ['seller_store_id', 'slug', 'invite_code', 'name', 'description', 'image_path', 'is_active', 'is_public', 'auto_listing_updates'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_public' => 'boolean', 'auto_listing_updates' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::deleting(function (StoreChannel $channel): void {
            if ($channel->image_path) {
                app(ImageService::class)->delete($channel->image_path);
            }
            $channel->posts()->get()->each->delete();
            $channel->group()->get()->each->delete();
        });
    }

    public function scopeDiscoverable(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('is_public', true)
            ->whereHas('storefront', fn (Builder $store) => $store->where('approval_status', 'approved')
                ->where('is_enabled', true)->where('is_admin_disabled', false));
    }

    public function storefront(): BelongsTo
    {
        return $this->belongsTo(SellerStore::class, 'seller_store_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(StoreChannelMembership::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'store_channel_memberships')
            ->withPivot(['notifications_muted', 'last_read_at'])->withTimestamps();
    }

    public function managers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'store_channel_managers')->withTimestamps();
    }

    public function posts(): HasMany
    {
        return $this->hasMany(StoreChannelPost::class);
    }

    public function group(): HasOne
    {
        return $this->hasOne(StoreChannelGroup::class);
    }

    public function views(): HasMany
    {
        return $this->hasMany(StoreChannelView::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(StoreChannelReport::class, 'store_channel_id');
    }

    public function isManagedBy(User $user): bool
    {
        return (int) $this->storefront?->user_id === (int) $user->id
            || $this->managers()->whereKey($user->id)->exists();
    }
}
