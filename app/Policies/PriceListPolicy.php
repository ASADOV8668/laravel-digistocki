<?php

namespace App\Policies;

use App\Models\PriceList;
use App\Models\User;

class PriceListPolicy
{
    public function viewAny(?User $user): bool
    {
        return (bool) config('price_lists.enabled', true);
    }

    public function create(User $user): bool
    {
        $store = $user->storefront;

        return (bool) config('price_lists.enabled', true)
            && $user->hasSellerListingAccess()
            && $store?->isPubliclyEnabled() === true
            && $store->listingImportParser?->is_active === true;
    }

    public function update(User $user, PriceList $priceList): bool
    {
        return $priceList->seller_id === $user->id && $priceList->status === 'published';
    }

    public function hide(User $user, PriceList $priceList): bool
    {
        return $priceList->seller_id === $user->id && $priceList->status === 'published';
    }

    public function report(User $user, PriceList $priceList): bool
    {
        return $priceList->status === 'published' && $priceList->seller_id !== $user->id;
    }
}
