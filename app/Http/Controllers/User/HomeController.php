<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Listing;
use App\Models\SellerStore;
use App\Services\SystemOptions;
use App\Support\LocationPreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Sadegh19b\LaravelIranCities\Models\City;
use Sadegh19b\LaravelIranCities\Models\Province;

class HomeController extends Controller
{
    public function index(Request $request, SystemOptions $options): View|JsonResponse
    {
        $locationPreference = LocationPreference::viewPayload($request);
        $location = LocationPreference::resolve($request);
        $latestListings = $this->locationQuery(Listing::query()->published(), $location)
            ->with(['brand', 'phoneModel', 'province', 'city', 'primaryImage', 'attributeValues.attribute', 'user.storefront'])
            ->withViewerFavorite(auth()->id())
            ->latest('published_at')
            ->paginate($options->homeListingsPerPage())
            ->withQueryString();

        $paginationMode = $options->listingsPaginationType();

        if ($request->expectsJson()) {
            $view = $request->boolean('infinite')
                ? 'home.partials.latest-cards'
                : 'home.partials.latest-listings';

            return response()->json([
                'html' => view($view, compact('latestListings', 'paginationMode'))->render(),
                'next_page_url' => $latestListings->nextPageUrl(),
                'has_more' => $latestListings->hasMorePages(),
            ]);
        }

        return view('welcome', [
            'latestListings' => $latestListings,
            'paginationMode' => $paginationMode,
            'priceDrops' => $this->locationQuery(Listing::query()->published(), $location)->where('price_on_request', false)
                ->whereColumn('price', '<', 'previous_price')->where('price_changed_at', '>=', now()->subDays(7))
                ->latest('price_changed_at')->limit(4)->get(),
            'recentPriceUpdates' => $this->locationQuery(Listing::query()->published(), $location)->where('price_on_request', false)
                ->where('price_changed_at', '>=', now()->subDays(7))
                ->where(fn ($query) => $query->whereNull('previous_price')->orWhereColumn('price', '>=', 'previous_price'))
                ->latest('price_changed_at')->limit(4)->get(),
            'activeStores' => SellerStore::query()->where('approval_status', 'approved')->where('is_enabled', true)
                ->where('is_admin_disabled', false)->whereHas('user.listings', fn (Builder $query) => $this->locationQuery($query->published(), $location))
                ->latest('updated_at')->limit(4)->get(),
            'provinces' => Province::query()->orderBy('name')->get(['id', 'name']),
            'popularCities' => $this->popularCities(),
            'locationPreference' => $locationPreference,
            'popularBrands' => Brand::query()
                ->where('is_active', true)
                ->whereIn('name_en', ['Apple', 'Samsung', 'Xiaomi'])
                ->get()
                ->sortBy(fn (Brand $brand): int => array_search($brand->name_en, ['Apple', 'Samsung', 'Xiaomi'], true))
                ->values(),
        ]);
    }

    private function locationQuery(Builder $query, array $location): Builder
    {
        return LocationPreference::apply($query, $location);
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
}
