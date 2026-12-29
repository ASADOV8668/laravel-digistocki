<?php

namespace App\Services\PriceLists;

use App\Models\PriceListPublication;
use App\Models\User;
use Carbon\CarbonImmutable;

class PriceListQuotaService
{
    public function snapshot(User $seller): array
    {
        $limit = max(1, (int) config('price_lists.quota_limit', 3));
        $hours = max(1, (int) config('price_lists.quota_window_hours', 24));
        $since = CarbonImmutable::now('UTC')->subHours($hours);
        $events = PriceListPublication::query()->where('seller_id', $seller->id)
            ->where('published_at', '>=', $since)->orderBy('published_at')->get(['published_at']);
        $used = $events->count();

        return [
            'limit' => $limit,
            'used' => $used,
            'remaining' => max(0, $limit - $used),
            'next_release_at' => $used >= $limit ? $events->first()?->published_at?->addHours($hours) : null,
            'window_hours' => $hours,
        ];
    }
}
