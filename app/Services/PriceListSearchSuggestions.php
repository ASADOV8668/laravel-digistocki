<?php

namespace App\Services;

use App\Contracts\SearchEngine;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\PhoneModel;
use App\Models\PhoneSeries;
use App\Models\PriceListItem;
use App\Search\SearchIntent;
use App\Support\LocationPreference;
use App\Support\PersianSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Supplies price-list data to the shared catalog autocomplete and ranker. */
final class PriceListSearchSuggestions
{
    public function __construct(private readonly SearchEngine $searchEngine) {}

    public function suggest(Request $request, SearchSuggestionRanker $ranker)
    {
        $rawTerm = trim((string) $request->input('q'));
        $correction = PersianSearch::correction($rawTerm);
        if (mb_strlen(PersianSearch::normalize($rawTerm)) < 2) {
            return response()->json(['correction' => $correction, 'family' => null, 'series' => [], 'brands' => [], 'models' => [], 'attributes' => [], 'facets' => []]);
        }

        $location = LocationPreference::resolve($request);
        $searchItems = $this->visibleItems($location);
        $intent = $this->searchEngine->interpret($rawTerm);
        $intentModelIds = collect($intent?->modelIds ?? [])->map(fn ($id): int => (int) $id)->unique();
        $availableModelIds = (clone $searchItems)->whereNotNull('phone_model_id')->select('phone_model_id')->distinct();
        $likes = collect([$rawTerm, $correction])->filter()->map(fn ($value) => '%'.addcslashes(PersianSearch::normalize((string) $value), '%_\\').'%')->unique()->values();

        $modelCounts = (clone $searchItems)->whereNotNull('phone_model_id')
            ->selectRaw('phone_model_id, COUNT(*) AS result_count, MAX(created_at) AS latest_item_at')
            ->groupBy('phone_model_id')->get()->keyBy('phone_model_id');
        $models = PhoneModel::query()->where('is_active', true)->whereIn('id', $availableModelIds)->with('brand')
            ->where(function (Builder $query) use ($intentModelIds, $likes): void {
                if ($intentModelIds->isNotEmpty()) {
                    $query->whereIn('id', $intentModelIds->all());
                    return;
                }
                foreach ($likes as $like) {
                    $query->orWhere('name', 'like', $like)->orWhere('name_fa', 'like', $like)->orWhere('name_en', 'like', $like)
                        ->orWhereHas('brand', fn (Builder $brand) => $brand->where('name', 'like', $like)->orWhere('name_en', 'like', $like));
                }
            })->limit(50)->get();

        $modelSuggestions = $ranker->rank($models->map(function (PhoneModel $model) use ($modelCounts, $intent, $intentModelIds): array {
            $count = (int) ($modelCounts->get($model->id)?->result_count ?? 0);
            $attributes = $intentModelIds->contains((int) $model->id) ? array_values($intent?->attributeFilters ?? []) : [];
            return [
                'id' => $model->id,
                'brand_id' => $model->brand_id,
                'label' => $model->name_fa ?: $model->name,
                'secondary' => $model->name_en ?: $model->name,
                'brand' => $model->brand?->name,
                'type' => 'model',
                'search_term' => implode(' ', array_filter([$model->name_fa ?: $model->name, ...$attributes])),
                'count' => $count,
                'global_count' => $count,
                'latest_listing_at' => $modelCounts->get($model->id)?->latest_item_at,
                'is_active' => (bool) $model->is_active,
            ];
        }), $rawTerm)->take(12)->values();

        $availableBrandIds = (clone $searchItems)->whereNotNull('brand_id')->select('brand_id')->distinct();
        $brandCounts = (clone $searchItems)->whereNotNull('brand_id')->selectRaw('brand_id, COUNT(*) AS result_count')->groupBy('brand_id')->get()->keyBy('brand_id');
        $brands = Brand::query()->where('is_active', true)->whereIn('id', $availableBrandIds)
            ->where(function (Builder $query) use ($likes): void {
                foreach ($likes as $like) $query->orWhere('name', 'like', $like)->orWhere('name_en', 'like', $like);
            })->limit(50)->get();
        $brandSuggestions = $ranker->rank($brands->map(fn (Brand $brand): array => [
            'id' => $brand->id, 'label' => $brand->name, 'secondary' => $brand->name_en, 'type' => 'brand',
            'count' => (int) ($brandCounts->get($brand->id)?->result_count ?? 0),
            'global_count' => (int) ($brandCounts->get($brand->id)?->result_count ?? 0), 'is_active' => (bool) $brand->is_active,
        ]), $rawTerm)->take(6)->values();

        $family = null;
        $series = collect();
        $compact = preg_replace('/[\s\-_]+/u', '', PersianSearch::normalize($rawTerm)) ?: '';
        if (in_array($compact, ['ip', 'iph', 'iphone', 'ایفون'], true)) {
            $apple = Brand::query()->where('is_active', true)->where('name_en', 'Apple')->whereIn('id', $availableBrandIds)->first();
            if ($apple) {
                $family = ['id' => $apple->id, 'brand_id' => $apple->id, 'label' => 'iPhone', 'secondary' => $apple->name, 'type' => 'family', 'count' => (int) ($brandCounts->get($apple->id)?->result_count ?? 0)];
                $series = PhoneSeries::query()->where('brand_id', $apple->id)->where('is_active', true)
                    ->whereHas('phoneModels', fn (Builder $query) => $query->whereIn('id', $availableModelIds))
                    ->with(['phoneModels' => fn ($query) => $query->whereIn('id', $availableModelIds)])
                    ->limit(20)->get()->map(fn (PhoneSeries $item): array => [
                        'id' => $item->id, 'brand_id' => $apple->id, 'label' => 'iPhone '.$item->name,
                        'secondary' => $item->name_en ?: $item->name, 'type' => 'series',
                        'count' => (int) $item->phoneModels->sum(fn (PhoneModel $model) => (int) ($modelCounts->get($model->id)?->result_count ?? 0)),
                        'global_count' => (int) $item->phoneModels->sum(fn (PhoneModel $model) => (int) ($modelCounts->get($model->id)?->result_count ?? 0)),
                        'is_active' => (bool) $item->is_active,
                    ]);
            }
        }

        $selectedModelId = $request->integer('model_id');
        [$facets, $facetContext] = $selectedModelId ? $this->facets($searchItems, $selectedModelId) : [[], null];

        return response()->json([
            'family' => $family,
            'series' => $ranker->rank($series, $rawTerm)->values(),
            'brands' => $brandSuggestions,
            'attributes' => [],
            'models' => $modelSuggestions,
            'facets' => $facets,
            'facetContext' => $facetContext,
            'featureSearch' => null,
            'correction' => $correction,
        ]);
    }

    private function facets(Builder $items, int $modelId): array
    {
        $model = PhoneModel::query()->where('is_active', true)->find($modelId);
        if (! $model) return [[], null];
        $rows = (clone $items)->where('phone_model_id', $modelId)->limit(300)->get(['color', 'storage', 'ram', 'battery_health', 'condition', 'attributes']);
        $facets = Attribute::query()->where('is_active', true)->where('is_filterable', true)->orderBy('sort_order')->get(['id', 'slug'])
            ->map(function (Attribute $attribute) use ($rows): ?array {
                $values = $rows->map(function (PriceListItem $item) use ($attribute): mixed {
                    return match ($attribute->slug) {
                        'color', 'storage', 'ram', 'condition' => $item->{$attribute->slug} ?: data_get($item->attributes, $attribute->slug),
                        'battery_health' => $item->battery_health ?: data_get($item->attributes, $attribute->slug),
                        default => data_get($item->attributes, $attribute->slug),
                    };
                })->flatten()->filter(fn ($value) => is_scalar($value) && trim((string) $value) !== '')->map(fn ($value) => (string) $value)->unique()->take(12)->values();
                return $values->isEmpty() ? null : ['id' => $attribute->id, 'slug' => $attribute->slug, 'values' => $values];
            })->filter()->values()->all();

        return [$facets, ['label' => $model->name_fa ?: $model->name]];
    }

    private function visibleItems(array $location): Builder
    {
        return PriceListItem::query()->whereHas('priceList', function (Builder $lists) use ($location): void {
            $lists->publiclyVisible()
                ->when($location['province_id'] ?? null, fn (Builder $query, int $provinceId) => $query->whereHas('store', fn (Builder $store) => $store->where('province_id', $provinceId)))
                ->when(! empty($location['city_ids']), fn (Builder $query) => $query->whereIn('city_id', $location['city_ids']));
        });
    }
}
