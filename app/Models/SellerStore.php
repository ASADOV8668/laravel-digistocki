<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;
use Sadegh19b\LaravelIranCities\Models\City;
use Sadegh19b\LaravelIranCities\Models\Province;

class SellerStore extends Model
{
    use HasFactory;

    public const LISTING_APPROVAL_MANUAL = 'manual';

    public const LISTING_APPROVAL_FREE = 'free';

    public function resolveRouteBinding($value, $field = null)
    {
        $store = parent::resolveRouteBinding($value, $field);
        if ($store === null && $field === 'slug' && is_string($value) && str_contains($value, '-')) {
            return $this->newQuery()->where('legacy_slug', $value)->first();
        }

        return $store;
    }

    protected $fillable = [
        'user_id',
        'slug',
        'requested_slug',
        'name',
        'first_name',
        'last_name',
        'national_id',
        'is_enabled',
        'is_admin_disabled',
        'approval_status',
        'listing_approval_mode',
        'can_post_listings',
        'price_list_publishing_enabled',
        'listing_import_parser_id',
        'listing_import_price_unit',
        'province_id',
        'city_id',
        'logo_path',
        'exterior_image_path',
        'address',
        'latitude',
        'longitude',
        'contact_phone',
        'business_license_number',
        'business_license_expires_at',
        'business_license_path',
        'instagram_url',
        'telegram_url',
        'telegram_channel',
        'telegram_bot_authorized',
        'whatsapp_url',
        'bale_url',
        'rubika_url',
        'website_url',
        'sort_order',
        'application_submitted_at',
        'approved_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'can_post_listings' => 'boolean',
            'price_list_publishing_enabled' => 'boolean',
            'is_admin_disabled' => 'boolean',
            'telegram_bot_authorized' => 'boolean',
            'business_license_expires_at' => 'date',
            'application_submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'sort_order' => 'integer',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (SellerStore $store): void {
            Storage::disk('public')->delete(array_values(array_filter([
                $store->logo_path,
                $store->exterior_image_path,
                $store->business_license_path,
            ])));
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function listingImportParser(): BelongsTo
    {
        return $this->belongsTo(ListingImportParser::class);
    }

    public function channel(): HasOne
    {
        return $this->hasOne(StoreChannel::class, 'seller_store_id');
    }

    public function priceLists(): HasMany
    {
        return $this->hasMany(PriceList::class, 'store_id');
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function isPubliclyEnabled(): bool
    {
        return $this->isApproved() && $this->is_enabled && ! $this->is_admin_disabled;
    }

    public function isPending(): bool
    {
        return $this->approval_status === 'pending';
    }

    public function isApproved(): bool
    {
        return $this->approval_status === 'approved';
    }

    public function isRejected(): bool
    {
        return $this->approval_status === 'rejected';
    }

    public function allowsFreeListing(): bool
    {
        return $this->listing_approval_mode === self::LISTING_APPROVAL_FREE;
    }
}
