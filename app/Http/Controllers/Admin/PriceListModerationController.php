<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PriceList;
use App\Models\PriceListReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Sadegh19b\LaravelIranCities\Models\City;

class PriceListModerationController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeArea($request);
        abort_unless((bool) config('price_lists.enabled', true), 404);
        $filters = $request->validate([
            'status' => ['nullable', 'in:published,hidden,all'],
            'city' => ['nullable', 'integer', 'exists:cities,id'],
            'store' => ['nullable', 'string', 'max:120'],
        ]);
        $status = $filters['status'] ?? 'all';
        $lists = PriceList::query()->with(['seller', 'store.city', 'items', 'reports'])
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when(isset($filters['city']), fn ($query) => $query->where('city_id', (int) $filters['city']))
            ->when(trim((string) ($filters['store'] ?? '')) !== '', fn ($query) => $query->whereHas('store', fn ($store) => $store->where('name', 'like', '%'.addcslashes(trim($filters['store']), '%_\\').'%')))
            ->latest('published_at')->paginate(30)->withQueryString();
        $cities = City::query()->whereIn('id', PriceList::query()->whereNotNull('city_id')->select('city_id'))->orderBy('name')->get(['id', 'name']);

        return view('admin.price-lists.index', compact('lists', 'status', 'cities', 'filters'));
    }

    public function toggle(Request $request, PriceList $priceList): RedirectResponse
    {
        $this->authorizeArea($request);
        $action = $request->validate(['action' => ['required', 'in:hide,restore']])['action'];
        $priceList->update([
            'status' => $action === 'hide' ? 'hidden' : 'published',
            'edited_at' => now('UTC'),
        ]);
        PriceListReport::query()->where('price_list_id', $priceList->id)->where('status', 'open')->update([
            'status' => 'reviewed', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now('UTC'),
        ]);

        return back()->with('status', $action === 'hide' ? 'لیست از نمایش عمومی پنهان شد.' : 'لیست دوباره قابل مشاهده شد.');
    }

    private function authorizeArea(Request $request): void
    {
        abort_unless($request->user()?->canAccessAdminArea('listing-imports'), 403);
    }
}
