<?php

namespace App\Http\Controllers\User;

use App\Contracts\SearchEngine;
use App\Enums\AttributeType;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateStorefrontRequest;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Listing;
use App\Models\ListingAttributeValue;
use App\Models\PhoneModel;
use App\Models\SellerStore;
use App\Models\StoreTermsAcceptance;
use App\Models\StoreTermsVersion;
use App\Models\User;
use App\Notifications\PendingStorefrontNotification;
use App\Services\ImageService;
use App\Services\ListingFilterOptionService;
use App\Services\SearchIntentApplier;
use App\Services\SearchQueryExpander;
use App\Services\SearchSuggestionRanker;
use App\Services\SystemOptions;
use App\Support\LocationPreference;
use App\Support\PersianDate;
use App\Support\PersianSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Sadegh19b\LaravelIranCities\Models\City;
use Sadegh19b\LaravelIranCities\Models\Province;

class StorefrontController extends Controller
{
    public function index(Request $request): View
    {
        $sort = in_array($request->input('sort'), ['oldest', 'newest', 'top_sales', 'low_sales'], true)
            ? $request->input('sort')
            : 'alphabetical';
        $location = LocationPreference::resolve($request);
        $cityIds = collect($location['city_ids']);
        $searchLikes = $this->searchLikes((string) $request->input('q'));

        $storesQuery = SellerStore::query()
            ->with(['province', 'city'])
            ->where('approval_status', 'approved')
            ->where('is_enabled', true)
            ->where('is_admin_disabled', false)
            ->when($location['province_id'], fn (Builder $query, int $provinceId) => $query->where('province_id', $provinceId))
            ->when($cityIds->isNotEmpty(), fn (Builder $query) => $query->whereIn('city_id', $cityIds->all()))
            ->when($searchLikes !== [], function (Builder $query) use ($searchLikes): void {
                $query->where(function (Builder $storeQuery) use ($searchLikes): void {
                    foreach ($searchLikes as $like) {
                        $storeQuery->orWhere('name', 'like', $like)
                            ->orWhere('slug', 'like', $like)
                            ->orWhere('legacy_slug', 'like', $like);
                    }
                });
            })
            ->select('seller_stores.*')
            ->selectSub(
                Listing::query()->selectRaw('COUNT(*)')
                    ->whereColumn('listings.user_id', 'seller_stores.user_id')
                    ->where('listings.status', 'sold'),
                'sales_count',
            );

        match ($sort) {
            'oldest' => $storesQuery->orderBy('created_at')->orderBy('id'),
            'newest' => $storesQuery->orderByDesc('created_at')->orderByDesc('id'),
            'top_sales' => $storesQuery->orderByDesc('sales_count')->orderBy('name')->orderBy('id'),
            'low_sales' => $storesQuery->orderBy('sales_count')->orderBy('name')->orderBy('id'),
            default => $storesQuery->orderBy('name')->orderBy('id'),
        };

        $stores = $storesQuery->paginate(18)->appends($request->query());

        return view('storefront.index', [
            'stores' => $stores,
            'provinces' => Province::query()->orderBy('name')->get(['id', 'name']),
            'popularCities' => $this->popularCities(),
            'locationPreference' => LocationPreference::viewPayload($request),
            'sort' => $sort,
        ]);
    }

    public function directorySuggestions(Request $request): JsonResponse
    {
        $rawTerm = (string) $request->input('q');
        $likes = $this->searchLikes($rawTerm);
        $correction = PersianSearch::correction($rawTerm);
        if ($likes === []) {
            return response()->json(['correction' => $correction, 'suggestions' => []]);
        }

        $stores = SellerStore::query()
            ->where('approval_status', 'approved')
            ->where('is_enabled', true)
            ->where('is_admin_disabled', false)
            ->where(function (Builder $query) use ($likes): void {
                foreach ($likes as $like) {
                    $query->orWhere('name', 'like', $like)
                        ->orWhere('slug', 'like', $like)
                        ->orWhere('legacy_slug', 'like', $like);
                }
            })
            ->with(['province', 'city'])
            ->orderByRaw('CASE WHEN sort_order > 0 THEN 0 ELSE 1 END')
            ->orderByRaw('CASE WHEN sort_order > 0 THEN sort_order ELSE 0 END')
            ->orderBy('name')
            ->limit(8)
            ->get();

        return response()->json([
            'correction' => $correction,
            'suggestions' => $stores->map(fn (SellerStore $store): array => [
                'id' => $store->id,
                'label' => $store->name,
                'secondary' => $store->slug,
                'type' => 'store',
                'url' => route('storefront.show', ['sellerStore' => $store->slug]),
            ])->values(),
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

    public function show(Request $request, SellerStore $sellerStore, ListingFilterOptionService $filterOptions): View|JsonResponse
    {
        $sellerStore->load(['user', 'province', 'city']);

        if (! $sellerStore->isPubliclyEnabled()) {
            return view('storefront.disabled', ['store' => $sellerStore]);
        }

        $activeOnly = $request->input('active_only', '1') !== '0';
        $storeScope = $this->storeListingQuery($sellerStore, $activeOnly);
        $storeBrands = Brand::query()
            ->where('is_active', true)
            ->whereIn('id', (clone $storeScope)->select('brand_id'))
            ->orderBy('name')
            ->get(['id', 'name', 'name_en']);
        $storeModels = PhoneModel::query()
            ->where('is_active', true)
            ->with('brand')
            ->whereIn('id', (clone $storeScope)->select('phone_model_id'))
            ->orderBy('name_fa')
            ->get();

        $selectedBrand = $storeBrands->firstWhere('id', $request->integer('brand_id'));
        $selectedBrandId = $selectedBrand?->id;
        $selectedModel = $storeModels->firstWhere('id', $request->integer('phone_model_id'));
        if ($selectedModel && $selectedBrandId && $selectedModel->brand_id !== $selectedBrandId) {
            $selectedModel = null;
        }
        if ($selectedModel && ! $selectedBrandId) {
            $selectedBrandId = $selectedModel->brand_id;
            $selectedBrand = $storeBrands->firstWhere('id', $selectedBrandId);
        }

        $attributeScope = (clone $storeScope)->when(
            $selectedModel,
            fn (Builder $query) => $query->where('phone_model_id', $selectedModel->id),
        );
        $attributeIds = ListingAttributeValue::query()
            ->whereIn('listing_id', $attributeScope->select('id'))
            ->whereHas('attribute', fn (Builder $query) => $query->where('is_active', true)->where('is_filterable', true))
            ->distinct()
            ->pluck('attribute_id');
        $filterAttributes = Attribute::query()
            ->whereIn('id', $attributeIds)
            ->where('is_active', true)
            ->where('is_filterable', true)
            ->with('optionRestrictions')
            ->orderBy('sort_order')
            ->get();

        $search = trim((string) $request->input('q'));
        $searchIntent = app(SearchEngine::class)->interpret($search);
        $searchLikes = $searchIntent === null ? $this->searchLikes($search) : [];
        $query = (clone $storeScope)
            ->when($selectedBrandId, fn (Builder $query) => $query->where('brand_id', $selectedBrandId))
            ->when($selectedModel, fn (Builder $query) => $query->where('phone_model_id', $selectedModel->id))
            ->when($searchLikes !== [], function (Builder $query) use ($searchLikes): void {
                $query->where(function (Builder $listingQuery) use ($searchLikes): void {
                    foreach ($searchLikes as $like) {
                        $listingQuery->orWhere('title', 'like', $like)
                            ->orWhereHas('brand', fn (Builder $brand) => $brand->where('name', 'like', $like)->orWhere('name_en', 'like', $like))
                            ->orWhereHas('phoneModel', fn (Builder $model) => $model->where('name', 'like', $like)->orWhere('name_fa', 'like', $like)->orWhere('name_en', 'like', $like));
                    }
                });
            })
            ->when($request->filled('min_price'), fn (Builder $query) => $query->where('price', '>=', $request->integer('min_price')))
            ->when($request->filled('max_price'), fn (Builder $query) => $query->where('price', '<=', $request->integer('max_price')));

        if ($searchIntent !== null) {
            app(SearchIntentApplier::class)->apply($query, $searchIntent);
        }
        $this->applyAttributeFilters($query, $request, $filterAttributes->keyBy('id'));
        $sort = in_array($request->input('sort'), ['newest', 'price_asc', 'price_desc', 'views'], true) ? $request->input('sort') : 'newest';
        $query->orderByRaw('CASE WHEN is_user_disabled = 0 THEN 0 ELSE 1 END');
        match ($sort) {
            'price_asc' => $query->orderByRaw('price IS NULL')->orderBy('price')->latest('published_at'),
            'price_desc' => $query->orderByRaw('price IS NULL')->orderByDesc('price')->latest('published_at'),
            'views' => $query->orderByDesc('views_count')->latest('published_at'),
            default => $query->latest('published_at'),
        };

        $pricedScope = (clone $storeScope)->whereNotNull('price')->where('price_on_request', false);
        $hasPricedListings = (clone $pricedScope)->exists();
        $priceFloor = $hasPricedListings ? (int) (clone $pricedScope)->min('price') : 0;
        $rawPriceCeiling = $hasPricedListings ? (int) (clone $pricedScope)->max('price') : 0;
        $hasPriceRange = $rawPriceCeiling > $priceFloor;
        $priceCeiling = $rawPriceCeiling;
        if ($hasPricedListings) {
            $priceCeiling = max(1000000, (int) (ceil($priceCeiling / 1000000) * 1000000));
            $priceCeiling = max($priceCeiling, $request->integer('max_price'));
        }

        $activeFilters = $this->activeFilters($request, $sellerStore, $searchLikes, $selectedBrand, $selectedModel, $sort);
        $options = app(SystemOptions::class);
        $paginationMode = $options->listingsPaginationType();
        $listings = $query
            ->with(['brand', 'phoneModel', 'province', 'city', 'primaryImage', 'images.media', 'videos.media', 'attributeValues.attribute', 'user.storefront'])
            ->withViewerFavorite($request->user()?->id)
            ->paginate($options->storefrontListingsPerPage())
            ->withQueryString();

        if ($request->expectsJson()) {
            return response()->json([
                'html' => view(
                    $request->boolean('infinite') ? 'listings.partials.cards' : 'storefront.partials.results',
                    $request->boolean('infinite')
                        ? compact('listings')
                        : ['listings' => $listings, 'sort' => $sort, 'activeFilters' => $activeFilters, 'store' => $sellerStore, 'paginationMode' => $paginationMode],
                )->render(),
                'next_page_url' => $listings->nextPageUrl(),
                'has_more' => $listings->hasMorePages(),
            ]);
        }

        return view('storefront.show', [
            'store' => $sellerStore,
            'listings' => $listings,
            'brands' => $storeBrands,
            'storeModels' => $storeModels,
            'selectedModel' => $selectedModel,
            'filterAttributesPayload' => $filterOptions->payload(
                $filterAttributes,
                $attributeScope,
                (array) $request->input('filters', []),
                true,
                null,
            ),
            'sort' => $sort,
            'activeFilters' => $activeFilters,
            'priceFloor' => $priceFloor,
            'priceCeiling' => $priceCeiling,
            'hasPricedListings' => $hasPricedListings,
            'hasPriceRange' => $hasPriceRange,
            'paginationMode' => $paginationMode,
            'activeOnly' => $activeOnly,
        ]);
    }

    public function searchSuggestions(Request $request, SellerStore $sellerStore, SearchSuggestionRanker $ranker): JsonResponse
    {
        abort_unless($sellerStore->isPubliclyEnabled(), 404);
        $rawTerm = trim((string) $request->input('q'));
        $likes = $this->searchLikes($rawTerm);
        $correction = PersianSearch::correction($rawTerm);
        if ($likes === []) {
            return response()->json(['correction' => $correction, 'brands' => [], 'models' => []]);
        }

        $activeOnly = $request->input('active_only', '1') !== '0';
        $scope = $this->storeListingQuery($sellerStore, $activeOnly);
        $brands = Brand::query()
            ->where('is_active', true)
            ->whereIn('id', (clone $scope)->select('brand_id'))
            ->where(function (Builder $query) use ($likes): void {
                foreach ($likes as $like) {
                    $query->orWhere('name', 'like', $like)->orWhere('name_en', 'like', $like);
                }
            })
            ->withCount(['listings as listing_count' => fn (Builder $listing) => $this->applyStoreListingScope($listing, $sellerStore, $activeOnly)])
            ->withSum(['listings as popularity_views' => fn (Builder $listing) => $this->applyStoreListingScope($listing, $sellerStore, $activeOnly)], 'views_count')
            ->withMax(['listings as latest_listing_at' => fn (Builder $listing) => $this->applyStoreListingScope($listing, $sellerStore, $activeOnly)], 'published_at')
            ->limit(50)->get();
        $models = PhoneModel::query()
            ->where('is_active', true)->with('brand')
            ->whereIn('id', (clone $scope)->select('phone_model_id'))
            ->where(function (Builder $query) use ($likes): void {
                foreach ($likes as $like) {
                    $query->orWhere('name', 'like', $like)->orWhere('name_fa', 'like', $like)->orWhere('name_en', 'like', $like);
                }
            })
            ->withCount(['listings as listing_count' => fn (Builder $listing) => $this->applyStoreListingScope($listing, $sellerStore, $activeOnly)])
            ->withSum(['listings as popularity_views' => fn (Builder $listing) => $this->applyStoreListingScope($listing, $sellerStore, $activeOnly)], 'views_count')
            ->withMax(['listings as latest_listing_at' => fn (Builder $listing) => $this->applyStoreListingScope($listing, $sellerStore, $activeOnly)], 'published_at')
            ->limit(50)->get();

        $brandSuggestions = $ranker->rank($brands->map(fn (Brand $brand) => [
            'id' => $brand->id,
            'label' => $brand->name,
            'secondary' => $brand->name_en,
            'type' => 'brand',
            'count' => (int) $brand->listing_count,
            'popularity_views' => (int) ($brand->popularity_views ?? 0),
            'latest_listing_at' => $brand->latest_listing_at,
            'is_active' => (bool) $brand->is_active,
        ]), $rawTerm)->take(6)->values();
        $modelSuggestions = $ranker->rank($models->map(fn (PhoneModel $model) => [
            'id' => $model->id,
            'brand_id' => $model->brand_id,
            'label' => $model->name_fa ?: $model->name,
            'secondary' => $model->name_en ?: $model->name,
            'brand' => $model->brand?->name,
            'type' => 'model',
            'count' => (int) $model->listing_count,
            'popularity_views' => (int) ($model->popularity_views ?? 0),
            'latest_listing_at' => $model->latest_listing_at,
            'is_active' => (bool) $model->is_active,
        ]), $rawTerm)->take(12)->values();

        return response()->json([
            'correction' => $correction,
            'brands' => $brandSuggestions,
            'models' => $modelSuggestions,
        ]);
    }

    public function models(Request $request, SellerStore $sellerStore): JsonResponse
    {
        abort_unless($sellerStore->isPubliclyEnabled(), 404);
        $likes = $this->searchLikes((string) $request->input('q'));
        $activeOnly = $request->input('active_only', '1') !== '0';
        $models = PhoneModel::query()
            ->where('is_active', true)->with('brand')
            ->whereIn('id', $this->storeListingQuery($sellerStore, $activeOnly)->select('phone_model_id'))
            ->when($request->integer('brand_id'), fn (Builder $query, int $brandId) => $query->where('brand_id', $brandId))
            ->when($likes !== [], function (Builder $query) use ($likes): void {
                $query->where(function (Builder $query) use ($likes): void {
                    foreach ($likes as $like) {
                        $query->orWhere('name', 'like', $like)->orWhere('name_fa', 'like', $like)->orWhere('name_en', 'like', $like);
                    }
                });
            })
            ->orderBy('name_fa')->get();

        return response()->json($models->map(fn (PhoneModel $model) => [
            'id' => $model->id, 'brand_id' => $model->brand_id,
            'label' => $model->name_fa ?: $model->name, 'secondary' => $model->name_en ?: $model->name,
            'brand' => $model->brand?->name,
        ])->values());
    }

    public function modelAttributes(Request $request, SellerStore $sellerStore, PhoneModel $phoneModel, ListingFilterOptionService $filterOptions): JsonResponse
    {
        abort_unless($sellerStore->isPubliclyEnabled(), 404);
        $activeOnly = $request->input('active_only', '1') !== '0';
        $attributeIds = ListingAttributeValue::query()
            ->whereIn('listing_id', $this->storeListingQuery($sellerStore, $activeOnly)->where('phone_model_id', $phoneModel->id)->select('id'))
            ->distinct()->pluck('attribute_id');
        $attributes = Attribute::query()->whereIn('id', $attributeIds)->where('is_active', true)
            ->with('optionRestrictions')
            ->when(! $request->boolean('all'), fn (Builder $query) => $query->where('is_filterable', true))
            ->orderBy('sort_order')->get();

        $scope = $this->storeListingQuery($sellerStore, $activeOnly)->where('phone_model_id', $phoneModel->id);

        return response()->json($filterOptions->payload(
            $attributes,
            $scope,
            (array) $request->input('filters', []),
            ! $request->boolean('all'),
            $request->boolean('all') ? $phoneModel->id : null,
        ));
    }

    private function searchLikes(string $term): array
    {
        return collect(app(SearchQueryExpander::class)->expand($term))
            ->flatMap(fn (string $expanded): array => PersianSearch::catalogLikes($expanded))
            ->unique()
            ->values()
            ->all();
    }

    private function storeListingQuery(SellerStore $store, bool $activeOnly = true): Builder
    {
        return $this->applyStoreListingScope(Listing::query(), $store, $activeOnly);
    }

    private function applyStoreListingScope(Builder $query, SellerStore $store, bool $activeOnly = true): Builder
    {
        return $query
            ->approved()
            ->where('user_id', $store->user_id)
            ->where(function (Builder $query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->when($activeOnly, fn (Builder $query) => $query->where('is_user_disabled', false));
    }

    private function attributePayload($attributes, ?int $phoneModelId = null): array
    {
        return $attributes->map(fn (Attribute $attribute) => [
            'id' => $attribute->id, 'name' => $attribute->name, 'slug' => $attribute->slug,
            'type' => $attribute->type->value, 'unit' => $attribute->unit, 'options' => $attribute->optionsForModel($phoneModelId), 'option_labels' => $attribute->option_labels ?? [],
        ])->values()->all();
    }

    private function applyAttributeFilters(Builder $query, Request $request, $filterAttributesById): void
    {
        foreach ((array) $request->input('filters', []) as $attributeId => $value) {
            $attribute = $filterAttributesById->get((int) $attributeId);
            $values = array_values(array_filter((array) $value, fn ($item) => $item !== null && $item !== ''));
            if (! $attribute || $values === []) {
                continue;
            }
            $query->whereHas('attributeValues', function (Builder $query) use ($attribute, $values): void {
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
    }

    private function activeFilters(Request $request, SellerStore $store, array $searchLikes, ?Brand $brand, ?PhoneModel $model, string $sort): array
    {
        $without = fn (array $keys): string => route('storefront.show', ['sellerStore' => $store->slug]).(empty(Arr::except($request->query(), $keys)) ? '' : '?'.http_build_query(Arr::except($request->query(), $keys)));
        $filters = [];
        if ($searchLikes !== []) {
            $filters[] = ['label' => 'جستجو: '.trim((string) $request->input('q')), 'url' => $without(['q'])];
        }
        if ($brand) {
            $filters[] = ['label' => 'برند: '.$brand->name, 'url' => $without(['brand_id'])];
        }
        if ($model) {
            $filters[] = ['label' => 'مدل: '.($model->name_fa ?: $model->name), 'url' => $without(['phone_model_id', 'filters'])];
        }
        if ($request->filled('min_price')) {
            $filters[] = ['label' => 'حداقل: '.number_format((int) $request->input('min_price')), 'url' => $without(['min_price'])];
        }
        if ($request->filled('max_price')) {
            $filters[] = ['label' => 'حداکثر: '.number_format((int) $request->input('max_price')), 'url' => $without(['max_price'])];
        }
        $filterCount = collect((array) $request->input('filters'))->filter(fn ($value) => collect((array) $value)->contains(fn ($item) => $item !== null && $item !== ''))->count();
        if ($filterCount > 0) {
            $filters[] = ['label' => 'ویژگی‌ها: '.$filterCount.' مورد', 'url' => $without(['filters'])];
        }
        if ($sort !== 'newest') {
            $filters[] = ['label' => 'مرتب‌سازی: '.(['price_asc' => 'ارزان‌ترین', 'price_desc' => 'گران‌ترین', 'views' => 'پربازدیدترین'][$sort] ?? $sort), 'url' => $without(['sort'])];
        }

        return $filters;
    }

    public function edit(Request $request, SystemOptions $options): View
    {
        return view('storefront.edit', [
            'store' => $request->user()->storefront,
            'provinces' => Province::query()->orderBy('name')->get(['id', 'name', 'latitude', 'longitude']),
            'maxImageUploadMb' => $options->maxImageUploadMb(),
            'storeTerms' => StoreTermsVersion::current(),
        ]);
    }

    public function update(UpdateStorefrontRequest $request, ImageService $imageService): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $store = $user->storefront;
        $requiresAdminReview = ! $store || $store->isRejected();
        $validated = $request->validated();
        $logoPath = $store?->logo_path;
        $businessLicensePath = $store?->business_license_path;
        $exteriorImagePath = $store?->exterior_image_path;

        $logoFile = $request->file('logo_camera') ?: $request->file('logo');
        if ($logoFile) {
            $logoPath = $imageService->store($logoFile, 'stores', false)['path'];
            if ($store?->logo_path) {
                Storage::disk('public')->delete($store->logo_path);
            }
        } elseif ($store?->logo_path && $request->boolean('remove_logo')) {
            Storage::disk('public')->delete($store->logo_path);
            $logoPath = null;
        }

        $businessLicenseFile = $request->file('business_license_camera') ?: $request->file('business_license');
        if ($businessLicenseFile) {
            $businessLicensePath = $imageService->store($businessLicenseFile, 'business-licenses', false)['path'];
            if ($store?->business_license_path) {
                Storage::disk('public')->delete($store->business_license_path);
            }
        } elseif ($store?->business_license_path && $request->boolean('remove_business_license')) {
            Storage::disk('public')->delete($store->business_license_path);
            $businessLicensePath = null;
        }

        $exteriorImageFile = $request->file('exterior_image_camera') ?: $request->file('exterior_image');
        if ($exteriorImageFile) {
            $exteriorImagePath = $imageService->store($exteriorImageFile, 'store-exteriors', false)['path'];
            if ($store?->exterior_image_path) {
                Storage::disk('public')->delete($store->exterior_image_path);
            }
        } elseif ($store?->exterior_image_path && $request->boolean('remove_exterior_image')) {
            Storage::disk('public')->delete($store->exterior_image_path);
            $exteriorImagePath = null;
        }

        $approvalStatus = $store?->approval_status;
        if (! $store || $store->isRejected()) {
            $approvalStatus = 'pending';
        }

        $payload = [
            'name' => $validated['name'],
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'national_id' => $validated['national_id'],
            'approval_status' => $approvalStatus ?? 'pending',
            'is_enabled' => $approvalStatus === 'approved' && ! $store?->is_admin_disabled && $request->boolean('store_enabled'),
            'province_id' => $validated['province_id'],
            'city_id' => $validated['city_id'],
            'logo_path' => $logoPath,
            'exterior_image_path' => $exteriorImagePath,
            'address' => $validated['address'],
            'latitude' => $request->boolean('remove_location') ? null : ($validated['latitude'] ?? $store?->latitude),
            'longitude' => $request->boolean('remove_location') ? null : ($validated['longitude'] ?? $store?->longitude),
            'contact_phone' => $validated['contact_phone'],
            'business_license_number' => $validated['business_license_number'],
            'business_license_expires_at' => PersianDate::parseDate($validated['business_license_expires_at'])?->toDateString(),
            'business_license_path' => $businessLicensePath,
            'instagram_url' => $validated['instagram_url'] ?? null,
            'telegram_url' => $validated['telegram_url'] ?? null,
            'telegram_channel' => $request->exists('telegram_channel') ? ($validated['telegram_channel'] ?? null) : $store?->telegram_channel,
            'whatsapp_url' => $validated['whatsapp_url'] ?? null,
            'bale_url' => $validated['bale_url'] ?? null,
            'rubika_url' => $validated['rubika_url'] ?? null,
            'website_url' => $validated['website_url'] ?? null,
            'application_submitted_at' => $store?->application_submitted_at ?? now(),
            'rejection_reason' => $approvalStatus === 'pending' ? null : $store?->rejection_reason,
        ];

        DB::transaction(function () use ($user, &$store, $payload, $validated): void {
            $needsAcceptance = ! $store || $store->isRejected();
            if (! $store) {
                $payload['slug'] = $validated['slug'];
                $store = $user->storefront()->create($payload);
            } else {
                if ($store->isRejected()) {
                    $payload['application_submitted_at'] = now();
                    $payload['slug'] = $validated['slug'];
                    $payload['requested_slug'] = null;
                }
                $store->update($payload);
            }
            if ($needsAcceptance) {
                StoreTermsAcceptance::firstOrCreate(
                    ['user_id' => $user->id, 'store_terms_version_id' => $validated['terms_version_id']],
                    ['accepted_at' => now()],
                );
            }
        });

        $user->forceFill([
            'name' => trim($validated['first_name'].' '.$validated['last_name']),
            'national_id' => $validated['national_id'],
        ])->save();

        if ($requiresAdminReview) {
            User::query()->where('role', 'admin')->get()->each(
                fn (User $admin) => $admin->notify(new PendingStorefrontNotification($store)),
            );
        }

        $status = $store->isApproved() ? 'اطلاعات فروشگاه شما ذخیره شد.' : 'درخواست فروشگاه شما ثبت شد و پس از بررسی مدیریت اعلام نتیجه خواهد شد.';
        if ($request->expectsJson()) {
            $request->session()->flash('status', $status);

            return response()->json(['redirect' => route('storefront.edit')]);
        }

        return back()->with('status', $status);
    }
}
