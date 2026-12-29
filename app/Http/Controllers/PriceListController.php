<?php

namespace App\Http\Controllers;

use App\Models\PriceList;
use App\Models\PriceListReport;
use App\Models\SellerStore;
use App\Support\PersianSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Sadegh19b\LaravelIranCities\Models\City;

class PriceListController extends Controller
{
    public function index(Request $request): View
    {
        $this->ensureEnabled();
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'integer', 'exists:cities,id'],
        ]);
        $queryText = trim((string) ($validated['q'] ?? ''));
        $cityId = isset($validated['city']) ? (int) $validated['city'] : null;

        $lists = PriceList::query()->publiclyVisible()
            ->with(['store.city', 'store.user', 'items.phoneModel'])
            ->when($cityId, fn ($query) => $query->where('city_id', $cityId))
            ->when($queryText !== '', function ($query) use ($queryText): void {
                $needle = '%'.addcslashes(PersianSearch::normalize($queryText), '%_\\').'%';
                $query->where(function ($search) use ($needle): void {
                    $search->where('title', 'like', $needle)
                        ->orWhereHas('store', fn ($store) => $store->where('name', 'like', $needle))
                        ->orWhereHas('city', fn ($city) => $city->where('name', 'like', $needle))
                        ->orWhereHas('items', fn ($item) => $item->where('model_name', 'like', $needle))
                        ->orWhereHas('items.phoneModel', fn ($model) => $model->where('name', 'like', $needle)
                            ->orWhere('name_fa', 'like', $needle)->orWhere('name_en', 'like', $needle));
                });
            })
            ->latest('published_at')
            ->paginate(max(1, (int) config('price_lists.page_size', 12)))
            ->withQueryString();

        $cityIds = SellerStore::query()->whereIn('id', PriceList::query()->publiclyVisible()->select('store_id'))
            ->whereNotNull('city_id')->distinct()->pluck('city_id');
        $cities = City::query()->whereIn('id', $cityIds)->orderBy('name')->get(['id', 'name']);

        return view('price-lists.index', compact('lists', 'cities', 'cityId', 'queryText'));
    }

    public function show(PriceList $priceList): View
    {
        $this->ensureEnabled();
        abort_unless(PriceList::query()->publiclyVisible()->whereKey($priceList->id)->exists(), 404);
        $priceList->load(['store.city', 'store.user', 'items.phoneModel', 'reports']);
        $relatedListings = collect();
        $modelIds = $priceList->items->pluck('phone_model_id')->filter()->unique();
        if ($modelIds->isNotEmpty()) {
            $candidates = \App\Models\Listing::query()->published()
                ->where('user_id', $priceList->seller_id)->whereIn('phone_model_id', $modelIds)
                ->with(['phoneModel', 'images.media', 'attributeValues.attribute'])->latest('published_at')->get();
            $relatedListings = $priceList->items->mapWithKeys(function ($item) use ($candidates): array {
                $matching = $candidates->filter(function ($listing) use ($item): bool {
                    if ($listing->phone_model_id !== $item->phone_model_id) return false;
                    foreach (['storage' => $item->storage, 'ram' => $item->ram, 'color' => $item->color, 'battery_health' => $item->battery_health] as $slug => $expected) {
                        if ($expected === null || $expected === '') continue;
                        $value = $listing->attributeValues->first(fn ($attributeValue) => $attributeValue->attribute?->slug === $slug);
                        $actual = $value?->value_json ?? $value?->value_string ?? $value?->value_integer ?? $value?->value_decimal;
                        if ($actual === null || $this->normalizeComparableValue($actual) !== $this->normalizeComparableValue($expected)) return false;
                    }
                    if ($item->condition) {
                        $condition = $listing->attributeValues->first(fn ($attributeValue) => $attributeValue->attribute?->slug === 'condition');
                        $actualCondition = $condition?->value_json ?? $condition?->value_string;
                        $allowed = $item->condition === 'new' ? ['نو', 'new'] : ['در حد نو', 'کارکرده', 'استوک', 'used'];
                        if ($actualCondition === null || ! in_array($this->normalizeComparableValue($actualCondition), array_map($this->normalizeComparableValue(...), $allowed), true)) return false;
                    }
                    return true;
                })->values();

                return [$item->id => $matching];
            });
        }

        return view('price-lists.show', compact('priceList', 'relatedListings'));
    }

    public function report(Request $request, PriceList $priceList): RedirectResponse
    {
        $this->ensureEnabled();
        $this->authorize('report', $priceList);
        $validated = $request->validate([
            'reason' => ['required', 'in:incorrect_price,stale,misleading,inappropriate,other'],
            'details' => ['nullable', 'string', 'max:500'],
        ]);
        PriceListReport::query()->firstOrCreate([
            'price_list_id' => $priceList->id,
            'reporter_id' => $request->user()->id,
        ], [
            'reason' => $validated['reason'],
            'details' => trim((string) ($validated['details'] ?? '')) ?: null,
        ]);

        return back()->with('status', 'گزارش شما برای بررسی ثبت شد.');
    }

    private function ensureEnabled(): void
    {
        abort_unless((bool) config('price_lists.enabled', true), 404);
    }

    private function normalizeComparableValue(mixed $value): string
    {
        $text = mb_strtolower(trim(PersianSearch::normalize((string) $value)));
        $text = preg_replace('/\s*(?:گیگابایت|گیگ|gb|g)\s*$/iu', '', $text) ?? $text;
        $text = preg_replace('/[\s\x{200C}]+/u', '', $text) ?? $text;

        return preg_replace('/[^\pL\pN]/u', '', $text) ?? $text;
    }
}
