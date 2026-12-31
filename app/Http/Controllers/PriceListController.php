<?php

namespace App\Http\Controllers;

use App\Models\PriceList;
use App\Models\PriceListReport;
use App\Models\PriceListItem;
use App\Models\Attribute;
use App\Contracts\SearchEngine;
use App\Support\LocationPreference;
use App\Support\PersianSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Sadegh19b\LaravelIranCities\Models\City;
use Sadegh19b\LaravelIranCities\Models\Province;

class PriceListController extends Controller
{
    public function index(Request $request): View
    {
        $this->ensureEnabled();
        if ($request->filled('city') && ! $request->hasAny(['city_id', 'city_ids'])) {
            $request->merge(['city_id' => $request->input('city')]);
        }
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'integer', 'exists:cities,id'],
            'province_id' => ['nullable', 'integer', 'exists:provinces,id'],
            'city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'city_ids' => ['nullable', 'array', 'max:100'],
            'city_ids.*' => ['integer', 'distinct', 'exists:cities,id'],
            'phone_model_id' => ['nullable', 'integer', 'exists:phone_models,id'],
            'model_id' => ['nullable', 'integer', 'exists:phone_models,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'filters' => ['nullable', 'array'],
            'filters.*' => ['nullable', 'string', 'max:100'],
        ]);
        $queryText = trim((string) ($validated['q'] ?? ''));
        $locationPreference = LocationPreference::viewPayload($request);
        $intent = $queryText !== '' ? app(SearchEngine::class)->interpret($queryText) : null;
        $selectedModelId = (int) ($validated['phone_model_id'] ?? $validated['model_id'] ?? 0);
        $intentModelIds = collect($intent?->modelIds ?? [])->map(fn ($id): int => (int) $id)->unique()->values();
        if ($selectedModelId > 0) {
            $intentModelIds = collect([$selectedModelId]);
        }
        $intentFilters = (array) ($intent?->attributeFilters ?? []);
        $explicitFilters = collect($validated['filters'] ?? [])->filter(fn ($value) => $value !== null && $value !== '');

        $lists = PriceList::query()->publiclyVisible()
            ->with(['store.city', 'store.user', 'items.phoneModel'])
            ->when($locationPreference['province_id'], fn ($query, int $provinceId) => $query->whereHas('store', fn ($store) => $store->where('province_id', $provinceId)))
            ->when($locationPreference['city_ids'] !== [], fn ($query) => $query->whereIn('city_id', $locationPreference['city_ids']))
            ->when(! $intent || ($intentModelIds->isEmpty() && $intentFilters === []), function ($query) use ($queryText): void {
                if ($queryText === '') return;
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
            ->when($intentModelIds->isNotEmpty() || ! empty($validated['brand_id']) || $intentFilters !== [] || $explicitFilters->isNotEmpty(), function ($query) use ($intentModelIds, $validated, $intentFilters, $explicitFilters): void {
                $filters = collect($intentFilters)->merge($explicitFilters)->unique();
                $attributes = Attribute::query()->whereIn('id', $filters->keys())->where('is_active', true)->get(['id', 'slug'])->keyBy('id');
                $query->whereHas('items', function ($items) use ($intentModelIds, $validated, $filters, $attributes): void {
                    if ($intentModelIds->isNotEmpty()) $items->whereIn('phone_model_id', $intentModelIds);
                    if (! empty($validated['brand_id'])) $items->where('brand_id', (int) $validated['brand_id']);
                    foreach ($filters as $attributeId => $value) {
                        $slug = $attributes->get((int) $attributeId)?->slug;
                        if (! $slug || ! is_scalar($value)) continue;
                        $column = in_array($slug, ['color', 'storage', 'ram', 'condition', 'battery_health'], true) ? $slug : null;
                        $items->where(function ($match) use ($slug, $column, $value): void {
                            if ($column) $match->where($column, 'like', '%'.addcslashes((string) $value, '%_\\').'%');
                            $match->orWhereJsonContains('attributes->'.$slug, $value);
                        });
                    }
                });
            })
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(max(1, (int) config('price_lists.page_size', 12)))
            ->withQueryString();

        $popularCityIds = PriceList::query()->publiclyVisible()->whereNotNull('city_id')
            ->select('city_id')->selectRaw('COUNT(*) AS list_count')->groupBy('city_id')
            ->orderByDesc('list_count')->limit(8)->pluck('city_id');
        $popularCities = City::query()->with('province:id,name')->whereIn('id', $popularCityIds)->get(['id', 'name', 'province_id']);
        $provinces = Province::query()->orderBy('name')->get(['id', 'name']);

        return view('price-lists.index', compact('lists', 'popularCities', 'provinces', 'locationPreference', 'queryText'));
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
