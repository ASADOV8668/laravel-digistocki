<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SellerStore;
use App\Services\PriceLists\PriceListImportService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;

class PriceListImportTestController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeArea($request);
        abort_unless((bool) config('price_lists.enabled', true), 404);

        $stores = SellerStore::query()
            ->with(['user', 'listingImportParser'])
            ->where('is_enabled', true)
            ->where('is_admin_disabled', false)
            ->where('approval_status', 'approved')
            ->whereHas('listingImportParser', fn ($query) => $query->where('is_active', true))
            ->orderBy('name')
            ->get();

        return view('admin.price-lists.test', ['stores' => $stores, 'result' => null, 'selectedStoreId' => null]);
    }

    public function analyze(Request $request, PriceListImportService $import): View
    {
        $this->authorizeArea($request);
        abort_unless((bool) config('price_lists.enabled', true), 404);

        $validated = $request->validate([
            'store_id' => ['required', 'integer', 'exists:seller_stores,id'],
            'title' => ['nullable', 'string', 'max:160'],
            'text' => ['required', 'string', 'min:1', 'max:'.(int) config('price_lists.max_text_length', 40000)],
        ]);

        $store = SellerStore::query()->with(['user', 'listingImportParser'])
            ->whereKey($validated['store_id'])
            ->where('is_enabled', true)
            ->where('is_admin_disabled', false)
            ->where('approval_status', 'approved')
            ->firstOrFail();

        if (! $store->isPubliclyEnabled()) {
            throw ValidationException::withMessages(['store_id' => 'این فروشگاه در حال حاضر برای انتشار لیست قیمت فعال نیست.']);
        }

        $result = $import->analyze($store->user, $store, $validated['text'], $validated['title'] ?? null);
        $stores = SellerStore::query()->with(['user', 'listingImportParser'])
            ->where('is_enabled', true)
            ->where('is_admin_disabled', false)
            ->where('approval_status', 'approved')
            ->whereHas('listingImportParser', fn ($query) => $query->where('is_active', true))
            ->orderBy('name')
            ->get();

        return view('admin.price-lists.test', [
            'stores' => $stores,
            'result' => $result,
            'selectedStoreId' => (int) $store->id,
            'sourceText' => $validated['text'],
            'sourceTitle' => $validated['title'] ?? '',
            'store' => $store,
        ]);
    }

    private function authorizeArea(Request $request): void
    {
        abort_unless($request->user()?->canAccessAdminArea('listing-imports'), 403);
    }
}
