<?php

namespace App\Models;

use App\Services\ImageService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StoreChannelGroup extends Model
{
    protected $fillable = ['store_channel_id', 'name', 'description', 'rules', 'image_path', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::deleting(function (StoreChannelGroup $group): void {
            if ($group->image_path) {
                app(ImageService::class)->delete($group->image_path);
            }
            $group->messages()->get()->each->delete();
        });
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(StoreChannel::class, 'store_channel_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(StoreChannelGroupMembership::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'store_channel_group_memberships')
            ->withPivot(['notifications_muted', 'is_restricted', 'is_banned', 'last_read_at'])
            ->withTimestamps();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(StoreChannelGroupMessage::class);
    }
}
