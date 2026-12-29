<?php

namespace App\Services\PriceLists;

use App\Models\PriceList;
use App\Models\PriceListPublication;
use App\Models\SellerStore;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PriceListPublishingService
{
    public function __construct(private readonly PriceListQuotaService $quota) {}

    /** @param array<int, array<string, mixed>> $items */
    public function publish(User $seller, SellerStore $store, string $title, string $text, array $items, string $requestKey): PriceList
    {
        return DB::transaction(function () use ($seller, $store, $title, $text, $items, $requestKey): PriceList {
            User::query()->whereKey($seller->id)->lockForUpdate()->firstOrFail();
            $existingEvent = PriceListPublication::query()->where('seller_id', $seller->id)
                ->where('request_key', $requestKey)->first();
            if ($existingEvent?->price_list_id) {
                return PriceList::query()->with('store')->findOrFail($existingEvent->price_list_id);
            }

            $snapshot = $this->quota->snapshot($seller);
            if ($snapshot['remaining'] < 1) {
                throw ValidationException::withMessages(['quota' => 'سهمیه انتشار شما تکمیل شده است. پس از آزادشدن سهمیه بعدی دوباره تلاش کنید.']);
            }
            $store = SellerStore::query()->whereKey($store->id)->lockForUpdate()->firstOrFail();
            $seller->refresh();
            if ($store->user_id !== $seller->id || ! $store->isPubliclyEnabled()
                || ! $seller->hasSellerListingAccess() || ! $store->listingImportParser?->is_active) {
                throw ValidationException::withMessages(['store_id' => 'انتشار برای این فروشگاه مجاز نیست.']);
            }
            if ($items === []) {
                throw ValidationException::withMessages(['rows' => 'حداقل یک محصول معتبر برای انتشار لازم است.']);
            }
            $hash = hash('sha256', trim($text));
            $duplicate = PriceList::query()->where('seller_id', $seller->id)->where('content_hash', $hash)
                ->where('published_at', '>=', CarbonImmutable::now('UTC')->subHours(max(1, (int) config('price_lists.quota_window_hours', 24))))
                ->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['text' => 'این متن در بازه اخیر قبلاً منتشر شده است. ابتدا محتوا را اصلاح کنید.']);
            }

            $now = CarbonImmutable::now('UTC');
            $list = PriceList::query()->create([
                'seller_id' => $seller->id,
                'store_id' => $store->id,
                'city_id' => $store->city_id,
                'title' => $title,
                'original_text' => $text,
                'content_hash' => $hash,
                'status' => 'published',
                'published_at' => $now,
            ]);
            foreach ($items as $index => $item) {
                $list->items()->create($item + ['sort_order' => $index]);
            }
            PriceListPublication::query()->create([
                'seller_id' => $seller->id,
                'price_list_id' => $list->id,
                'request_key' => $requestKey,
                'published_at' => $now,
            ]);

            return $list->load('store');
        }, attempts: 3);
    }
}
