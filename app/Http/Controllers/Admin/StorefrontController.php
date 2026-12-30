<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateStorefrontRequest;
use App\Models\Listing;
use App\Models\ListingImportParser;
use App\Models\SellerStore;
use App\Models\User;
use App\Notifications\StorefrontStatusNotification;
use App\Services\ImageService;
use App\Services\NotificationReadService;
use App\Services\SystemOptions;
use App\Support\PersianDate;
use App\Support\PersianSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Sadegh19b\LaravelIranCities\Models\Province;

class StorefrontController extends Controller
{
    use Concerns\InteractsWithAdminPagination;

    public function index(Request $request): View
    {
        $perPage = $this->adminPerPage($request);
        $perPageOptions = $this->adminPerPageOptions();
        $status = $request->input('status');
        $status = is_string($status) && in_array($status, ['active', 'disabled', 'blocked'], true) ? $status : null;
        $searchLikes = PersianSearch::likes((string) $request->input('q'));
        $storeStats = [
            'total' => SellerStore::query()->count(),
            'active' => SellerStore::query()->where('is_enabled', true)->where('is_admin_disabled', false)->count(),
            'disabled' => SellerStore::query()->where('is_enabled', false)->where('is_admin_disabled', false)->count(),
            'blocked' => SellerStore::query()->where('is_admin_disabled', true)->count(),
            'pending' => SellerStore::query()->where('approval_status', 'pending')->count(),
            'rejected' => SellerStore::query()->where('approval_status', 'rejected')->count(),
        ];

        $stores = SellerStore::query()
            ->with([
                'user' => fn ($query) => $query->withCount('listings'),
                'province',
                'city',
            ])
            ->when($status === 'active', fn (Builder $query) => $query->where('is_enabled', true)->where('is_admin_disabled', false))
            ->when($status === 'disabled', fn (Builder $query) => $query->where('is_enabled', false)->where('is_admin_disabled', false))
            ->when($status === 'blocked', fn (Builder $query) => $query->where('is_admin_disabled', true))
            ->when($request->input('approval_status') === 'pending', fn (Builder $query) => $query->where('approval_status', 'pending'))
            ->when($request->input('approval_status') === 'rejected', fn (Builder $query) => $query->where('approval_status', 'rejected'))
            ->when($searchLikes !== [], function (Builder $query) use ($searchLikes): void {
                $query->where(function (Builder $search) use ($searchLikes): void {
                    foreach ($searchLikes as $like) {
                        $search->orWhere('name', 'like', $like)
                            ->orWhere('slug', 'like', $like)
                            ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', $like)->orWhere('mobile', 'like', $like));
                    }
                });
            })
            ->latest()
            ->paginate($perPage)
            ->withQueryString();

        return view('admin.storefronts.index', compact('stores', 'storeStats', 'perPageOptions'));
    }

    public function create(Request $request): View|RedirectResponse
    {
        $query = trim((string) $request->input('q'));
        $users = User::query()
            ->whereDoesntHave('storefront')
            ->when($query !== '', function (Builder $builder) use ($query): void {
                $like = '%'.$query.'%';
                $builder->where(fn (Builder $search) => $search
                    ->where('name', 'like', $like)
                    ->orWhere('mobile', 'like', $like)
                    ->orWhere('email', 'like', $like));
            })
            ->orderBy('name')
            ->limit(300)
            ->get(['id', 'name', 'mobile', 'email']);

        if ($request->filled('user_id')) {
            $validated = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
            $user = User::query()->findOrFail($validated['user_id']);

            if ($user->storefront()->exists()) {
                return back()->withErrors(['user_id' => 'این کاربر قبلاً یک فروشگاه دارد.']);
            }

            return redirect()->route('admin.storefronts.edit', $user);
        }

        return view('admin.storefronts.create', compact('users', 'query'));
    }

    public function show(SellerStore $sellerStore, NotificationReadService $notificationReadService): View
    {
        $notificationReadService->markTargetAsRead(auth()->user(), 'store_id', $sellerStore->getKey());
        $sellerStore->load(['user', 'province', 'city']);

        return view('admin.storefronts.show', [
            'store' => $sellerStore,
            'user' => $sellerStore->user,
        ]);
    }

    public function destroy(Request $request, SellerStore $sellerStore): RedirectResponse|JsonResponse
    {
        if (! $sellerStore->isRejected() && ! $sellerStore->isApproved()) {
            return $this->deleteFailureResponse($request, 'فقط فروشگاه‌های تأییدشده یا ردشده قابل حذف کامل هستند.');
        }

        if ($sellerStore->user_id !== null && Listing::query()->where('user_id', $sellerStore->user_id)->exists()) {
            return $this->deleteFailureResponse($request, 'ابتدا آگهی‌های فروشگاه را به بایگانی منتقل کنید.');
        }

        $wasRejected = $sellerStore->isRejected();
        $sellerStore->delete();
        $message = $wasRejected
            ? 'فروشگاه ردشده با موفقیت حذف شد و تصاویر آن نیز از هاست پاک شدند.'
            : 'فروشگاه با موفقیت حذف شد و تصاویر آن نیز از هاست پاک شدند.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return redirect()->route('admin.storefronts.index')->with('status', $message);
    }

    private function deleteFailureResponse(Request $request, string $message): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 422);
        }

        return back()->withErrors(['storefront' => $message]);
    }

    public function edit(User $user, SystemOptions $options, NotificationReadService $notificationReadService): View
    {
        $notificationReadService->markTargetAsRead(auth()->user(), 'user_id', $user->getKey());

        return view('admin.storefronts.edit', [
            'user' => $user,
            'store' => $user->storefront,
            'provinces' => Province::query()->orderBy('name')->get(['id', 'name', 'latitude', 'longitude']),
            'maxImageUploadMb' => $options->maxImageUploadMb(),
            'importParsers' => ListingImportParser::query()
                ->where('is_active', true)->orWhere('id', $user->storefront?->listing_import_parser_id)->orderBy('title')->get(),
        ]);
    }

    public function toggle(Request $request, SellerStore $sellerStore): RedirectResponse|JsonResponse
    {
        if (! $sellerStore->user_id) {
            return $this->deleteFailureResponse($request, 'فروشگاه بدون حساب مالک قابل فعال‌سازی نیست.');
        }
        $sellerStore->update(['is_admin_disabled' => ! $sellerStore->is_admin_disabled]);
        $message = $sellerStore->is_admin_disabled ? 'فروشگاه توسط مدیریت غیرفعال شد.' : 'فروشگاه از حالت غیرفعال مدیریتی خارج شد.';

        if ($request->expectsJson()) {
            $statusLabel = $sellerStore->is_admin_disabled
                ? 'مسدود توسط مدیریت'
                : match ($sellerStore->approval_status) {
                    'pending' => 'در انتظار بررسی',
                    'rejected' => 'ردشده',
                    default => $sellerStore->is_enabled ? 'فعال' : 'غیرفعال',
                };

            return response()->json([
                'message' => $message,
                'is_admin_disabled' => $sellerStore->is_admin_disabled,
                'status_label' => $statusLabel,
            ]);
        }

        return back()->with('status', $message);
    }

    public function approve(Request $request, SellerStore $sellerStore): RedirectResponse|JsonResponse
    {
        if (! $sellerStore->user_id) {
            return $this->deleteFailureResponse($request, 'فروشگاه بدون حساب مالک قابل تأیید نیست.');
        }
        if (! $sellerStore->slug) {
            return $this->deleteFailureResponse($request, 'ابتدا شناسه اینترنتی آزاد را در ویرایش فروشگاه ثبت کنید.');
        }
        $sellerStore->update([
            'approval_status' => 'approved',
            'is_enabled' => true,
            'approved_at' => now(),
            'rejection_reason' => null,
        ]);

        $sellerStore->user?->notify(new StorefrontStatusNotification($sellerStore, 'approved'));
        $message = 'فروشگاه با موفقیت تأیید و فعال شد.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'status_label' => 'فعال',
                'approval_status' => $sellerStore->approval_status,
                'is_enabled' => $sellerStore->is_enabled,
            ]);
        }

        return back()->with('status', $message);
    }

    public function reject(Request $request, SellerStore $sellerStore): RedirectResponse|JsonResponse
    {
        $validated = $request->validate(['rejection_reason' => ['required', 'string', 'max:1000']]);
        $sellerStore->update([
            'approval_status' => 'rejected',
            'is_enabled' => false,
            'requested_slug' => $sellerStore->slug ?? $sellerStore->requested_slug,
            'slug' => null,
            'legacy_slug' => null,
            'rejection_reason' => $validated['rejection_reason'],
        ]);

        $sellerStore->user?->notify(new StorefrontStatusNotification($sellerStore, 'rejected', $validated['rejection_reason']));
        $message = 'درخواست فروشگاه رد شد و علت برای کاربر ثبت گردید.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'status_label' => 'ردشده',
                'approval_status' => $sellerStore->approval_status,
                'is_enabled' => $sellerStore->is_enabled,
            ]);
        }

        return back()->with('status', $message);
    }

    public function update(UpdateStorefrontRequest $request, User $user, ImageService $imageService): RedirectResponse|JsonResponse
    {
        $store = $user->storefront;
        $previousApprovalStatus = $store?->approval_status;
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

        $payload = [
            'user_id' => $user->id,
            'name' => $validated['name'],
            'first_name' => $validated['first_name'] ?? $store?->first_name ?? $user->personalNameParts()['first_name'],
            'last_name' => $validated['last_name'] ?? $store?->last_name ?? $user->personalNameParts()['last_name'],
            'national_id' => $validated['national_id'] ?? $store?->national_id ?? $user->national_id,
            'slug' => $validated['approval_status'] === 'rejected' ? null : $validated['slug'],
            'requested_slug' => $validated['approval_status'] === 'rejected' ? $validated['slug'] : null,
            'is_enabled' => (bool) ($validated['store_enabled'] ?? false),
            'is_admin_disabled' => (bool) ($validated['admin_disabled'] ?? false),
            'approval_status' => $validated['approval_status'],
            'listing_approval_mode' => $validated['listing_approval_mode'] ?? ($store?->listing_approval_mode ?? SellerStore::LISTING_APPROVAL_MANUAL),
            'province_id' => $validated['province_id'] ?? $store?->province_id,
            'city_id' => $validated['city_id'] ?? $store?->city_id,
            'logo_path' => $logoPath,
            'exterior_image_path' => $exteriorImagePath,
            'address' => $validated['address'] ?? $store?->address,
            'latitude' => $request->boolean('remove_location') ? null : ($validated['latitude'] ?? $store?->latitude),
            'longitude' => $request->boolean('remove_location') ? null : ($validated['longitude'] ?? $store?->longitude),
            'contact_phone' => $validated['contact_phone'] ?? $store?->contact_phone ?? $user->mobile,
            'business_license_number' => $validated['business_license_number'] ?? $store?->business_license_number,
            'business_license_expires_at' => filled($validated['business_license_expires_at'] ?? null) ? PersianDate::parseDate($validated['business_license_expires_at'])?->toDateString() : $store?->business_license_expires_at,
            'business_license_path' => $businessLicensePath,
            'instagram_url' => $validated['instagram_url'] ?? null,
            'telegram_url' => $validated['telegram_url'] ?? null,
            'telegram_channel' => $request->exists('telegram_channel') ? ($validated['telegram_channel'] ?? null) : $store?->telegram_channel,
            'telegram_bot_authorized' => $request->exists('telegram_bot_authorized') ? $request->boolean('telegram_bot_authorized') : (bool) ($store?->telegram_bot_authorized ?? false),
            'whatsapp_url' => $validated['whatsapp_url'] ?? null,
            'bale_url' => $validated['bale_url'] ?? null,
            'rubika_url' => $validated['rubika_url'] ?? null,
            'website_url' => $validated['website_url'] ?? $store?->website_url,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'approved_at' => $validated['approval_status'] === 'approved' ? ($store?->approved_at ?? now()) : null,
            'rejection_reason' => $validated['approval_status'] === 'rejected' ? $validated['rejection_reason'] : null,
        ];

        $store = DB::transaction(function () use ($store, $payload, $validated): SellerStore {
            $store = $store ? tap($store)->update($payload) : SellerStore::create($payload);
            $permissions = array_intersect_key($validated, array_flip(['can_post_listings', 'price_list_publishing_enabled', 'listing_import_parser_id', 'listing_import_price_unit']));
            if ($permissions !== []) {
                $store->update($permissions);
            }

            return $store;
        });
        if ($previousApprovalStatus !== $store->approval_status && in_array($store->approval_status, ['approved', 'rejected'], true)) {
            $user->notify(new StorefrontStatusNotification($store, $store->approval_status, $store->rejection_reason));
        }

        $redirect = redirect()->route('admin.storefronts.index')->with('status', 'اطلاعات فروشگاه به‌روزرسانی شد.');

        return $request->expectsJson()
            ? response()->json(['redirect' => $redirect->getTargetUrl()])
            : $redirect;
    }
}
