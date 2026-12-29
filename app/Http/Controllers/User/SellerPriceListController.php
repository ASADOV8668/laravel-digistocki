<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyzePriceListRequest;
use App\Http\Requests\PublishPriceListRequest;
use App\Models\PriceList;
use App\Models\PhoneModel;
use App\Models\SellerStore;
use App\Services\PriceLists\PriceListImportService;
use App\Services\PriceLists\PriceListPublishingService;
use App\Services\PriceLists\PriceListQuotaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SellerPriceListController extends Controller
{
    public function create(Request $request, PriceListQuotaService $quota): View
    {
        $this->ensureEnabled();
        $this->authorize('create', PriceList::class);
        $store = $request->user()->storefront()->with('city', 'listingImportParser')->firstOrFail();
        $snapshot = null;
        $preview = null;
        $token = $request->query('preview');
        if (is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token) === 1) {
            $preview = $request->session()->get('price_lists.preview.'.$token);
            abort_unless(is_array($preview)
                && (int) ($preview['actor_id'] ?? 0) === $request->user()->id
                && (int) ($preview['store_id'] ?? 0) === $store->id, 404);
            $snapshot = $quota->snapshot($request->user());
        }
        $history = PriceList::query()->where('seller_id', $request->user()->id)
            ->with('store.city')->latest('published_at')->limit(20)->get();
        $catalogModels = PhoneModel::query()->with('brand')->where('is_active', true)
            ->orderBy('brand_id')->orderBy('name_en')->get(['id', 'brand_id', 'name', 'name_fa', 'name_en']);
        $quotaSnapshot = $snapshot ?? $quota->snapshot($request->user());

        return view('seller.price-lists.create', compact('store', 'preview', 'token', 'history', 'quotaSnapshot', 'catalogModels'));
    }

    public function analyze(AnalyzePriceListRequest $request, PriceListImportService $import): RedirectResponse
    {
        $this->ensureEnabled();
        $this->authorize('create', PriceList::class);
        $seller = $request->user();
        $store = SellerStore::query()->whereKey($request->integer('store_id'))
            ->where('user_id', $seller->id)->with('listingImportParser')->firstOrFail();
        $result = $import->analyze($seller, $store, $request->validated('text'), $request->validated('title'));
        $token = bin2hex(random_bytes(32));
        $requestKey = hash('sha256', $seller->id.':'.$store->id.':'.$token);
        $request->session()->put('price_lists.preview.'.$token, [
            'actor_id' => $seller->id,
            'store_id' => $store->id,
            'title' => $result['title'],
            'text' => $request->validated('text'),
            'items' => $result['items'],
            'request_key' => $requestKey,
        ]);

        return redirect()->route('seller.price-lists.create', ['preview' => $token]);
    }

    public function publish(PublishPriceListRequest $request, PriceListImportService $import, PriceListPublishingService $publishing): RedirectResponse
    {
        $this->ensureEnabled();
        $this->authorize('create', PriceList::class);
        $validated = $request->validated();
        $preview = $request->session()->get('price_lists.preview.'.$validated['preview_token']);
        abort_unless(is_array($preview)
            && (int) ($preview['actor_id'] ?? 0) === $request->user()->id
            && hash_equals((string) ($preview['request_key'] ?? ''), $validated['request_key']), 419);

        $store = SellerStore::query()->whereKey((int) $preview['store_id'])
            ->where('user_id', $request->user()->id)->with('listingImportParser')->firstOrFail();
        $submittedRows = $validated['rows'];
        $items = [];
        foreach ($submittedRows as $index => $submitted) {
            $source = $preview['items'][$index] ?? null;
            if (! is_array($submitted)) {
                continue;
            }
            if (! is_array($source) && filter_var($submitted['manual'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $source = ['phone_model_id' => null, 'model_candidates' => [], 'price_confirmation_required' => false, 'structured_attributes' => [], 'raw' => ''];
            }
            if (! is_array($source)) continue;
            $item = $import->validatedItem($source, $submitted);
            if ($item !== []) {
                $items[] = $item;
            }
        }
        if ($items === []) {
            return back()->withErrors(['rows' => 'هیچ ردیف معتبر و فعالی برای انتشار انتخاب نشده است.'])->withInput();
        }

        $priceList = $publishing->publish(
            $request->user(), $store, trim($validated['title']), $preview['text'], $items, $validated['request_key'],
        );
        $request->session()->forget('price_lists.preview.'.$validated['preview_token']);

        return redirect()->route('price-lists.show', $priceList)->with('status', 'لیست قیمت با موفقیت منتشر شد.');
    }

    public function hide(Request $request, PriceList $priceList): RedirectResponse
    {
        $this->ensureEnabled();
        $this->authorize('hide', $priceList);
        $priceList->update(['status' => 'hidden', 'edited_at' => now('UTC')]);

        return redirect()->route('seller.price-lists.create')->with('status', 'لیست از نمایش عمومی پنهان شد. سهمیه انتشار مصرف‌شده بازگردانده نمی‌شود.');
    }

    public function update(Request $request, PriceList $priceList): RedirectResponse
    {
        $this->ensureEnabled();
        $this->authorize('update', $priceList);
        $validated = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'items' => ['nullable', 'array', 'max:100'],
            'items.*.description' => ['nullable', 'string', 'max:1000'],
        ]);
        $priceList->title = trim($validated['title']);
        $priceList->edited_at = now('UTC');
        $priceList->save();
        foreach (($validated['items'] ?? []) as $itemId => $values) {
            $item = $priceList->items()->whereKey((int) $itemId)->first();
            if ($item && is_array($values)) {
                $item->description = trim(strip_tags((string) ($values['description'] ?? ''))) ?: null;
                $item->save();
            }
        }

        return back()->with('status', 'عنوان و توضیحات لیست ذخیره شد. قیمت‌ها و مشخصات محصول از مسیر ویرایش سبک تغییر نمی‌کنند.');
    }

    private function ensureEnabled(): void
    {
        abort_unless((bool) config('price_lists.enabled', true), 404);
    }
}
