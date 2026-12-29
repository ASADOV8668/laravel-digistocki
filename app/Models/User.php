<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\AdminPermissions;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class User extends Authenticatable implements HasMedia
{
    use HasFactory, InteractsWithMedia, Notifiable;

    protected $attributes = [
        'role' => 'user',
        'is_active' => true,
        'can_delete_attributes' => false,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'first_name',
        'last_name',
        'username',
        'mobile',
        'national_id',
        'email',
        'password',
        'password_set_at',
        'can_delete_attributes',
    ];

    public static function personalNameAttributes(?string $firstName, ?string $lastName, ?string $legacyName = null): array
    {
        $firstName = trim($firstName ?? '');
        $lastName = trim($lastName ?? '');
        if ($firstName === '' && $lastName === '') {
            $lastName = trim($legacyName ?? '');
        }

        return [
            'first_name' => $firstName !== '' ? $firstName : null,
            'last_name' => $lastName !== '' ? $lastName : null,
            'name' => trim($firstName.' '.$lastName),
        ];
    }

    public function personalNameParts(): array
    {
        if ($this->first_name === null && $this->last_name === null) {
            return ['first_name' => null, 'last_name' => $this->name];
        }

        return ['first_name' => $this->first_name, 'last_name' => $this->last_name];
    }

    public function personalDisplayName(): string
    {
        $parts = $this->personalNameParts();

        return trim(($parts['first_name'] ?? '').' '.($parts['last_name'] ?? ''));
    }

    public const ADMINISTRABLE_ROLES = [
        'user' => 'کاربر عادی',
        'admin' => 'مدیر سیستم',
        'super_admin' => 'مدیر ارشد',
        'technical' => 'مدیر فنی',
        'accounting' => 'مدیر حسابداری',
    ];

    public function administrationRole(): string
    {
        return match ($this->role ?? 'user') {
            'admin', 'super_admin' => 'admin',
            default => $this->department_role ?? 'user',
        };
    }

    public static function attributesForAdministrationRole(string $role): array
    {
        return match ($role) {
            'admin', 'super_admin' => ['role' => $role, 'department_role' => null],
            'technical', 'accounting' => ['role' => 'user', 'department_role' => $role],
            default => ['role' => 'user', 'department_role' => null],
        };
    }

    public function isAdmin(): bool
    {
        return in_array($this->role ?? 'user', ['admin', 'super_admin'], true);
    }

    public function isSuperAdmin(): bool
    {
        return in_array($this->role ?? 'user', ['admin', 'super_admin'], true);
    }

    public function isSeniorAdmin(): bool
    {
        return ($this->role ?? 'user') === 'super_admin'
            || (($this->role ?? 'user') === 'admin' && $this->is_senior_admin);
    }

    public function administrationRoleLabel(): string
    {
        return match ($this->role ?? 'user') {
            'super_admin', 'admin' => 'مدیر ارشد',
            default => self::ADMINISTRABLE_ROLES[$this->administrationRole()] ?? 'کاربر',
        };
    }

    public function isTechnicalAdmin(): bool
    {
        return $this->administrationRole() === 'technical';
    }

    public function canDeleteAttributes(): bool
    {
        return $this->isSuperAdmin() || ($this->isTechnicalAdmin() && (bool) $this->can_delete_attributes);
    }

    public function canAccessAdminArea(string $area): bool
    {
        return app(AdminPermissions::class)->allows($this, $area);
    }

    public function isUser(): bool
    {
        return ! $this->isAdmin();
    }

    public function isSeller(): bool
    {
        return $this->storefront?->isApproved() === true;
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }

    public function storefront(): HasOne
    {
        return $this->hasOne(SellerStore::class);
    }

    public function priceLists(): HasMany
    {
        return $this->hasMany(PriceList::class, 'seller_id');
    }

    public function storeChannels(): BelongsToMany
    {
        return $this->belongsToMany(StoreChannel::class, 'store_channel_memberships')
            ->withPivot(['notifications_muted', 'last_read_at'])->withTimestamps();
    }

    public function storeChannelGroups(): BelongsToMany
    {
        return $this->belongsToMany(StoreChannelGroup::class, 'store_channel_group_memberships')
            ->withPivot(['notifications_muted', 'is_restricted', 'is_banned', 'last_read_at'])
            ->withTimestamps();
    }

    public function canImportListings(): bool
    {
        $store = $this->storefront;

        return $this->is_active
            && $store?->can_post_listings
            && $store->listingImportParser?->is_active === true;
    }

    public function hasSellerListingAccess(): bool
    {
        $store = $this->storefront;

        return $this->is_active && $store?->can_post_listings
            && $store?->isApproved() && ! $store->is_admin_disabled
            && (! $store->business_license_expires_at || ! $store->business_license_expires_at->isBefore(today()));
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'mobile_verified_at' => 'datetime',
            'is_active' => 'boolean',
            'is_senior_admin' => 'boolean',
            'support_operator' => 'boolean',
            'can_delete_attributes' => 'boolean',
            'password' => 'hashed',
            'password_set_at' => 'datetime',
        ];
    }

    public function hasSetPassword(): bool
    {
        return $this->password_set_at !== null;
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('listing-images')->useDisk('public');
        $this->addMediaCollection('listing-videos')
            ->useDisk('public')
            ->acceptsMimeTypes(['video/mp4', 'video/quicktime', 'video/webm', 'video/x-m4v']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        if (! extension_loaded('imagick') && ! function_exists('imagecreatefromstring')) {
            return;
        }

        $this->addMediaConversion('thumb')
            ->fit(Fit::Crop, 400, 400)
            ->format('webp')
            ->quality(85)
            ->nonQueued();
    }
}
