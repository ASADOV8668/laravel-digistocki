<?php

namespace App\Policies;

use App\Models\StoreChannel;
use App\Models\User;

class StoreChannelPolicy
{
    public function view(?User $user, StoreChannel $channel): bool
    {
        if (! $channel->is_active || ! $channel->storefront?->isPubliclyEnabled()) {
            return false;
        }

        return $channel->is_public
            || ($user !== null && ($channel->isManagedBy($user)
                || $channel->memberships()->where('user_id', $user->id)->exists()));
    }

    public function manage(User $user, StoreChannel $channel): bool
    {
        return $channel->storefront?->isApproved() === true
            && $channel->storefront->isPubliclyEnabled()
            && $channel->isManagedBy($user);
    }
}
