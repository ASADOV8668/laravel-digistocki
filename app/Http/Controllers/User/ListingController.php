<?php

namespace App\Http\Controllers\User;

use App\Contracts\SearchEngine;
use App\Services\ListingImport\InventoryMatch;
use App\Enums\AttributeType;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreListingRequest;
use App\Http\Requests\UpdateListingRequest;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Listing;
use App\Models\ListingAttributeValue;
use App\Models\ListingImage;
use App\Models\PhoneModel;
use App\Models\PhoneSeries;
use App\Models\User;
use App\Notifications\PendingListingNotification;
use App\Search\SearchIntent;
use App\Services\ContactOtpService;
use App\Services\DefaultListingImage;
use App\Services\ImageService;
use App\Services\ListingAttributeOptionRegistrar;
use App\Services\ListingFilterOptionService;
use App\Services\ListingMediaService;
use App\Services\ListingProximitySort;
use App\Services\ListingRules;
use App\Services\LocationResolver;
use App\Services\NaturalListingSearch;
use App\Services\NotificationReadService;
use App\Services\SearchAnalytics;
use App\Services\SearchDictionaryLearner;
use App\Services\SearchIntentApplier;
use App\Services\SearchQueryExpander;
use App\Services\SearchSuggestionRanker;
use App\Services\SystemOptions;
use App\Support\ListingTitle;
use App\Support\LocationPreference;
use App\Support\PersianNumber;
use App\Support\PersianSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Sadegh19b\LaravelIranCities\Models\City;
use Sadegh19b\LaravelIranCities\Models\Province;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

class ListingController extends Controller
{
    public function autocomplete(Request $request)
    {
        $rawTerm = trim((string) $request->input('q'));
        $term = $this->normalizeSearchTerm($rawTerm);

        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $likes = $this->searchLikes($rawTerm);
        $listings = LocationPreference::apply(Listing::query(), LocationPreference::resolve($request))
            ->published()
            ->with(['brand', 'phoneModel', 'primaryImage', 'images', 'attributeValues.attribute'])
            ->where(function (Builder $query) use ($likes) {
                $query->where(fn (Builder $title) => $this->whereAnyLike($title, ['title'], $likes))
                    ->orWhereHas('brand', fn (Builder $brand) => $this->whereAnyLike($brand, ['name', 'name_en'], $likes))
                    ->orWhereHas('phoneModel', fn (Builder $model) => $this->whereAnyLike($model, ['name', 'name_fa', 'name_en'], $likes));
            })
            ->latest('published_at')
            ->limit(8)
            ->get();

        return response()->json($listings->map(fn (Listing $listing) => [
            'title' => $listing->title,
            'meta' => $listing->brand->name.' · '.($listing->phoneModel->name_fa ?: $listing->phoneModel->name),
            'url' => route('listings.show', $listing),
            'image' => ($listing->primaryImage ?? $listing->images->first())?->displayUrl(true)
                ?: (app(DefaultListingImage::class)->forListing($listing) ?? asset('images/listing-placeholder.svg')),
        ])->values());
    }

    public function searchSuggestions(Request $request, SearchSuggestionRanker $ranker)
    {
        if ($request->query('target') === 'price-lists') {
            return app(\App\Services\PriceListSearchSuggestions::class)->suggest($request, $ranker);
        }

        $rawTerm = trim((string) $request->input('q'));
        $term = $this->normalizeSearchTerm($rawTerm);
        $correction = PersianSearch::correction($rawTerm);

        if (mb_strlen($term) < 2) {
            return response()->json(['correction' => $correction, 'brands' => [], 'models' => [], 'facets' => []]);
        }

        $likes = $this->searchLikes($rawTerm);
        $location = LocationPreference::resolve($request);
        $searchIntent = app(SearchEngine::class)->interpret($rawTerm);
        $intentModelIds = collect($searchIntent?->modelIds ?? [])->map(fn ($id): int => (int) $id)->unique()->values();
        $selectedModelId = $request->integer('model_id');
        if ($searchIntent && $selectedModelId && $intentModelIds->contains($selectedModelId)) {
            $intentModelIds = collect([$selectedModelId]);
            $searchIntent = new SearchIntent([$selectedModelId], $searchIntent->attributeFilters);
        }
        $visibleListingIds = fn () => (clone LocationPreference::apply(Listing::query()->published(), $location))->select('id');
        $matchingModelListings = function (Builder $listing) use ($location, $searchIntent): Builder {
            $this->applyVisibleListingScope($listing, $location);
            if ($searchIntent && $searchIntent->attributeFilters !== []) {
                app(SearchIntentApplier::class)->apply($listing, $searchIntent);
            }

            return $listing;
        };
        $brands = Brand::query()
            ->where('is_active', true)
            ->whereHas('listings', fn (Builder $listing) => $this->applyVisibleListingScope($listing, $location))
            ->where(fn (Builder $query) => $this->whereAnyLike($query, ['name', 'name_en'], $likes))
            ->withCount(['listings as listing_count' => fn (Builder $listing) => $this->applyVisibleListingScope($listing, $location)])
            ->withCount(['listings as global_count' => fn (Builder $listing) => $listing->published()])
            ->withSum(['listings as popularity_views' => fn (Builder $listing) => $this->applyVisibleListingScope($listing, $location)], 'views_count')
            ->withMax(['listings as latest_listing_at' => fn (Builder $listing) => $this->applyVisibleListingScope($listing, $location)], 'published_at')
            ->limit(50)
            ->get();

        $models = PhoneModel::query()
            ->where('is_active', true)
            ->with('brand')
            ->whereHas('listings', $matchingModelListings)
            ->where(function (Builder $query) use ($likes, $intentModelIds): void {
                if ($intentModelIds->isNotEmpty()) {
                    $query->whereIn('id', $intentModelIds);

                    return;
                }
                $this->whereAnyLike($query, ['name', 'name_fa', 'name_en'], $likes);
                $query->orWhereHas('brand', fn (Builder $brand) => $this->whereAnyLike($brand, ['name', 'name_en'], $likes));
            })
            ->withCount(['listings as listing_count' => $matchingModelListings])
            ->withCount(['listings as global_count' => fn (Builder $listing) => $listing->published()])
            ->withSum(['listings as popularity_views' => $matchingModelListings], 'views_count')
            ->withMax(['listings as latest_listing_at' => $matchingModelListings], 'published_at')
            ->limit(50)
            ->get();

        $attributes = Attribute::query()
            ->where('is_active', true)
            ->whereHas('listingValues', fn (Builder $value) => $value->whereIn('listing_id', $visibleListingIds()))
            ->where(fn (Builder $query) => $this->whereAnyLike($query, ['name', 'slug'], $likes))
            ->withCount(['listingValues as listing_count' => fn (Builder $value) => $value->whereIn('listing_id', $visibleListingIds())])
            ->limit(50)
            ->get();

        // Keep the iPhone family search progressive: "iph"/"iphone" first
        // exposes the family, then the active series, and only then models.
        $familySearchTerm = preg_replace('/[\s\-_]+/u', '', PersianSearch::normalize($rawTerm)) ?: PersianSearch::normalize($rawTerm);
        $isIphoneFamilySearch = in_array($familySearchTerm, ['ip', 'iph', 'iphone', 'ایفون'], true);
        $iphoneFamily = null;
        $series = collect();
        if ($isIphoneFamilySearch) {
            $apple = Brand::query()
                ->where('is_active', true)
                ->where('name_en', 'Apple')
                ->whereHas('listings', fn (Builder $listing) => $this->applyVisibleListingScope($listing, $location))
                ->withCount(['listings as listing_count' => fn (Builder $listing) => $this->applyVisibleListingScope($listing, $location)])
                ->first();
            if ($apple) {
                $iphoneFamily = [
                    'id' => $apple->id,
                    'brand_id' => $apple->id,
                    'label' => 'iPhone',
                    'secondary' => $apple->name,
                    'type' => 'family',
                    'count' => (int) $apple->listing_count,
                ];
                $series = PhoneSeries::query()
                    ->where('brand_id', $apple->id)
                    ->where('is_active', true)
                    ->whereHas('phoneModels', function (Builder $query) use ($location): void {
                        $query->where('is_active', true)
                            ->whereHas('listings', fn (Builder $listing) => $this->applyVisibleListingScope($listing, $location));
                    })
                    ->with(['phoneModels' => function ($query) use ($location): void {
                        $query->where('is_active', true)
                            ->whereHas('listings', fn (Builder $listing) => $this->applyVisibleListingScope($listing, $location))
                            ->withCount(['listings as listing_count' => fn (Builder $listing) => $this->applyVisibleListingScope($listing, $location)]);
                    }])
                    ->get()
                    ->values();
            }
        }

        $brandSuggestions = $ranker->rank($brands->map(fn (Brand $brand) => [
            'id' => $brand->id,
            'label' => $brand->name,
            'secondary' => $brand->name_en,
            'type' => 'brand',
            'count' => (int) $brand->listing_count,
            'global_count' => (int) $brand->global_count,
            'popularity_views' => (int) ($brand->popularity_views ?? 0),
            'latest_listing_at' => $brand->latest_listing_at,
            'is_active' => (bool) $brand->is_active,
        ]), $rawTerm)->take(6)->values();
        $attributeSuggestions = $ranker->rank($attributes->map(fn (Attribute $attribute) => [
            'id' => $attribute->id,
            'label' => $attribute->name,
            'secondary' => $attribute->slug,
            'type' => 'attribute',
            'count' => (int) $attribute->listing_count,
            'global_count' => (int) $attribute->listing_count,
            'is_active' => (bool) $attribute->is_active,
        ]), $rawTerm)->take(8)->values();
        $modelSuggestionRows = $models->map(fn (PhoneModel $model) => [
            'id' => $model->id,
            'brand_id' => $model->brand_id,
            'label' => $model->name_fa ?: $model->name,
            'secondary' => $model->name_en ?: $model->name,
            'brand' => $model->brand?->name,
            'type' => 'model',
            'search_term' => implode(' ', array_filter([
                $model->name_fa ?: $model->name,
                ...($intentModelIds->contains((int) $model->id) ? array_values($searchIntent?->attributeFilters ?? []) : []),
            ])),
            'count' => (int) $model->listing_count,
            'global_count' => (int) $model->global_count,
            'popularity_views' => (int) ($model->popularity_views ?? 0),
            'latest_listing_at' => $model->latest_listing_at,
            'is_active' => (bool) $model->is_active,
        ]);
        $intentModelSuggestions = $modelSuggestionRows->filter(fn (array $model): bool => $intentModelIds->contains((int) $model['id']));
        $textModelSuggestions = $modelSuggestionRows->reject(fn (array $model): bool => $intentModelIds->contains((int) $model['id']));
        $modelSuggestions = $ranker->rank($intentModelSuggestions, $rawTerm)
            ->concat($ranker->rank($textModelSuggestions, $rawTerm))
            ->take(12)
            ->values();
        $seriesSuggestions = $ranker->rank($series->map(fn (PhoneSeries $item) => [
            'id' => $item->id,
            'brand_id' => $item->brand_id,
            'label' => 'iPhone '.$item->name,
            'secondary' => $item->name_en ?: $item->name,
            'type' => 'series',
            'count' => (int) $item->phoneModels->sum('listing_count'),
            'global_count' => (int) $item->phoneModels->sum('listing_count'),
            'is_active' => (bool) $item->is_active,
        ]), $rawTerm)->values();
        // Broad brand, family and variant searches should lead with matching
        // models. Facets become useful once a single model is identified.
        $hasOneModel = $intentModelIds->count() === 1;
        $dynamicFacets = $hasOneModel ? $this->searchFacets($searchIntent, $location, $rawTerm) : [];
        $facetContext = $dynamicFacets !== [] ? $this->searchFacetContext($searchIntent) : null;
        $featureSearch = $this->featureSearchSuggestions($searchIntent, $location);

        return response()->json([
            'family' => $iphoneFamily,
            'series' => $seriesSuggestions,
            'brands' => $brandSuggestions,
            'attributes' => $attributeSuggestions,
            'models' => $modelSuggestions,
            'facets' => $dynamicFacets,
            'facetContext' => $facetContext,
            'featureSearch' => $featureSearch,
            'correction' => $correction,
        ]);
    }

    public function modelAttributes(Request $request, PhoneModel $phoneModel, ListingFilterOptionService $filterOptions)
    {
        abort_unless($phoneModel->is_active, 404);

        $activeOnly = $request->input('active_only', '1') !== '0';
        $scope = Listing::query()
            ->approved()
            ->where('phone_model_id', $phoneModel->id)
            ->where(function (Builder $query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->when($activeOnly, fn (Builder $query) => $query->where('is_user_disabled', false));

        $isListingForm = $request->boolean('all');
        if ($isListingForm) {
            $attributes = Attribute::query()
                ->where('is_active', true)
                ->visibleForModel($phoneModel->id)
                ->with('optionRestrictions')
                ->orderBy('sort_order')
                ->get();
        } else {
            $attributeIds = ListingAttributeValue::query()
                ->whereIn('listing_id', (clone $scope)->select('id'))
                ->whereHas('attribute', fn (Builder $query) => $query->where('is_active', true)->where('is_filterable', true))
                ->distinct()
                ->pluck('attribute_id');
            $attributes = Attribute::query()
                ->whereIn('id', $attributeIds)
                ->where('is_active', true)
                ->where('is_filterable', true)
                ->with('optionRestrictions')
                ->orderBy('sort_order')
                ->get();
        }

        return response()->json($filterOptions->payload(
            $attributes,
            $scope,
            (array) $request->input('filters', []),
            ! $isListingForm,
            $isListingForm ? $phoneModel->id : null,
        ));
    }

    public function smartSearchAttributes(Request $request, PhoneModel $phoneModel, ListingFilterOptionService $filterOptions, SystemOptions $options): JsonResponse
    {
        abort_unless($phoneModel->is_active, 404);

        $attributes = Attribute::query()
            ->where('is_active', true)
            ->visibleForModel($phoneModel->id)
            ->with([
                'optionRestrictions',
                'modelAttributes' => fn ($query) => $query->where('phone_model_id', $phoneModel->id),
            ])
            ->get();
        $scope = Listing::query()
            ->approved()
            ->where('phone_model_id', $phoneModel->id)
            ->where(function (Builder $query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->when($request->input('active_only', '1') !== '0', fn (Builder $query) => $query->where('is_user_disabled', false));
        $payload = collect($filterOptions->payload(
            $attributes,
            $scope,
            (array) $request->input('filters', []),
            true,
            $phoneModel->id,
        ));
        $payloadById = $payload->keyBy('id');
        $extendedWizardSchemaReady = Schema::hasColumn('brand_listing_wizard_steps', 'is_active');
        $configuredSteps = collect();
        if ($options->searchWizardEnabled()) {
            $wizardQuery = $phoneModel->brand()->first()?->wizardSteps();
            if ($wizardQuery) {
                $configuredSteps = $extendedWizardSchemaReady
                    ? $wizardQuery->where('is_active', true)->with(['attribute', 'outgoingConstraints.targetStep.attribute'])->orderBy('priority')->orderBy('sort_order')->get()
                    : $wizardQuery->with('attribute')->orderBy('sort_order')->get();
            }
        }
        if ($extendedWizardSchemaReady && Schema::hasTable('search_step_constraints')) {
            $payload = $this->applySearchStepConstraints($payload, $configuredSteps, (array) $request->input('filters', []));
        }
        $payloadById = $payload->keyBy('id');
        $orderedIds = $configuredSteps
            ->where('step_type', 'attribute')
            ->map(fn ($step): int => (int) $step->attribute_id)
            ->filter(fn (int $attributeId): bool => $payloadById->has($attributeId))
            ->unique()
            ->values();
        $hasConfiguredSteps = $configuredSteps->isNotEmpty();

        if (! $hasConfiguredSteps) {
            $orderedIds = $phoneModel->attributes()
                ->where('attributes.is_active', true)
                ->orderBy('model_attributes.sort_order')
                ->orderBy('attributes.sort_order')
                ->pluck('attributes.id');
        }

        $ordered = $orderedIds->map(fn (int $attributeId) => $payloadById->get($attributeId))->filter();
        $remaining = $hasConfiguredSteps
            ? collect()
            : $payload->reject(fn (array $attribute): bool => $orderedIds->contains((int) $attribute['id']));

        return response()->json($ordered->merge($remaining)->values());
    }

    public function models(Request $request)
    {
        $likes = $this->searchLikes((string) $request->input('q'));
        $location = LocationPreference::resolve($request);

        $models = PhoneModel::query()
            ->where('is_active', true)
            ->with('brand')
            ->when($request->input('scope') === 'search', function (Builder $query) use ($request, $location): void {
                $activeOnly = $request->input('active_only', '1') !== '0';
                $visibleListings = LocationPreference::apply(Listing::query(), $location)
                    ->approved()
                    ->where(function (Builder $listingQuery): void {
                        $listingQuery->whereNull('expires_at')->orWhere('expires_at', '>', now());
                    })
                    ->when($activeOnly, fn (Builder $listingQuery) => $listingQuery->where('is_user_disabled', false));

                $query->whereIn('id', $visibleListings->select('phone_model_id'));
            })
            ->when($request->integer('brand_id'), fn (Builder $query, int $brandId) => $query->where('brand_id', $brandId))
            ->when($request->integer('series_id'), fn (Builder $query, int $seriesId) => $query->where('phone_series_id', $seriesId))
            ->when($likes !== [], function (Builder $query) use ($likes) {
                $query->where(function (Builder $query) use ($likes) {
                    $query->where(fn (Builder $model) => $this->whereAnyLike($model, ['name', 'name_fa', 'name_en'], $likes))
                        ->orWhereHas('brand', fn (Builder $brand) => $this->whereAnyLike($brand, ['name', 'name_en'], $likes));
                });
            })
            ->orderBy('name_fa')
            ->get();

        return response()->json($models->map(fn (PhoneModel $model) => [
            'id' => $model->id,
            'brand_id' => $model->brand_id,
            'series_id' => $model->phone_series_id,
            'label' => $model->name_fa ?: $model->name,
            'secondary' => $model->name_en ?: $model->name,
            'brand' => $model->brand?->name,
        ])->values());
    }

    public function wizardConfig(Brand $brand, Request $request): JsonResponse
    {
        abort_unless($brand->is_active, 404);

        $deviceType = $request->query('device_type');
        abort_if($deviceType !== null && (! is_string($deviceType) || ! isset(PhoneModel::DEVICE_TYPES[$deviceType])), 422);
        $catalog = $brand->phoneModels()->where('is_active', true)
            ->when($deviceType, fn (Builder $query) => $query->where('device_type', $deviceType));
        $series = $brand->phoneSeries()
            ->where('is_active', true)
            ->when($deviceType, fn (Builder $query) => $query->whereIn('id', (clone $catalog)->select('phone_series_id')->getQuery()))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
        $seriesId = $request->integer('series_id') ?: null;
        $unclassified = $deviceType && $request->query('series_id') === 'none';
        $unclassifiedModels = $deviceType && (clone $catalog)->where(fn (Builder $query) => $query
            ->whereNull('phone_series_id')->orWhereNotIn('phone_series_id', $series->modelKeys()))->exists();
        $modelQuery = (clone $catalog)
            ->when($seriesId, fn (Builder $query) => $query->where('phone_series_id', $seriesId))
            ->when($unclassified, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereNull('phone_series_id')->orWhereNotIn('phone_series_id', $series->modelKeys())));
        $modelId = $request->integer('model_id') ?: null;
        $model = $modelId
            ? (clone ($deviceType ? $modelQuery : $catalog))->whereKey($modelId)->first()
            : null;

        $models = $modelQuery
            ->with('series')
            ->orderBy('name_fa')
            ->get();

        $attributes = $model
            ? Attribute::query()->where('is_active', true)->visibleForModel($model->id)->with('optionRestrictions')->orderBy('sort_order')->get()->keyBy('id')
            : collect();
        $requiredByModel = $model?->attributes()->pluck('model_attributes.is_required', 'attributes.id') ?? collect();
        $requiredIds = $attributes->filter(fn (Attribute $attribute): bool => (bool) $requiredByModel->get($attribute->id, $attribute->is_required))->keys()->all();

        $extendedWizardSchemaReady = Schema::hasColumn('brand_listing_wizard_steps', 'is_active');
        $steps = $brand->wizardSteps();
        if ($extendedWizardSchemaReady) {
            $steps = $steps->where('is_active', true)->with('attribute')->orderBy('priority')->orderBy('sort_order')->get();
        } else {
            $steps = $steps->with('attribute')->orderBy('sort_order')->get();
        }
        if ($steps->isEmpty()) {
            $steps = collect();
            if ($series->isNotEmpty()) {
                $steps->push((object) ['step_type' => 'series', 'display_type' => 'buttons', 'is_required' => true, 'sort_order' => 1, 'attribute' => null]);
            }
            $steps->push((object) ['step_type' => 'model', 'display_type' => 'buttons', 'is_required' => true, 'sort_order' => 2, 'attribute' => null]);
            if ($model) {
                foreach ($attributes as $attribute) {
                    $steps->push((object) ['step_type' => 'attribute', 'display_type' => 'buttons', 'is_required' => in_array($attribute->id, $requiredIds, true), 'attribute' => $attribute]);
                }
            }
        }

        // A brand-level stage may exist for another model of the same brand.
        // Once the model is known, only attributes selected for that model
        // are allowed into the fast wizard.
        if ($model && $steps->isNotEmpty()) {
            $steps = $steps
                ->filter(fn ($step): bool => $step->step_type !== 'attribute'
                    || $attributes->has((int) ($step->attribute_id ?? $step->attribute?->id)))
                ->values();
        }

        // A custom stage builder must not be able to hide a required catalog
        // attribute from the form. Append missing required model attributes
        // after the admin-defined stages so the submitted listing remains valid.
        if ($model && $steps->isNotEmpty()) {
            $configuredIds = $steps
                ->filter(fn ($step): bool => $step->step_type === 'attribute' && $step->attribute?->id)
                ->map(fn ($step): int => (int) $step->attribute->id)
                ->all();
            foreach (array_diff($requiredIds, $configuredIds) as $attributeId) {
                if (! $attributes->has($attributeId)) {
                    continue;
                }
                $steps->push((object) ['step_type' => 'attribute', 'display_type' => 'buttons', 'is_required' => true, 'attribute' => $attributes->get($attributeId)]);
            }
        }

        if ($deviceType && $series->isEmpty()) {
            $steps = $steps->reject(fn ($step): bool => $step->step_type === 'series')->values();
        }
        if (! $steps->contains('step_type', 'model')) {
            $seriesStep = $steps->search(fn ($step): bool => $step->step_type === 'series');
            $steps->splice($seriesStep === false ? 0 : $seriesStep + 1, 0, [
                (object) ['step_type' => 'model', 'display_type' => 'buttons', 'is_required' => true, 'attribute' => null],
            ]);
        }

        $seriesOptions = $series->map(fn ($item) => ['id' => $item->id, 'label' => $item->name_fa ?: $item->name, 'secondary' => $item->name_en ?: $item->name])->values();
        if ($unclassifiedModels && $series->isNotEmpty()) {
            $seriesOptions->push(['id' => 'none', 'label' => 'بدون سری', 'secondary' => '']);
        }

        return response()->json([
            'brand' => ['id' => $brand->id, 'label' => $brand->name, 'secondary' => $brand->name_en, 'image' => $brand->featuredImageUrl()],
            'series' => $seriesOptions,
            'models' => $models->map(fn (PhoneModel $item) => ['id' => $item->id, 'series_id' => $unclassified ? null : $item->phone_series_id, 'label' => $item->name_fa ?: $item->name, 'secondary' => $item->name_en ?: $item->name])->values(),
            'steps' => $steps->values()->map(function ($step) use ($attributes, $model, $requiredIds): array {
                $attribute = $step->attribute?->id ? ($attributes->get($step->attribute->id) ?: $step->attribute) : null;

                return [
                    'type' => $step->step_type,
                    'independent' => (bool) ($step->is_independent ?? false),
                    'parent_step_id' => $step->parent_step_id ?? null,
                    'next_action' => $step->next_action ?? 'continue',
                    'priority' => (int) ($step->priority ?? $step->sort_order ?? 0),
                    // RAM and battery health are compact horizontal choosers in the
                    // fast listing flow, regardless of their generic admin setting.
                    'display_type' => in_array($step->attribute?->slug, ['battery_health', 'ram'], true)
                        ? 'swiper'
                        : $step->display_type,
                    'required' => (bool) $step->is_required || ($attribute !== null && in_array($attribute->id, $requiredIds, true)),
                    'attribute' => $attribute ? [
                        'id' => $attribute->id,
                        'name' => $attribute->name,
                        'slug' => $attribute->slug,
                        'type' => $attribute->type->value,
                        'unit' => $attribute->unit,
                        'options' => $attribute->optionsForModel($model?->id),
                        'option_labels' => $attribute->option_labels ?? [],
                    ] : null,
                ];
            })->values(),
        ]);
    }

    private function applySearchStepConstraints($payload, $steps, array $filters)
    {
        return $payload->map(function (array $attribute) use ($steps, $filters): array {
            foreach ($steps as $sourceStep) {
                $sourceAttributeId = (int) ($sourceStep->attribute_id ?? $sourceStep->attribute?->id);
                $selectedValues = array_values(array_filter(array_map('strval', (array) ($filters[$sourceAttributeId] ?? [])), fn (string $value): bool => $value !== ''));
                if ($sourceAttributeId < 1 || $selectedValues === []) {
                    continue;
                }

                foreach ($sourceStep->outgoingConstraints as $constraint) {
                    if (! $constraint->is_active || ($constraint->source_value !== null && ! in_array((string) $constraint->source_value, $selectedValues, true))) {
                        continue;
                    }
                    $targetAttributeId = (int) ($constraint->targetStep?->attribute_id ?? $constraint->targetStep?->attribute?->id);
                    if ($targetAttributeId !== (int) ($attribute['id'] ?? 0) || ! array_key_exists('values', $attribute)) {
                        continue;
                    }

                    $values = array_map('strval', (array) $attribute['values']);
                    if (is_array($constraint->allowed_values) && $constraint->allowed_values !== []) {
                        $values = array_values(array_intersect($values, array_map('strval', $constraint->allowed_values)));
                    }
                    if (is_array($constraint->blocked_values) && $constraint->blocked_values !== []) {
                        $values = array_values(array_diff($values, array_map('strval', $constraint->blocked_values)));
                    }
                    $attribute['values'] = $values;
                }
            }

            return $attribute;
        });
    }

    public function cities(Province $province)
    {
        return response()->json($province->cities()->orderBy('name')->get(['id', 'name', 'province_id', 'latitude', 'longitude']));
    }

    public function locationSearch(Request $request): JsonResponse
    {
        $term = PersianSearch::normalize(trim((string) $request->input('q')));
        if (mb_strlen($term) < 2) {
            return response()->json(['provinces' => [], 'cities' => []]);
        }

        $likes = PersianSearch::likes($term);
        if ($likes === []) {
            return response()->json(['provinces' => [], 'cities' => []]);
        }
        $whereAnyLike = static function (Builder $query, array $columns) use ($likes): void {
            $query->where(function (Builder $query) use ($columns, $likes): void {
                foreach ($columns as $column) {
                    foreach ($likes as $like) {
                        $query->orWhere($column, 'like', $like);
                    }
                }
            });
        };

        $provinces = Province::query()
            ->where(fn (Builder $query) => $whereAnyLike($query, ['name']))
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'name']);
        $cities = City::query()
            ->with('province:id,name')
            ->where(fn (Builder $query) => $whereAnyLike($query, ['name']))
            ->orderBy('name')
            ->limit(12)
            ->get(['id', 'name', 'province_id']);

        return response()->json([
            'provinces' => $provinces->map(fn (Province $province): array => [
                'id' => $province->id,
                'name' => $province->name,
                'type' => 'province',
            ])->values(),
            'cities' => $cities->map(fn (City $city): array => [
                'id' => $city->id,
                'name' => $city->name,
                'province_id' => $city->province_id,
                'province_name' => $city->province?->name,
                'type' => 'city',
            ])->values(),
        ]);
    }

    public function reverseLocation(Request $request, LocationResolver $resolver)
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $location = $resolver->nearest((float) $validated['latitude'], (float) $validated['longitude']);
        if (! $location) {
            return response()->json(['message' => 'برای استان‌ها و شهرها مختصات ثبت نشده است.'], 422);
        }

        return response()->json($location);
    }

    public function media(Request $request, ListingMediaService $mediaService): JsonResponse
    {
        return response()->json([
            'media' => $mediaService->ownedMedia($request->user(), 50),
        ]);
    }

    public function index(Request $request, SearchDictionaryLearner $dictionaryLearner, SearchAnalytics $searchAnalytics)
    {
        if ($request->has('compare')) {
            $ids = $request->validate(['compare' => ['required', 'array', 'min:2', 'max:3'], 'compare.*' => ['required', 'integer', 'min:1', 'distinct']])['compare'];
            $listings = Listing::query()->published()->whereKey($ids)
                ->with(['primaryImage', 'city', 'attributeValues.attribute'])->get()->keyBy('id');
            $listings = collect($ids)->map(fn ($id) => $listings->get($id))->filter()->values();

            return view('listings.compare', compact('listings'));
        }

        $selectedBrandId = $request->integer('brand_id');
        $selectedModelId = $request->integer('phone_model_id');
        $selectedModel = $request->integer('phone_model_id')
            ? PhoneModel::query()
                ->where('is_active', true)
                ->when($selectedBrandId, fn (Builder $query) => $query->where('brand_id', $selectedBrandId))
                ->find($selectedModelId)
            : null;
        $activeOnly = $request->input('active_only', '1') !== '0';
        $filterOptionScope = Listing::query()
            ->approved()
            ->where(function (Builder $scopeQuery): void {
                $scopeQuery->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->when($activeOnly, fn (Builder $scopeQuery) => $scopeQuery->where('is_user_disabled', false))
            ->when($selectedBrandId, fn (Builder $scopeQuery) => $scopeQuery->where('brand_id', $selectedBrandId))
            ->when($selectedModelId, fn (Builder $scopeQuery) => $scopeQuery->where('phone_model_id', $selectedModelId));
        $filterAttributeIds = ($selectedBrandId || $selectedModelId)
            ? ListingAttributeValue::query()
                ->whereIn('listing_id', (clone $filterOptionScope)->select('id'))
                ->whereHas('attribute', fn (Builder $query) => $query->where('is_active', true)->where('is_filterable', true))
                ->distinct()
                ->pluck('attribute_id')
            : collect();
        $filterAttributes = Attribute::query()
            ->whereIn('id', $filterAttributeIds)
            ->where('is_active', true)
            ->where('is_filterable', true)
            ->with('optionRestrictions')
            ->orderBy('sort_order')
            ->get();
        $filterAttributesById = $filterAttributes->keyBy('id');
        $searchTerm = trim((string) $request->input('q'));
        $naturalSearch = app(NaturalListingSearch::class);
        $searchIntent = app(SearchEngine::class)->interpret($searchTerm);
        $criteria = $searchIntent === null ? $naturalSearch->parse($searchTerm) : null;
        if ($selectedModelId && $criteria && $selectedModelId !== $criteria['phone_model_id']) {
            $criteria = null;
        }
        $searchLikes = $searchIntent === null && $criteria === null ? $this->searchLikes($searchTerm) : [];
        $query = Listing::query()
            ->approved()
            ->where(function (Builder $query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->when($activeOnly, fn (Builder $query) => $query->where('is_user_disabled', false))
            ->with(['brand', 'phoneModel', 'province', 'city', 'primaryImage', 'images.media', 'videos.media', 'attributeValues.attribute', 'user.storefront'])
            ->withViewerFavorite(auth()->id());

        $query->when($selectedBrandId, fn (Builder $query) => $query->where('brand_id', $selectedBrandId));
        $query->when($selectedModelId, fn (Builder $query) => $query->where('phone_model_id', $selectedModelId));
        if ($searchIntent !== null) {
            app(SearchIntentApplier::class)->apply($query, $searchIntent);
        }
        if ($criteria !== null) {
            $naturalSearch->apply($query, $criteria);
        }
        $location = LocationPreference::resolve($request);
        LocationPreference::apply($query, $location);
        $selectedCityId = $location['city_ids'][0] ?? null;
        $cityIds = collect($location['city_ids']);
        $query->when($request->integer('min_price'), fn (Builder $query, int $price) => $query->where('price', '>=', $price));
        $query->when($request->integer('max_price'), fn (Builder $query, int $price) => $query->where('price', '<=', $price));
        $query->when($searchLikes !== [], function (Builder $query) use ($searchLikes) {
            $query->where(function (Builder $query) use ($searchLikes) {
                $query->where(fn (Builder $title) => $this->whereAnyLike($title, ['title'], $searchLikes))
                    ->orWhereHas('brand', fn (Builder $brand) => $this->whereAnyLike($brand, ['name', 'name_en'], $searchLikes))
                    ->orWhereHas('phoneModel', fn (Builder $model) => $this->whereAnyLike($model, ['name', 'name_fa', 'name_en'], $searchLikes));
            });
        });

        foreach ((array) $request->input('filters', []) as $attributeId => $value) {
            $attribute = $filterAttributesById->get((int) $attributeId);
            $values = array_values(array_filter((array) $value, fn ($item) => $item !== null && $item !== ''));
            if (! $attribute || $values === []) {
                continue;
            }

            $query->whereHas('attributeValues', function (Builder $query) use ($attribute, $values) {
                $query->where('attribute_id', $attribute->id);
                if ($attribute->type === AttributeType::MultiSelect) {
                    foreach ($values as $value) {
                        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                            $query->whereRaw('JSON_SEARCH(value_json, \'one\', ?) IS NOT NULL', [$value]);
                        } else {
                            $query->whereJsonContains('value_json', $value);
                        }
                    }

                    return;
                }

                $value = $values[0];
                match ($attribute->type) {
                    AttributeType::Integer => $query->where('value_integer', (int) $value),
                    AttributeType::Decimal => $query->where('value_decimal', (float) $value),
                    AttributeType::Boolean => $query->where('value_boolean', filter_var($value, FILTER_VALIDATE_BOOLEAN)),
                    default => $query->where(function (Builder $query) use ($value): void {
                        $query->where('value_string', (string) $value);

                        // Support values saved before a catalog attribute changed
                        // from numeric to select/string.
                        if (is_numeric($value)) {
                            $query->orWhere('value_integer', (int) $value)
                                ->orWhere('value_decimal', (float) $value);
                        }
                    }),
                };
            });
        }

        $sort = in_array($request->input('sort'), ['newest', 'price_asc', 'price_desc', 'views', 'nearest'], true)
            ? $request->input('sort')
            : 'newest';
        $nearCityId = $request->integer('near_city_id');
        if ($nearCityId && ! City::query()->whereKey($nearCityId)->exists()) {
            $nearCityId = 0;
        }
        $nearCityId = $nearCityId ?: ($location['city_ids'][0] ?? 0);
        if ($sort === 'nearest' && ! $nearCityId) {
            $sort = 'newest';
        }
        $nearCityName = $sort === 'nearest' ? City::query()->whereKey($nearCityId)->value('name') : null;

        $query->orderByRaw('CASE WHEN is_user_disabled = 0 THEN 0 ELSE 1 END');
        match ($sort) {
            'price_asc' => $query->orderByRaw('CASE WHEN price IS NULL OR price_on_request = 1 THEN 1 ELSE 0 END')->orderBy('price')->latest('published_at'),
            'price_desc' => $query->orderByRaw('CASE WHEN price IS NULL OR price_on_request = 1 THEN 1 ELSE 0 END')->orderByDesc('price')->latest('published_at'),
            'views' => $query->orderByDesc('views_count')->latest('published_at'),
            'nearest' => app(ListingProximitySort::class)->apply($query, [$nearCityId]),
            default => $query->latest('published_at'),
        };

        $selectedBrand = $selectedBrandId ? Brand::query()->where('is_active', true)->find($selectedBrandId) : null;
        $selectedProvince = $location['province_id'] ? Province::query()->find($location['province_id']) : null;
        $selectedCity = $cityIds->isEmpty() && $selectedCityId ? City::query()->find($selectedCityId) : null;
        $selectedCities = $cityIds->isNotEmpty() ? City::query()->whereIn('id', $cityIds)->orderBy('name')->get() : collect();
        $without = fn (array $keys): string => route('listings.index', Arr::except($request->query(), $keys));
        $activeFilters = [];

        if ($searchLikes !== [] || $criteria !== null) {
            $activeFilters[] = ['label' => 'جستجو: '.trim((string) $request->input('q')), 'url' => $without(['q'])];
        }
        if ($selectedBrand) {
            $activeFilters[] = ['label' => 'برند: '.$selectedBrand->name, 'url' => $without(['brand_id'])];
        }
        if ($selectedModel) {
            $activeFilters[] = ['label' => 'مدل: '.($selectedModel->name_fa ?: $selectedModel->name), 'url' => $without(['phone_model_id'])];
        }
        if ($selectedProvince) {
            $activeFilters[] = ['label' => 'استان: '.$selectedProvince->name, 'url' => $without(['province_id', 'city_id'])];
        }
        if ($selectedCity) {
            $activeFilters[] = ['label' => 'شهر: '.$selectedCity->name, 'url' => $without(['city_id'])];
        }
        if ($selectedCities->isNotEmpty()) {
            $activeFilters[] = ['label' => 'شهرها: '.$selectedCities->pluck('name')->join('، '), 'url' => $without(['city_ids'])];
        }
        if ($request->filled('min_price')) {
            $activeFilters[] = ['label' => 'حداقل: '.number_format((int) $request->input('min_price')), 'url' => $without(['min_price'])];
        }
        if ($request->filled('max_price')) {
            $activeFilters[] = ['label' => 'حداکثر: '.number_format((int) $request->input('max_price')), 'url' => $without(['max_price'])];
        }
        foreach ((array) $request->input('filters', []) as $attributeId => $rawValue) {
            $attribute = $filterAttributesById->get((int) $attributeId);
            if (! $attribute) {
                continue;
            }

            $values = array_values(array_filter((array) $rawValue, fn ($value) => $value !== null && $value !== ''));
            foreach ($values as $index => $value) {
                $chipQuery = $request->query();
                $remaining = $values;
                unset($remaining[$index]);
                if ($remaining === []) {
                    unset($chipQuery['filters'][$attributeId]);
                } else {
                    $chipQuery['filters'][$attributeId] = array_values($remaining);
                }
                if (empty($chipQuery['filters'])) {
                    unset($chipQuery['filters']);
                }

                $labelValue = $attribute->type === AttributeType::Boolean
                    ? (filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'بله' : 'خیر')
                    : (string) $value;
                $activeFilters[] = [
                    'label' => $attribute->name.': '.$labelValue,
                    'url' => route('listings.index', $chipQuery),
                ];
            }
        }
        if ($sort !== 'newest') {
            $sortLabels = ['price_asc' => 'ارزان‌ترین', 'price_desc' => 'گران‌ترین', 'views' => 'پربازدیدترین', 'nearest' => 'نزدیک‌ترین'];
            $sortLabel = $sort === 'nearest'
                ? 'نزدیک‌ترین به '.City::query()->whereKey($nearCityId)->value('name')
                : $sortLabels[$sort];
            $activeFilters[] = ['label' => 'مرتب‌سازی: '.$sortLabel, 'url' => $without(['sort', 'near_city_id'])];
        }

        $filterAttributesPayload = app(ListingFilterOptionService::class)->payload(
            $filterAttributes,
            $filterOptionScope,
            (array) $request->input('filters', []),
            true,
            null,
        );

        $options = app(SystemOptions::class);
        $paginationMode = $options->listingsPaginationType();
        $listings = $query->paginate($options->searchListingsPerPage())->withQueryString();
        if ($searchTerm !== '' && ! $request->expectsJson() && $request->integer('page', 1) <= 1) {
            $dictionaryLearner->observe($searchTerm, $listings->total());
        }
        if ($searchTerm !== '' && ! $request->expectsJson() && $request->integer('page', 1) <= 1) {
            $analyticsModelId = $selectedModelId ?: ($criteria['phone_model_id'] ?? ($searchIntent?->modelIds[0] ?? null));
            $analyticsBrandId = $selectedBrandId ?: ($analyticsModelId
                ? PhoneModel::query()->whereKey($analyticsModelId)->value('brand_id') : null);
            $searchAnalytics->recordSearch($request, $searchTerm, $listings->total(), [
                'brand_id' => $analyticsBrandId,
                'phone_model_id' => $analyticsModelId,
                'province_id' => $location['province_id'] ?: null,
                'city_id' => $selectedCityId ?: null,
            ]);
        }
        $pricedListings = Listing::query()
            ->approved()
            ->where(function (Builder $query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->when($activeOnly, fn (Builder $query) => $query->where('is_user_disabled', false))
            ->whereNotNull('price')
            ->where('price_on_request', false);
        $priceFloor = (int) (clone $pricedListings)->min('price');
        $rawPriceCeiling = (int) (clone $pricedListings)->max('price');
        $hasPriceRange = $rawPriceCeiling > $priceFloor;
        $priceCeiling = $rawPriceCeiling > 0
            ? max(1000000, (int) (ceil($rawPriceCeiling / 1000000) * 1000000))
            : 1000000;
        $priceCeiling = max($priceCeiling, (int) $request->integer('max_price'));

        if ($request->expectsJson()) {
            $naturalSearchCriteria = $criteria;

            return response()->json([
                'html' => view(
                    $request->boolean('infinite') ? 'listings.partials.cards' : 'listings.partials.results',
                    $request->boolean('infinite')
                        ? compact('listings')
                        : compact('listings', 'sort', 'activeFilters', 'paginationMode', 'naturalSearchCriteria'),
                )->render(),
                'next_page_url' => $listings->nextPageUrl(),
                'has_more' => $listings->hasMorePages(),
                'sort' => $sort,
                'near_city_id' => $nearCityId,
                'near_city_name' => $nearCityName,
            ]);
        }

        return view('listings.index', [
            'listings' => $listings,
            'brands' => Brand::query()->where('is_active', true)->where('can_post_listings', true)->with(['phoneModels' => fn ($query) => $query->where('is_active', true)->orderBy('name')])->orderBy('name')->get(),
            'attributes' => Attribute::query()->where('is_active', true)->where('is_filterable', true)->orderBy('sort_order')->get(),
            'selectedModel' => $selectedModel,
            'filterAttributesPayload' => $filterAttributesPayload,
            'provinces' => Province::query()->orderBy('name')->get(['id', 'name']),
            'popularCities' => $this->popularCities(),
            'locationPreference' => LocationPreference::viewPayload($request),
            'searchWizardEnabled' => $options->searchWizardEnabled(),
            'sort' => $sort,
            'nearCityId' => $nearCityId,
            'nearCityName' => $nearCityName,
            'activeFilters' => $activeFilters,
            'naturalSearchCriteria' => $criteria,
            'hasPriceRange' => $hasPriceRange,
            'activeOnly' => $activeOnly,
            'priceCeiling' => $priceCeiling,
            'selectedCityIds' => $cityIds->all(),
            'paginationMode' => $paginationMode,
        ]);
    }

    private function popularCities()
    {
        $ids = Listing::query()
            ->published()
            ->whereNotNull('city_id')
            ->select('city_id')
            ->selectRaw('COUNT(*) AS listing_count')
            ->groupBy('city_id')
            ->orderByDesc('listing_count')
            ->limit(8)
            ->pluck('city_id');

        return City::query()
            ->with('province:id,name')
            ->whereIn('id', $ids)
            ->get(['id', 'name', 'province_id'])
            ->sortBy(fn (City $city) => $ids->search($city->id))
            ->values();
    }

    public function show(Request $request, Listing $listing, NotificationReadService $notificationReadService, SearchAnalytics $searchAnalytics)
    {
        $this->authorize('view', $listing);
        $searchId = $request->query('search_id');
        if ($searchId) {
            $searchAnalytics->recordInteraction($request, 'listing_viewed', $searchId, $listing);
        }
        if ($request->user()) {
            $notificationReadService->markTargetAsRead($request->user(), 'listing_id', $listing->getKey());
        }
        $listing->increment('views_count');
        $listing->load([
            'brand',
            'phoneModel',
            'province',
            'city',
            'user.storefront.province',
            'user.storefront.city',
            'images',
            'videos.media',
            'attributeValues.attribute',
        ]);

        $attributePairs = $listing->attributeValues->map(fn ($value) => [(int) $value->attribute_id, $value->value_string ?? $value->value_integer ?? $value->value_decimal ?? $value->value_boolean])->values();
        $relatedListings = Listing::query()
            ->published()
            ->whereKeyNot($listing->id)
            ->with(['brand', 'phoneModel', 'province', 'city', 'primaryImage', 'images.media', 'videos.media', 'attributeValues.attribute', 'user.storefront'])
            ->withViewerFavorite(auth()->id())
            ->where(function (Builder $query) use ($listing, $attributePairs) {
                $query->where('phone_model_id', $listing->phone_model_id)->orWhere('brand_id', $listing->brand_id);
                if ($attributePairs->isNotEmpty()) {
                    $query->orWhereHas('attributeValues', fn (Builder $values) => $values->whereIn('attribute_id', $attributePairs->pluck(0)->all()));
                }
            })
            ->latest('published_at')
            ->limit(12)
            ->get()
            ->sortByDesc(function (Listing $candidate) use ($listing, $attributePairs) {
                $score = $candidate->phone_model_id === $listing->phone_model_id ? 10 : 0;
                $score += $candidate->brand_id === $listing->brand_id ? 4 : 0;
                $score += $candidate->attributeValues->whereIn('attribute_id', $attributePairs->pluck(0))->count();

                return $score;
            })
            ->take(4)
            ->values();

        $revealedContactIds = request()->session()->get('revealed_contact_listings', []);
        $contactRevealed = auth()->check() || in_array($listing->id, $revealedContactIds, true);
        if ($contactRevealed && $searchId) {
            $searchAnalytics->recordInteraction($request, 'phone_number_revealed', $searchId, $listing);
        }
        $isFavorited = auth()->check() && $listing->favorites()->where('user_id', auth()->id())->exists();

        return view('listings.show', compact('listing', 'relatedListings', 'contactRevealed', 'isFavorited', 'searchId'));
    }

    public function requestContactOtp(Request $request, Listing $listing, ContactOtpService $otpService)
    {
        $this->authorize('view', $listing);
        abort_if(blank($request->user()->mobile), 422, 'برای دریافت کد تماس، شماره موبایل حساب خود را تکمیل کنید.');
        if (! $otpService->issue($request->user(), $listing)) {
            return back()->withErrors(['contact_otp' => 'پیامک ارسال نشد؛ لطفاً بعداً دوباره تلاش کنید.']);
        }

        $request->session()->put('contact_otp_listing_id', $listing->id);

        return back()->with('status', 'کد تأیید به شماره موبایل شما ارسال شد.');
    }

    public function verifyContactOtp(Request $request, Listing $listing, ContactOtpService $otpService, SearchAnalytics $searchAnalytics)
    {
        $this->authorize('view', $listing);
        $validated = $request->validate(['otp' => ['required', 'digits_between:5,6']]);
        if (! $otpService->verify($request->user(), $listing, $validated['otp'])) {
            return back()->withErrors(['otp' => 'کد واردشده نادرست یا منقضی شده است.']);
        }

        $revealed = $request->session()->get('revealed_contact_listings', []);
        $request->session()->put('revealed_contact_listings', array_values(array_unique([...$revealed, $listing->id])));
        $searchAnalytics->recordInteraction($request, 'phone_number_revealed', (string) $request->input('search_id'), $listing);
        $request->session()->forget('contact_otp_listing_id');

        return back()->with('status', 'شماره تماس فروشنده برای شما نمایش داده شد.');
    }

    public function create(Request $request, ListingRules $rules, SystemOptions $options)
    {
        if (! $rules->canCreate(auth()->user())) {
            if (! auth()->user()->storefront()->exists()) {
                return redirect()->route('storefront.edit')->with('status', 'برای ثبت آگهی، ابتدا درخواست فروشگاه خود را ثبت کنید.');
            }

            return redirect()->route('home')->with('status', 'در حال حاضر امکان ثبت آگهی برای حساب شما فعال نیست.');
        }
        $cloneListing = $request->filled('clone')
            ? Listing::query()->where('user_id', $request->user()->id)->with(['attributeValues', 'images'])->findOrFail($request->integer('clone'))
            : null;
        $cloneValues = $cloneListing?->attributeValues->mapWithKeys(fn ($value) => [$value->attribute_id => $value->value_json ?? $value->value_string ?? $value->value_integer ?? $value->value_decimal ?? $value->value_boolean])->all() ?? [];
        $store = $request->user()->storefront;
        $selectedModelId = old('phone_model_id', $cloneListing?->phone_model_id);
        $selectedModel = $selectedModelId
            ? PhoneModel::query()->where('is_active', true)->find($selectedModelId)
            : null;
        $initialAttributes = $selectedModel
            ? Attribute::query()->where('is_active', true)->visibleForModel($selectedModel->id)->with('optionRestrictions')->orderBy('sort_order')->get()
            : collect();

        return view('listings.create', [
            'brands' => Brand::query()->where('is_active', true)->where('can_post_listings', true)->with(['phoneModels' => fn ($query) => $query->where('is_active', true)->orderBy('name')])->orderBy('name')->get(),
            'attributes' => Attribute::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'initialModelAttributes' => $this->attributePayload($initialAttributes, $selectedModel?->id),
            'initialValues' => old('attributes', $cloneValues),
            'cloneListing' => $cloneListing,
            'store' => $store,
            'maxImageUploadMb' => $options->maxImageUploadMb(),
            'maxImageUploadCount' => $options->maxImageUploadCount(),
            'allowContactPrice' => $options->allowContactPrice(),
        ]);
    }

    public function edit(Listing $listing, SystemOptions $options)
    {
        $this->authorize('update', $listing);
        $listing->load(['images', 'attributeValues', 'phoneModel', 'user.storefront']);
        $attributes = Attribute::query()
            ->where('is_active', true)
            ->visibleForModel($listing->phone_model_id)
            ->with('optionRestrictions')
            ->orderBy('sort_order')
            ->get();

        return view('listings.edit', [
            'listing' => $listing,
            'store' => $listing->user?->storefront,
            'brands' => Brand::query()->where('is_active', true)->where(fn ($query) => $query->where('can_post_listings', true)->orWhere('brands.id', $listing->brand_id))->with(['phoneModels' => fn ($query) => $query->where('is_active', true)->orderBy('name')])->orderBy('name')->get(),
            'attributes' => $attributes,
            'provinces' => Province::query()->orderBy('name')->get(),
            'initialValues' => $listing->attributeValues->mapWithKeys(fn ($value) => [$value->attribute_id => $value->value_json ?? $value->value_string ?? $value->value_integer ?? $value->value_decimal ?? $value->value_boolean])->all(),
            'initialModelAttributes' => $this->attributePayload($attributes, $listing->phone_model_id),
            'maxImageUploadMb' => $options->maxImageUploadMb(),
            'maxImageUploadCount' => $options->maxImageUploadCount(),
            'allowContactPrice' => $options->allowContactPrice(),
        ]);
    }

    public function store(StoreListingRequest $request, ListingRules $rules, ImageService $imageService, ListingMediaService $mediaService, SystemOptions $options)
    {
        if (! $rules->canCreate($request->user())) {
            return redirect()->route('home')->with('status', 'ثبت آگهی برای این حساب در حال حاضر فعال نیست. اعتبار فروشگاه، وضعیت دسترسی کاربر و محدودیت ثبت آگهی را بررسی کنید.');
        }

        $validated = $request->validated();
        $brand = Brand::query()->whereKey($validated['brand_id'])->where('is_active', true)->where('can_post_listings', true)->firstOrFail();
        $model = PhoneModel::query()->whereKey($validated['phone_model_id'])->where('brand_id', $brand->id)->where('is_active', true)->firstOrFail();

        $match = app(InventoryMatch::class)->find($request->user(), [
            'brand_id' => $brand->id,
            'phone_model_id' => $model->id,
            'part_number' => $validated['part_number'] ?? null,
            'attributes' => (array) ($validated['attributes'] ?? []),
            'price' => isset($validated['price']) ? (int) $validated['price'] : null,
            'price_on_request' => (bool) ($validated['price_on_request'] ?? false),
        ]);
        $explicitClone = $request->integer('clone') > 0 && Listing::query()
            ->where('user_id', $request->user()->id)->whereKey($request->integer('clone'))->exists();
        if (! $explicitClone && isset($match['inventory_match'])) {
            return back()->withInput()->withErrors(['phone_model_id' => 'آگهی مشابهی با همین مشخصات دارید. آگهی موجود را ویرایش کنید یا آگهی جدید با همین مشخصات بسازید.'])
                ->with('listing_match_id', $match['inventory_match']['id']);
        }
        if (! $explicitClone && $match['inventory_state'] === 'review' && ! $request->boolean('confirm_distinct')) {
            $recent = $rules->hasRecentDuplicate($request->user(), $brand->id, $model->id);
            $candidates = $match['inventory_candidates'] ?? [];
            if ($recent || $candidates !== []) {
                $message = $recent
                    ? 'برای این مدل در '.PersianNumber::digits($options->listingDuplicateCooldownMinutes()).' دقیقه گذشته آگهی ثبت کرده‌اید.'
                    : 'آگهی مشابهی پیدا شد. تفاوت مشخصات را بررسی کنید.';

                return back()->withInput()->withErrors(['phone_model_id' => $message])
                    ->with('listing_review_candidates', $candidates);
            }
        }

        $storedFiles = [];
        $createdMedia = [];
        $autoPublish = ! $request->boolean('camera_listing') && ($request->user()->storefront?->allowsFreeListing() ?? false);
        try {
            $listing = DB::transaction(function () use ($validated, $request, $model, $imageService, $mediaService, $options, $rules, $autoPublish, &$storedFiles, &$createdMedia) {
                $listingData = $validated;
                unset($listingData['camera_listing'], $listingData['device_type'], $listingData['attributes'], $listingData['images'], $listingData['primary_image_index'], $listingData['primary_image_id'], $listingData['media_ids'], $listingData['media_primary_id']);
                if ($autoPublish) {
                    $listingData['title'] = ListingTitle::withoutSelectedColor($listingData['title'], (array) ($validated['attributes'] ?? []));
                }
                $listing = Listing::create([
                    ...$listingData,
                    'user_id' => $request->user()->id,
                    'slug' => Str::slug($listingData['title']).'-'.Str::lower(Str::random(8)),
                    'status' => $autoPublish ? 'approved' : 'pending',
                    'published_at' => $autoPublish ? now() : null,
                    'expires_at' => $autoPublish ? $rules->expiryDate() : null,
                ]);

                $this->saveAttributeValues($listing, $model, (array) ($validated['attributes'] ?? []));
                $uploads = (array) ($validated['images'] ?? []);
                $mediaIds = (array) ($validated['media_ids'] ?? []);
                $this->storeImages($listing, $uploads, $imageService, $mediaService, $storedFiles, $createdMedia, $validated['primary_image_index'] ?? null, $validated['primary_image_id'] ?? null, $mediaIds, $validated['media_primary_id'] ?? null);
                if ($uploads === [] && $mediaIds === [] && $request->integer('clone')) {
                    $this->cloneImages($listing, $request->integer('clone'), $options, $mediaService, $storedFiles);
                }

                if ($uploads === [] && $mediaIds === [] && ! $listing->images()->exists()) {
                    $colorAttributeId = Attribute::query()->where('slug', 'color')->value('id');
                    $color = $colorAttributeId ? ($validated['attributes'][$colorAttributeId] ?? null) : null;
                    $sourcePath = app(DefaultListingImage::class)->sourcePath(
                        $model->id,
                        is_string($color) ? $color : '',
                        $model->slug,
                    );

                    if ($sourcePath !== null) {
                        $media = $mediaService->createFromDefault($request->user(), $sourcePath);
                        $createdMedia[] = $media;
                        $mediaService->attachToListing($listing, $media, true, 0);
                    }
                }

                return $listing;
            });
        } catch (Throwable $exception) {
            $imageService->deleteMany($storedFiles);
            foreach ($createdMedia as $media) {
                $mediaService->deleteIfUnused($media);
            }

            throw $exception;
        }

        if ($listing->status->value === 'pending') {
            User::query()->where('role', 'admin')->get()->each(
                fn (User $admin) => $admin->notify(new PendingListingNotification($listing)),
            );
        }

        return redirect()->route('listings.show', $listing)->with('status', $autoPublish ? 'آگهی شما به‌صورت خودکار منتشر شد.' : 'آگهی شما برای بررسی ارسال شد.');
    }

    public function quickUpdate(Request $request, Listing $listing, SystemOptions $options): RedirectResponse|JsonResponse
    {
        abort_unless($listing->isOwnedBy($request->user()) || $request->user()->isAdmin(), 403);
        $validated = $request->validate(['price_on_request' => ['nullable', 'boolean'], 'price' => ['nullable', 'integer', 'min:0']]);
        $onRequest = $request->boolean('price_on_request');
        if ($onRequest && ! $options->allowContactPrice()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'امکان «تماس بگیرید» در تنظیمات سیستم فعال نیست.'], 422);
            }

            return back()->withErrors(['price' => 'امکان «تماس بگیرید» در تنظیمات سیستم فعال نیست.']);
        }
        if (! $onRequest && ($validated['price'] ?? null) === null) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'قیمت را وارد کنید یا گزینه «تماس بگیرید» را انتخاب کنید.'], 422);
            }

            return back()->withErrors(['price' => 'قیمت را وارد کنید یا گزینه «تماس بگیرید» را انتخاب کنید.']);
        }
        $listing->update(['price_on_request' => $onRequest, 'price' => $onRequest ? null : $validated['price']]);
        $message = 'قیمت آگهی به‌سرعت به‌روزرسانی شد.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'price' => $listing->price,
                'price_on_request' => $listing->price_on_request,
            ]);
        }

        return back()->with('status', $message);
    }

    public function toggleDisabled(Request $request, Listing $listing): RedirectResponse|JsonResponse
    {
        abort_unless($listing->isOwnedBy($request->user()) || $request->user()->isAdmin(), 403);
        $listing->update(['is_user_disabled' => ! $listing->is_user_disabled]);
        $message = $listing->is_user_disabled ? 'آگهی غیرفعال شد.' : 'آگهی دوباره فعال شد.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'is_user_disabled' => $listing->is_user_disabled,
            ]);
        }

        return back()->with('status', $message);
    }

    public function bulkAction(Request $request, ImageService $imageService, SystemOptions $options): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:disable,enable,delete,contact_price,price,sold'],
            'listing_ids' => ['required', 'array', 'min:1'],
            'listing_ids.*' => ['integer'],
            'bulk_price' => ['nullable', 'integer', 'min:0', Rule::requiredIf(fn (): bool => $request->input('action') === 'price' && in_array($request->input('bulk_price_mode', 'equal'), ['equal'], true))],
            'bulk_price_mode' => ['nullable', 'in:contact,equal,increase_percent,decrease_percent'],
            'bulk_percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'required_if:bulk_price_mode,increase_percent,decrease_percent'],
        ]);
        $listings = Listing::query()->where('user_id', $request->user()->id)->whereKey($validated['listing_ids'])->with('images')->get();
        $affectedListingIds = $listings->modelKeys();
        if ($validated['action'] === 'delete') {
            $files = $listings->flatMap(fn (Listing $listing) => $listing->images->filter(fn (ListingImage $image) => ! $image->media_id)->map(fn (ListingImage $image) => [$image->path, $image->thumbnail_path]));
            $media = $listings->flatMap(fn (Listing $listing) => $listing->images->filter(fn (ListingImage $image) => $image->media_id)->map(fn (ListingImage $image) => $image->media))->filter();
            $listings->each->forceDelete();
            $imageService->deleteMany($files);
            $media->each(fn (Media $item) => app(ListingMediaService::class)->deleteIfUnused($item));
        } elseif ($validated['action'] === 'contact_price') {
            if (! $options->allowContactPrice()) {
                if ($request->expectsJson()) {
                    return response()->json(['message' => 'امکان «تماس بگیرید» در تنظیمات سیستم فعال نیست.'], 422);
                }

                return back()->withErrors(['action' => 'امکان «تماس بگیرید» در تنظیمات سیستم فعال نیست.']);
            }

            $listings->each->update(['price' => null, 'price_on_request' => true]);
        } elseif ($validated['action'] === 'price') {
            $mode = $validated['bulk_price_mode'] ?? 'equal';

            if ($mode === 'contact') {
                if (! $options->allowContactPrice()) {
                    if ($request->expectsJson()) {
                        return response()->json(['message' => 'امکان «تماس بگیرید» در تنظیمات سیستم فعال نیست.'], 422);
                    }

                    return back()->withErrors(['bulk_price_mode' => 'امکان «تماس بگیرید» در تنظیمات سیستم فعال نیست.']);
                }

                $listings->each->update(['price' => null, 'price_on_request' => true]);
            } elseif ($mode === 'equal') {
                $listings->each->update(['price' => (int) $validated['bulk_price'], 'price_on_request' => false]);
            } else {
                $percent = (float) $validated['bulk_percent'];
                $increase = $mode === 'increase_percent';
                $listings->each(function (Listing $listing) use ($percent, $increase): void {
                    if ($listing->price_on_request || $listing->price === null) {
                        return;
                    }

                    $factor = $increase ? 1 + ($percent / 100) : 1 - ($percent / 100);
                    $price = (int) round(($listing->price * $factor) / 1000) * 1000;
                    $listing->update(['price' => max(0, $price), 'price_on_request' => false]);
                });
            }
        } elseif ($validated['action'] === 'sold') {
            $approvedListings = $listings->filter(fn (Listing $listing): bool => $listing->status->value === 'approved');
            $approvedListings->each->update(['status' => 'sold']);
            $affectedListingIds = $approvedListings->modelKeys();
        } else {
            $listings->each->update(['is_user_disabled' => $validated['action'] === 'disable']);
        }

        $messages = [
            'delete' => 'آگهی‌های انتخاب‌شده حذف شدند.',
            'contact_price' => 'قیمت آگهی‌های انتخاب‌شده حذف و حالت «تماس بگیرید» فعال شد.',
            'price' => 'قیمت آگهی‌های انتخاب‌شده به‌روزرسانی شد.',
            'disable' => 'آگهی‌های انتخاب‌شده غیرفعال شدند.',
            'enable' => 'آگهی‌های انتخاب‌شده فعال شدند.',
            'sold' => 'آگهی‌های منتشرشده انتخاب‌شده به‌عنوان فروخته‌شده علامت خوردند.',
        ];
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $messages[$validated['action']],
                'action' => $validated['action'],
                'listing_ids' => array_values($affectedListingIds),
                'price' => $validated['action'] === 'price' && ($validated['bulk_price_mode'] ?? 'equal') === 'equal'
                    ? (int) $validated['bulk_price']
                    : null,
                'price_mode' => $validated['action'] === 'price' ? ($validated['bulk_price_mode'] ?? 'equal') : null,
                'prices' => $validated['action'] === 'price'
                    ? $listings->fresh()->mapWithKeys(fn (Listing $listing) => [$listing->id => [
                        'price' => $listing->price,
                        'price_on_request' => $listing->price_on_request,
                    ]])->all()
                    : [],
            ]);
        }

        return back()->with('status', $messages[$validated['action']]);
    }

    public function update(UpdateListingRequest $request, Listing $listing, ListingRules $rules, ImageService $imageService, ListingMediaService $mediaService, SystemOptions $options)
    {
        $validated = $request->validated();
        $brand = Brand::query()->whereKey($validated['brand_id'])->where('is_active', true)->firstOrFail();
        $model = PhoneModel::query()->whereKey($validated['phone_model_id'])->where('brand_id', $brand->id)->where('is_active', true)->firstOrFail();

        $sameIdentity = app(InventoryMatch::class)->sameIdentity($listing, [
            'brand_id' => $brand->id,
            'phone_model_id' => $model->id,
            'part_number' => $validated['part_number'] ?? null,
            'attributes' => (array) ($validated['attributes'] ?? []),
        ]);
        if (! $sameIdentity && $rules->hasRecentDuplicate($request->user(), $brand->id, $model->id, null, $listing->id)) {
            throw ValidationException::withMessages([
                'phone_model_id' => 'برای این مدل در '.PersianNumber::digits($options->listingDuplicateCooldownMinutes()).' دقیقه گذشته آگهی دیگری ثبت کرده‌اید.',
            ]);
        }

        $storedFiles = [];
        $createdMedia = [];
        $autoPublish = $listing->user?->storefront?->allowsFreeListing() ?? false;
        try {
            DB::transaction(function () use ($validated, $listing, $model, $imageService, $mediaService, $rules, $autoPublish, &$storedFiles, &$createdMedia) {
                $listingData = $validated;
                unset($listingData['attributes'], $listingData['images'], $listingData['primary_image_index'], $listingData['primary_image_id'], $listingData['media_ids'], $listingData['media_primary_id']);
                if ($autoPublish) {
                    $listingData['title'] = ListingTitle::withoutSelectedColor($listingData['title'], (array) ($validated['attributes'] ?? []));
                }
                $listing->update([
                    ...$listingData,
                    'status' => $autoPublish ? 'approved' : 'pending',
                    'rejection_reason' => null,
                    'published_at' => $autoPublish ? now() : null,
                    'expires_at' => $autoPublish ? $rules->expiryDate() : null,
                ]);
                $listing->attributeValues()->delete();
                $this->saveAttributeValues($listing, $model, (array) ($validated['attributes'] ?? []));
                $this->storeImages($listing, (array) ($validated['images'] ?? []), $imageService, $mediaService, $storedFiles, $createdMedia, $validated['primary_image_index'] ?? null, $validated['primary_image_id'] ?? null, (array) ($validated['media_ids'] ?? []), $validated['media_primary_id'] ?? null);
            });
        } catch (Throwable $exception) {
            $imageService->deleteMany($storedFiles);
            foreach ($createdMedia as $media) {
                $mediaService->deleteIfUnused($media);
            }

            throw $exception;
        }

        return redirect()->route('listings.show', $listing)->with(
            'status',
            $autoPublish ? 'تغییرات آگهی ذخیره و آگهی منتشر شد.' : 'تغییرات ذخیره و آگهی دوباره برای بررسی ارسال شد.',
        );
    }

    public function destroy(Request $request, Listing $listing, ImageService $imageService, ListingMediaService $mediaService)
    {
        $this->authorize('delete', $listing);
        $images = $listing->images()->get();
        $listing->forceDelete();
        $imageService->deleteMany($images->filter(fn (ListingImage $image) => ! $image->media_id)->map(fn (ListingImage $image) => [$image->path, $image->thumbnail_path]));
        $images->filter(fn (ListingImage $image) => $image->media_id)->each(fn (ListingImage $image) => $mediaService->deleteIfUnused($image->media));

        return redirect()->route('dashboard')->with('status', 'آگهی حذف شد.');
    }

    public function markSold(Request $request, Listing $listing)
    {
        $this->authorize('markSold', $listing);
        $listing->forceFill(['status' => 'sold'])->save();

        return back()->with('status', 'آگهی به‌عنوان فروخته‌شده علامت خورد.');
    }

    public function restoreSold(Request $request, Listing $listing, ListingRules $rules)
    {
        $this->authorize('restoreSold', $listing);
        $listing->forceFill([
            'status' => 'approved',
            'is_user_disabled' => false,
            'published_at' => now(),
            'expires_at' => $rules->expiryDate(),
            'rejection_reason' => null,
        ])->save();

        return back()->with('status', 'آگهی دوباره منتشر شد.');
    }

    public function renew(Request $request, Listing $listing, ListingRules $rules)
    {
        $this->authorize('renew', $listing);

        if (! $rules->canRenew($request->user())) {
            return back()->withErrors(['listing' => 'در حال حاضر امکان ارسال مجدد این آگهی وجود ندارد.']);
        }

        $autoPublish = $listing->user?->storefront?->allowsFreeListing() ?? false;
        $listing->forceFill([
            'status' => $autoPublish ? 'approved' : 'pending',
            'published_at' => $autoPublish ? now() : null,
            'expires_at' => $autoPublish ? $rules->expiryDate() : null,
            'rejection_reason' => null,
        ])->save();

        return back()->with('status', $autoPublish ? 'آگهی دوباره منتشر شد.' : 'آگهی برای بررسی مجدد ارسال شد.');
    }

    public function destroyImage(Request $request, Listing $listing, ListingImage $image, ImageService $imageService, ListingMediaService $mediaService)
    {
        $this->authorize('update', $listing);
        abort_unless($image->listing_id === $listing->id, 404);
        $wasPrimary = (bool) $image->is_primary;
        $sortOrder = (int) $image->sort_order;
        if ($image->media_id) {
            $media = $image->media;
        } else {
            $imageService->delete($image->path, $image->thumbnail_path);
            $media = null;
        }
        $image->delete();
        $mediaService->deleteIfUnused($media);

        $replacement = $listing->images()
            ->where('sort_order', '>', $sortOrder)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first()
            ?? $listing->images()->orderBy('sort_order')->orderBy('id')->first();

        if ($wasPrimary) {
            $listing->images()->update(['is_primary' => false]);
        }

        if ($wasPrimary && $replacement) {
            $replacement->update(['is_primary' => true]);
        } elseif (! $listing->images()->where('is_primary', true)->exists() && $replacement) {
            $replacement->update(['is_primary' => true]);
        }

        return back()->with('status', 'تصویر حذف شد.');
    }

    private function saveAttributeValues(Listing $listing, PhoneModel $model, array $values): void
    {
        $attributes = Attribute::query()
            ->where('is_active', true)
            ->visibleForModel($model->id)
            ->get()
            ->keyBy('id');
        $now = now();
        $payloads = [];

        foreach ($values as $attributeId => $value) {
            $attribute = $attributes->get((int) $attributeId);
            if (! $attribute || $value === null || $value === '' || (is_array($value) && $value === [])) {
                continue;
            }

            app(ListingAttributeOptionRegistrar::class)->remember($attribute, $value);

            $payload = [
                'listing_id' => $listing->id,
                'attribute_id' => $attribute->id,
                'value_string' => null,
                'value_integer' => null,
                'value_decimal' => null,
                'value_boolean' => null,
                'value_json' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            match ($attribute->type) {
                AttributeType::Integer => $payload['value_integer'] = (int) $value,
                AttributeType::Decimal => $payload['value_decimal'] = (float) $value,
                AttributeType::Boolean => $payload['value_boolean'] = filter_var($value, FILTER_VALIDATE_BOOLEAN),
                AttributeType::MultiSelect => $payload['value_json'] = json_encode((array) $value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                default => $payload['value_string'] = (string) $value,
            };
            $payloads[] = $payload;
        }

        if ($payloads !== []) {
            ListingAttributeValue::query()->insert($payloads);
        }
    }

    private function storeImages(Listing $listing, array $images, ImageService $imageService, ListingMediaService $mediaService, array &$storedFiles = [], array &$createdMedia = [], ?int $primaryImageIndex = null, ?int $primaryImageId = null, array $mediaIds = [], ?int $mediaPrimaryId = null): void
    {
        $uploads = array_values(array_filter($images, fn ($image) => $image instanceof UploadedFile));
        $primaryImageId = filled($primaryImageId) ? (int) $primaryImageId : null;
        $primaryImageIndex = filled($primaryImageIndex) ? (int) $primaryImageIndex : null;
        $mediaPrimaryId = filled($mediaPrimaryId) ? (int) $mediaPrimaryId : null;
        $selectedPrimary = $primaryImageId !== null
            ? $listing->images()->whereKey($primaryImageId)->first()
            : null;
        $selectedMedia = collect($mediaIds)
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->map(fn (int $id) => $mediaService->findOwned($listing->user, $id))
            ->filter();
        $attachedMediaIds = $listing->images()->whereNotNull('media_id')->pluck('media_id')->map(fn ($id) => (int) $id);
        $selectedMedia = $selectedMedia->reject(fn (Media $media) => $attachedMediaIds->contains((int) $media->getKey()));

        if ($selectedMedia->isNotEmpty() && $mediaPrimaryId !== null && ! $selectedMedia->contains(fn (Media $media) => (int) $media->getKey() === $mediaPrimaryId)) {
            throw ValidationException::withMessages(['media_ids' => 'تصویر اصلی انتخاب‌شده باید در تصاویر انتخابی وجود داشته باشد.']);
        }

        $hasExplicitPrimary = $selectedPrimary !== null || $primaryImageIndex !== null || $mediaPrimaryId !== null;
        if ($hasExplicitPrimary) {
            $listing->images()->update(['is_primary' => false]);
        }

        $hasPrimary = ! $hasExplicitPrimary && $listing->images()->where('is_primary', true)->exists();
        $nextSortOrder = (int) $listing->images()->max('sort_order') + 1;

        foreach ($uploads as $index => $image) {
            $media = $mediaService->createFromUpload($listing->user, $image, $imageService);
            $createdMedia[] = $media;
            $isPrimary = $mediaPrimaryId === null
                && ($primaryImageIndex !== null ? $index === $primaryImageIndex : ! $hasPrimary);
            $mediaService->attachToListing($listing, $media, $isPrimary, $nextSortOrder++);
            $hasPrimary = $hasPrimary || $isPrimary;
        }

        foreach ($selectedMedia as $media) {
            $isPrimary = $mediaPrimaryId !== null
                ? (int) $media->getKey() === $mediaPrimaryId
                : ! $hasPrimary;
            $mediaService->attachToListing($listing, $media, $isPrimary, $nextSortOrder++);
            $hasPrimary = $hasPrimary || $isPrimary;
        }

        if (! $listing->images()->where('is_primary', true)->exists()) {
            $listing->images()->orderBy('sort_order')->orderBy('id')->first()?->update(['is_primary' => true]);
        }
    }

    private function cloneImages(Listing $listing, int $sourceId, SystemOptions $options, ListingMediaService $mediaService, array &$storedFiles): void
    {
        $source = Listing::query()->where('user_id', $listing->user_id)->with('images')->find($sourceId);
        if (! $source) {
            return;
        }
        $disk = Storage::disk('public');
        foreach ($source->images->take($options->maxImageUploadCount()) as $sourceImage) {
            if ($sourceImage->media) {
                $listing->images()->create([
                    'media_id' => $sourceImage->media_id,
                    'path' => $sourceImage->displayPath(),
                    'thumbnail_path' => $sourceImage->displayPath(true),
                    'is_primary' => $sourceImage->is_primary,
                    'sort_order' => $sourceImage->sort_order,
                ]);

                continue;
            }
            $name = (string) Str::uuid();
            $extension = pathinfo($sourceImage->path, PATHINFO_EXTENSION) ?: 'webp';
            $path = 'listings/'.$listing->id.'/'.$name.'.'.$extension;
            $thumbnail = $sourceImage->thumbnail_path ? 'listings/'.$listing->id.'/thumbs/'.$name.'.'.(pathinfo($sourceImage->thumbnail_path, PATHINFO_EXTENSION) ?: 'webp') : null;
            if (! $disk->exists($sourceImage->path) || ! $disk->copy($sourceImage->path, $path)) {
                continue;
            }
            if ($thumbnail && $disk->exists($sourceImage->thumbnail_path)) {
                $disk->copy($sourceImage->thumbnail_path, $thumbnail);
            }
            $listing->images()->create(['path' => $path, 'thumbnail_path' => $thumbnail, 'is_primary' => $sourceImage->is_primary, 'sort_order' => $sourceImage->sort_order]);
            $storedFiles[] = [$path, $thumbnail];
        }
    }

    private function normalizeSearchTerm(string $term): string
    {
        return PersianSearch::normalize($term);
    }

    /**
     * Suggest only catalog attributes that have values among the public listings
     * matching the complete, order-independent search intent.
     *
     * @return array<int, array{id:int,name:string,slug:string,values:array<int,string>}>
     */
    private function searchFacets(?SearchIntent $intent, array $location, string $rawTerm): array
    {
        if (! $intent || $intent->modelIds === []) {
            return [];
        }

        $scope = LocationPreference::apply(Listing::query()->published(), $location);
        app(SearchIntentApplier::class)->apply($scope, $intent);

        $attributes = Attribute::query()
            ->where('is_active', true)
            ->where('is_filterable', true)
            ->whereHas('phoneModels', fn (Builder $models) => $models->whereIn('phone_models.id', $intent->modelIds))
            ->whereHas('listingValues', fn (Builder $values) => $values->whereIn('listing_id', (clone $scope)->select('listings.id')))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        // Numeric specifications other than storage need context. Showing a
        // bare battery percentage beside a model looks like another model number.
        $attributes = $attributes->filter(fn (Attribute $attribute): bool => ! in_array($attribute->type, [AttributeType::Integer, AttributeType::Decimal], true)
            || $attribute->slug === 'storage'
            || PersianSearch::hasAttributeContext($rawTerm, $attribute->name, $attribute->slug)
            || ($attribute->unit === '%' && str_contains($rawTerm, '%'))
        )->sortBy(fn (Attribute $attribute): int => match ($attribute->slug) {
            'storage' => 0,
            'color' => 1,
            'part_number' => 2,
            default => 3,
        })->take(12)->values();

        $selectedAttributeIds = array_map('intval', array_keys($intent->attributeFilters));

        return collect(app(ListingFilterOptionService::class)->payload($attributes, $scope))
            ->reject(fn (array $attribute): bool => in_array((int) $attribute['id'], $selectedAttributeIds, true))
            ->map(function (array $attribute): array {
                $values = collect($attribute['values'] ?? [])
                    ->map(fn ($value): string => trim((string) $value))
                    ->filter()
                    ->unique()
                    ->take(8)
                    ->values()
                    ->all();

                return [
                    'id' => (int) $attribute['id'],
                    'name' => (string) $attribute['name'],
                    'slug' => (string) $attribute['slug'],
                    'values' => $values,
                ];
            })
            ->filter(fn (array $attribute): bool => $attribute['values'] !== [])
            ->take(8)
            ->values()
            ->all();
    }

    /**
     * Explain which recognized catalog models provide the dynamic facets.
     *
     * @return array{label:string,count:int,models:array<int,string>}|null
     */
    private function searchFacetContext(?SearchIntent $intent): ?array
    {
        if (! $intent || $intent->modelIds === []) {
            return null;
        }

        $modelLabels = PhoneModel::query()
            ->where('is_active', true)
            ->whereIn('id', $intent->modelIds)
            ->get(['id', 'name', 'name_en'])
            ->map(fn (PhoneModel $model): string => (string) ($model->name_en ?: $model->name))
            ->filter()
            ->unique()
            ->values();

        if ($modelLabels->isEmpty()) {
            return null;
        }

        $visibleModels = $modelLabels->take(3)->all();
        $remainingCount = max(0, $modelLabels->count() - count($visibleModels));
        $label = implode('، ', $visibleModels);
        if ($remainingCount > 0) {
            $label .= ' و '.$remainingCount.' مدل دیگر';
        }

        return [
            'label' => $label,
            'count' => $modelLabels->count(),
            'models' => $visibleModels,
        ];
    }

    /**
     * Build a compact feature-first suggestion from public listings when the
     * query identifies catalog attributes but does not identify a model yet.
     *
     * @return array{summary:string,count:int,models:array<int,array<string,mixed>>}|null
     */
    private function featureSearchSuggestions(?SearchIntent $intent, array $location): ?array
    {
        if (! $intent || $intent->modelIds !== [] || $intent->attributeFilters === []) {
            return null;
        }

        $matchingListings = LocationPreference::apply(Listing::query()->published(), $location);
        app(SearchIntentApplier::class)->apply($matchingListings, $intent);

        $matchingCount = (int) (clone $matchingListings)->distinct()->count('listings.id');
        if ($matchingCount === 0) {
            return null;
        }

        $attributes = Attribute::query()
            ->where('is_active', true)
            ->whereIn('id', array_map('intval', array_keys($intent->attributeFilters)))
            ->orderBy('sort_order')
            ->get(['id', 'name', 'slug']);
        $summary = $attributes
            ->map(fn (Attribute $attribute): string => trim($attribute->name.' '.(string) ($intent->attributeFilters[$attribute->id] ?? '')))
            ->filter()
            ->implode('، ');

        $modelCounts = (clone $matchingListings)
            ->whereNotNull('listings.phone_model_id')
            ->select('listings.phone_model_id')
            ->selectRaw('COUNT(DISTINCT listings.id) as matching_listing_count')
            ->selectRaw('MAX(listings.published_at) as latest_listing_at')
            ->groupBy('listings.phone_model_id');

        $models = DB::query()
            ->fromSub($modelCounts, 'matching_models')
            ->join('phone_models', 'phone_models.id', '=', 'matching_models.phone_model_id')
            ->join('brands', 'brands.id', '=', 'phone_models.brand_id')
            ->where('phone_models.is_active', true)
            ->orderByDesc('matching_listing_count')
            ->orderByDesc('latest_listing_at')
            ->orderBy('phone_models.id')
            ->limit(5)
            ->get([
                'phone_models.id',
                'phone_models.name',
                'phone_models.name_fa',
                'phone_models.name_en',
                'brands.name as brand_name',
                'matching_models.matching_listing_count as count',
            ])
            ->map(fn ($model): array => [
                'id' => (int) $model->id,
                'label' => (string) ($model->name_fa ?: $model->name),
                'search_term' => (string) ($model->name_en ?: $model->name),
                'secondary' => (string) ($model->name_en ?: ''),
                'brand' => (string) $model->brand_name,
                'count' => (int) $model->count,
            ])
            ->all();

        return [
            'summary' => $summary,
            'count' => $matchingCount,
            'models' => $models,
        ];
    }

    /** @return array<int, string> */
    private function searchLikes(string $term): array
    {
        return collect(app(SearchQueryExpander::class)->expand($term))
            ->flatMap(fn (string $expanded): array => PersianSearch::catalogLikes($expanded))
            ->unique()
            ->values()
            ->all();
    }

    private function applyVisibleListingScope(Builder $query, array $location): Builder
    {
        return LocationPreference::apply($query->published(), $location);
    }

    private function whereAnyLike(Builder $query, array $columns, array $likes): Builder
    {
        return $query->where(function (Builder $query) use ($columns, $likes) {
            foreach ($columns as $column) {
                $wrappedColumn = $query->getQuery()->getGrammar()->wrap($query->getModel()->qualifyColumn($column));
                $compactColumn = "REPLACE(REPLACE(REPLACE(REPLACE({$wrappedColumn}, ' ', ''), '-', ''), '_', ''), '‌', '')";

                // Keep the many Persian spelling variants in bounded groups so
                // the database can parse the expression without losing variants.
                foreach (array_chunk($likes, 32) as $group) {
                    $query->orWhere(function (Builder $variants) use ($column, $compactColumn, $group): void {
                        foreach ($group as $like) {
                            $variants->orWhere($column, 'like', $like);
                            $variants->orWhereRaw("{$compactColumn} LIKE ?", [PersianSearch::compactLike($like)]);
                        }
                    });
                }
            }
        });
    }

    private function attributePayload($attributes, ?int $phoneModelId = null): array
    {
        return collect($attributes)->map(fn (Attribute $attribute) => [
            'id' => $attribute->id,
            'name' => $attribute->name,
            'slug' => $attribute->slug,
            'type' => $attribute->type->value,
            'unit' => $attribute->unit,
            'options' => $attribute->optionsForModel($phoneModelId),
            'option_labels' => $attribute->option_labels ?? [],
            'is_required' => (bool) ($attribute->pivot->is_required ?? false),
        ])->values()->all();
    }
}
