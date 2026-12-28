<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttributeType;
use App\Enums\ListingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreListingRequest;
use App\Http\Requests\Admin\UpdateListingRequest;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Listing;
use App\Models\ListingAttributeValue;
use App\Models\ListingImage;
use App\Models\ListingRejectionReason;
use App\Models\PhoneModel;
use App\Models\User;
use App\Notifications\ListingStatusNotification;
use App\Services\ImageService;
use App\Services\ListingAttributeOptionRegistrar;
use App\Services\ListingRules;
use App\Services\ListingMediaService;
use App\Services\ListingArchiveService;
use App\Services\NotificationReadService;
use App\Services\SystemOptions;
use App\Support\ListingTitle;
use App\Support\MobileNumber;
use App\Support\PersianDate;
use App\Support\PersianSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Sadegh19b\LaravelIranCities\Models\Province;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

class ListingController extends Controller
{
    use Concerns\InteractsWithAdminPagination;

    public function archiveIndex()
    {
        $listings = Listing::onlyTrashed()->with(['user', 'primaryImage'])->latest('deleted_at')->paginate(30);

        return view('admin.listings.archive', compact('listings'));
    }

    public function archiveListing(Listing $listing, ListingArchiveService $archive): RedirectResponse
    {
        $archive->archive($listing);

        return back()->with('status', 'آگهی به بایگانی منتقل شد.');
    }

    public function bulkArchive(Request $request, ListingArchiveService $archive): RedirectResponse
    {
        abort_unless($request->user()->canAccessAdminArea('listings'), 403);
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['required', 'integer', 'distinct', \Illuminate\Validation\Rule::exists('listings', 'id')->whereNull('deleted_at')],
        ]);
        $listings = Listing::query()->whereKey($validated['ids'])->get();
        $archived = 0;
        $failed = 0;
        foreach ($listings as $listing) {
            try {
                $archive->archive($listing);
                $archived++;
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        $response = back()->with('status', "{$archived} آگهی به بایگانی منتقل شد.");
        return $failed ? $response->withErrors(['bulk' => "بایگانی {$failed} آگهی ناموفق بود."]) : $response;
    }

    public function bulkAction(Request $request, ListingRules $rules, ListingArchiveService $archive): RedirectResponse
    {
        abort_unless($request->user()->canAccessAdminArea('listings'), 403);
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['required', 'integer', 'distinct', \Illuminate\Validation\Rule::exists('listings', 'id')->whereNull('deleted_at')],
            'action' => ['required', 'in:approve,reject,sold,expired,archive'],
            'rejection_reason' => ['required_if:action,reject', 'nullable', 'string', 'min:5', 'max:1000'],
        ]);
        if ($validated['action'] === 'archive') {
            return $this->bulkArchive($request, $archive);
        }

        $changed = 0;
        $skipped = 0;
        foreach ($validated['ids'] as $id) {
            try {
                $listing = DB::transaction(function () use ($id, $validated, $request, $rules): ?Listing {
                    $current = Listing::query()->lockForUpdate()->find($id);
                    if (! $current) {
                        return null;
                    }
                    switch ($validated['action']) {
                        case 'approve':
                            return $rules->canPublish($current) ? $rules->publish($current) : null;
                        case 'reject':
                            return $rules->canReject($current)
                                ? $rules->reject($current, $validated['rejection_reason'], $request->user())
                                : null;
                        case 'sold':
                        case 'expired':
                            if ($current->status !== ListingStatus::Approved) {
                                return null;
                            }
                            $current->forceFill($validated['action'] === 'sold'
                                ? ['status' => ListingStatus::Sold]
                                : ['status' => ListingStatus::Expired, 'expires_at' => now()->subSecond()])->save();
                            return $current;
                    }
                    return null;
                }, 3);
                if (! $listing) {
                    $skipped++;
                    continue;
                }
                $changed++;
                if (in_array($validated['action'], ['approve', 'reject'], true)) {
                    try {
                        $listing->user?->notify(new ListingStatusNotification(
                            $listing, $listing->status->value, $listing->rejection_reason
                        ));
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                }
            } catch (Throwable $exception) {
                report($exception);
                $skipped++;
            }
        }

        return back()->with('status', "عملیات برای {$changed} آگهی انجام شد؛ {$skipped} آگهی به دلیل وضعیت نامناسب یا خطا تغییر نکرد.");
    }

    public function restoreListing(Request $request, int $listing): RedirectResponse
    {
        $record = Listing::onlyTrashed()->findOrFail($listing);
        if (! $record->user_id || ! $record->user()->exists()) {
            $validated = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
            $record->user_id = $validated['user_id'];
        }
        DB::transaction(function () use ($record): void {
            $record->update(['status' => 'pending', 'published_at' => null, 'expires_at' => null]);
            $record->restore();
        });

        return redirect()->route('admin.listings.index')->with('status', 'آگهی برای بررسی مجدد بازگردانده شد.');
    }

    public function create(SystemOptions $options)
    {
        return view('admin.listings.form', $this->formData($options));
    }

    public function edit(Listing $listing, SystemOptions $options, NotificationReadService $notificationReadService)
    {
        $notificationReadService->markTargetAsRead(auth()->user(), 'listing_id', $listing->getKey());
        $listing->load(['images', 'attributeValues', 'phoneModel', 'user']);
        $attributes = Attribute::query()->where('is_active', true)->visibleForModel($listing->phone_model_id)->with('optionRestrictions')->orderBy('sort_order')->get();

        return view('admin.listings.form', $this->formData($options, $listing, $attributes));
    }

    public function media(Request $request, ListingMediaService $mediaService): JsonResponse
    {
        $userId = $request->integer('user_id');
        if ($userId < 1) {
            return response()->json(['message' => 'ابتدا کاربر آگهی را انتخاب کنید.'], 422);
        }

        $user = User::query()->findOrFail($userId);

        return response()->json(['media' => $mediaService->ownedMedia($user, null)]);
    }

    public function store(StoreListingRequest $request, ImageService $imageService, ListingMediaService $mediaService)
    {
        $validated = $request->validated();
        $brand = Brand::query()->whereKey($validated['brand_id'])->firstOrFail();
        $model = PhoneModel::query()->whereKey($validated['phone_model_id'])->where('brand_id', $brand->id)->firstOrFail();
        $storedFiles = [];
        $createdMedia = [];
        $owner = User::query()->findOrFail($validated['user_id']);

        try {
            $listing = DB::transaction(function () use ($validated, $model, $owner, $imageService, $mediaService, &$storedFiles, &$createdMedia) {
                $data = $validated;
                unset($data['attributes'], $data['images'], $data['user_id'], $data['primary_image_index'], $data['primary_image_id'], $data['media_ids'], $data['media_primary_id']);
                $listing = Listing::create([...$data, 'user_id' => $validated['user_id'], 'slug' => Str::slug($validated['title']).'-'.Str::lower(Str::random(8)), 'status' => 'pending', 'expires_at' => null]);
                $this->saveAttributeValues($listing, $model, (array) ($validated['attributes'] ?? []));
                $this->storeImages($listing, (array) ($validated['images'] ?? []), $imageService, $mediaService, $storedFiles, $createdMedia, $validated['primary_image_index'] ?? null, $validated['primary_image_id'] ?? null, (array) ($validated['media_ids'] ?? []), $validated['media_primary_id'] ?? null);

                return $listing;
            });
        } catch (Throwable $exception) {
            $imageService->deleteMany($storedFiles);
            foreach ($createdMedia as $media) {
                $mediaService->deleteIfUnused($media);
            }
            throw $exception;
        }

        return redirect()->route('admin.listings.index')->with('status', 'آگهی جدید با موفقیت ثبت شد و در انتظار بررسی قرار گرفت.');
    }

    public function update(UpdateListingRequest $request, Listing $listing, ImageService $imageService, ListingMediaService $mediaService)
    {
        $validated = $request->validated();
        $brand = Brand::query()->whereKey($validated['brand_id'])->firstOrFail();
        $model = PhoneModel::query()->whereKey($validated['phone_model_id'])->where('brand_id', $brand->id)->firstOrFail();
        $previousStatus = $listing->status->value;
        $storedFiles = [];
        $createdMedia = [];

        try {
            DB::transaction(function () use ($request, $validated, $listing, $model, $imageService, $mediaService, &$storedFiles, &$createdMedia) {
                $current = Listing::query()->lockForUpdate()->findOrFail($listing->id);
                abort_unless($current->status === $listing->status, 422, 'وضعیت آگهی تغییر کرده است. صفحه را دوباره بارگذاری کنید.');
                $data = $validated;
                unset($data['attributes'], $data['images'], $data['user_id'], $data['status'], $data['primary_image_index'], $data['primary_image_id'], $data['media_ids'], $data['media_primary_id']);
                $status = $validated['status'];
                if ($status === 'approved') {
                    $data['title'] = ListingTitle::withoutSelectedColor($data['title'], (array) ($validated['attributes'] ?? []));
                }
                if ($status === 'rejected' && $current->status->value !== 'rejected') {
                    $listing = app(ListingRules::class)->reject($current, 'رد توسط مدیریت', $request->user(), allowManualOverride: true);
                }
                $listing->update([...$data, 'user_id' => $validated['user_id'], 'status' => $status, 'published_at' => $status === 'approved' ? now() : $listing->published_at, 'expires_at' => $status === 'approved' ? app(ListingRules::class)->expiryDate() : ($status === 'expired' ? now()->subSecond() : $listing->expires_at), 'rejection_reason' => $status === 'rejected' ? $listing->rejection_reason : null]);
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

        $listing->refresh();
        if ($previousStatus !== $listing->status->value && in_array($listing->status->value, ['approved', 'rejected'], true)) {
            $listing->user?->notify(new ListingStatusNotification($listing, $listing->status->value, $listing->rejection_reason));
        }

        return redirect()->route('admin.listings.index')->with('status', 'تغییرات آگهی ذخیره و برای بررسی ارسال شد.');
    }

    public function deleteImage(Listing $listing, ListingImage $image, ImageService $imageService, ListingMediaService $mediaService)
    {
        abort_unless($image->listing_id === $listing->id, 404);
        $wasPrimary = (bool) $image->is_primary;
        $sortOrder = (int) $image->sort_order;
        $media = $image->media_id ? $image->media : null;
        if (! $media) {
            $imageService->delete($image->path, $image->thumbnail_path);
        }
        $image->delete();
        $mediaService->deleteIfUnused($media);
        $replacement = $listing->images()
            ->where('sort_order', '>', $sortOrder)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first()
            ?? $listing->images()->orderBy('sort_order')->orderBy('id')->first();

        if ($wasPrimary && $replacement) {
            $replacement->forceFill(['is_primary' => true])->save();
        }

        return back()->with('status', 'تصویر آگهی حذف شد.');
    }

    public function userSearch(Request $request)
    {
        $term = trim((string) $request->input('q'));
        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $normalized = MobileNumber::normalize($term) ?? $term;
        $likes = array_values(array_unique(['%'.$term.'%', '%'.$normalized.'%']));

        return response()->json(User::query()->where(function ($query) use ($likes) {
            foreach ($likes as $like) {
                $query->orWhere('name', 'like', $like)->orWhere('mobile', 'like', $like)->orWhere('email', 'like', $like);
            }
        })->orderBy('name')->limit(15)->get(['id', 'name', 'mobile', 'email'])->map(fn (User $user) => ['id' => $user->id, 'label' => $user->name, 'mobile' => $user->mobile, 'email' => $user->email])->values());
    }

    public function index(Request $request)
    {
        $owner = $request->filled('user_id')
            ? User::query()->findOrFail($request->integer('user_id'))
            : null;
        $perPage = $this->adminPerPage($request);
        $perPageOptions = $this->adminPerPageOptions();
        $status = $request->input('status');
        $statuses = ['pending', 'approved', 'rejected', 'sold', 'expired'];
        $requestedSort = $request->input('sort');
        $sort = is_string($requestedSort) && in_array($requestedSort, ['newest', 'oldest', 'status', 'status_desc', 'price_desc', 'price_asc'], true)
            ? $requestedSort : 'newest';
        $dateFrom = PersianDate::parseDate($request->input('date_from'));
        $dateTo = PersianDate::parseDate($request->input('date_to'));
        $searchLikes = PersianSearch::likes((string) $request->input('q'));
        $statusCounts = Listing::query()
            ->when($owner, fn (Builder $query) => $query->where('user_id', $owner->id))
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $listings = Listing::with(['user', 'brand', 'phoneModel', 'primaryImage', 'latestRejection.reasons'])
            ->when($owner, fn (Builder $query) => $query->where('user_id', $owner->id))
            ->when(in_array($status, $statuses, true), fn (Builder $query) => $query->where('status', $status))
            ->when($searchLikes !== [], function (Builder $query) use ($searchLikes) {
                $query->where(function (Builder $query) use ($searchLikes) {
                    foreach ($searchLikes as $like) {
                        $query->orWhere('title', 'like', $like)
                            ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', $like)->orWhere('mobile', 'like', $like)->orWhere('email', 'like', $like))
                            ->orWhereHas('brand', fn (Builder $brand) => $brand->where('name', 'like', $like)->orWhere('name_en', 'like', $like))
                            ->orWhereHas('phoneModel', fn (Builder $model) => $model->where('name', 'like', $like)->orWhere('name_fa', 'like', $like)->orWhere('name_en', 'like', $like));
                    }
                });
            })
            ->when($dateFrom, fn (Builder $query) => $query->where('created_at', '>=', $dateFrom->startOfDay()))
            ->when($dateTo, fn (Builder $query) => $query->where('created_at', '<=', $dateTo->endOfDay()));

        match ($sort) {
            'oldest' => $listings->oldest('created_at')->orderBy('id'),
            'status', 'status_desc' => $listings->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 WHEN 'rejected' THEN 2 WHEN 'sold' THEN 3 WHEN 'expired' THEN 4 ELSE 5 END ".($sort === 'status' ? 'ASC' : 'DESC'))
                ->latest('created_at')->orderByDesc('id'),
            'price_desc', 'price_asc' => $listings->orderByRaw('CASE WHEN price IS NULL OR price_on_request = 1 THEN 1 ELSE 0 END')
                ->orderBy('price', $sort === 'price_desc' ? 'desc' : 'asc')->latest('created_at')->orderByDesc('id'),
            default => $listings->latest('created_at')->orderByDesc('id'),
        };
        $listings = $listings->paginate($perPage)
            ->withQueryString();

        $rejectionReasons = ListingRejectionReason::where('active', true)->orderBy('position')->orderBy('id')->get();

        return view('admin.listings.index', compact('listings', 'statuses', 'status', 'statusCounts', 'perPageOptions', 'rejectionReasons', 'owner', 'sort'));
    }

    public function approve(Request $request, Listing $listing, ListingRules $rules): RedirectResponse|JsonResponse
    {
        $this->authorize('approve', $listing);
        $expected = $request->validate(['expected_status' => 'nullable|in:pending,rejected'])['expected_status'] ?? $listing->status->value;
        $listing = DB::transaction(function () use ($listing, $rules, $expected) {
            $current = Listing::query()->lockForUpdate()->findOrFail($listing->id);
            abort_unless($current->status->value === $expected && $rules->canPublish($current), 422, 'این آگهی در وضعیت فعلی قابل تأیید نیست.');

            return $rules->publish($current);
        }, 3);
        $listing->user->notify(new ListingStatusNotification($listing, 'approved'));
        $message = 'آگهی تأیید شد.';

        if (request()->expectsJson()) {
            return response()->json([
                'message' => $message,
                'status' => $listing->status->value,
                'status_label' => $listing->status->label(),
            ]);
        }

        return back()->with('status', $message);
    }

    public function reject(Request $request, Listing $listing, ListingRules $rules): RedirectResponse|JsonResponse
    {
        $this->authorize('reject', $listing);
        abort_unless($rules->canReject($listing), 422, 'این آگهی در وضعیت فعلی قابل رد نیست.');
        $validated = $request->validateWithBag('reject_'.$listing->id, [
            'rejection_reason' => ['required_without:reason_ids', 'nullable', 'string', 'min:5', 'max:1000'],
            'reason_ids' => ['sometimes', 'array', 'list', 'min:1', 'max:100'],
            'reason_ids.*' => ['required', 'integer', 'distinct'],
            'expected_status' => ['nullable', 'in:pending,approved'],
        ]);
        try {
            $listing = DB::transaction(function () use ($listing, $request, $rules, $validated) {
                $listing = $rules->reject($listing, $validated['rejection_reason'] ?? null, $request->user(),
                    $validated['reason_ids'] ?? [], $validated['expected_status'] ?? null);
                $reason = $listing->latestRejection->reasons->pluck('pivot.title')->push($listing->rejection_reason)->filter()->implode("\n");
                $listing->user->notify(new ListingStatusNotification($listing, 'rejected', $reason));

                return $listing;
            }, 3);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            throw $exception->errorBag('reject_'.$listing->id);
        }
        $message = 'آگهی رد شد.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'status' => $listing->status->value,
                'status_label' => $listing->status->label(),
            ]);
        }

        return back()->with('status', $message);
    }

    private function formData(SystemOptions $options, ?Listing $listing = null, $attributes = null): array
    {
        $selectedModel = $listing?->phoneModel ?? (old('phone_model_id') ? PhoneModel::query()->find(old('phone_model_id')) : null);
        $attributes ??= $selectedModel ? Attribute::query()->where('is_active', true)->visibleForModel($selectedModel->id)->with('optionRestrictions')->orderBy('sort_order')->get() : collect();

        return [
            'listing' => $listing,
            'users' => $listing?->user ? collect([$listing->user]) : collect(),
            'brands' => Brand::query()->where('is_active', true)->with(['phoneModels' => fn ($query) => $query->where('is_active', true)->orderBy('name')])->orderBy('name')->get(),
            'provinces' => Province::query()->orderBy('name')->get(),
            'attributes' => $attributes,
            'initialValues' => $listing ? $listing->attributeValues->mapWithKeys(fn ($value) => [$value->attribute_id => $value->value_json ?? $value->value_string ?? $value->value_integer ?? $value->value_decimal ?? $value->value_boolean])->all() : [],
            'initialModelAttributes' => $attributes->map(fn (Attribute $attribute) => ['id' => $attribute->id, 'name' => $attribute->name, 'slug' => $attribute->slug, 'type' => $attribute->type->value, 'unit' => $attribute->unit, 'options' => $attribute->optionsForModel($selectedModel?->id), 'option_labels' => $attribute->option_labels ?? [], 'is_required' => (bool) ($attribute->pivot->is_required ?? false)])->values()->all(),
            'maxImageUploadMb' => $options->maxImageUploadMb(),
            'maxImageUploadCount' => $options->maxImageUploadCount(),
            'allowContactPrice' => $options->allowContactPrice(),
        ];
    }

    private function saveAttributeValues(Listing $listing, PhoneModel $model, array $values): void
    {
        $attributes = Attribute::query()->where('is_active', true)->visibleForModel($model->id)->with('optionRestrictions')->get()->keyBy('id');
        $now = now();
        $payloads = [];
        foreach ($values as $attributeId => $value) {
            $attribute = $attributes->get((int) $attributeId);
            if (! $attribute || $value === null || $value === '' || (is_array($value) && $value === [])) {
                continue;
            }

            app(ListingAttributeOptionRegistrar::class)->remember($attribute, $value);

            $payload = ['listing_id' => $listing->id, 'attribute_id' => $attribute->id, 'value_string' => null, 'value_integer' => null, 'value_decimal' => null, 'value_boolean' => null, 'value_json' => null, 'created_at' => $now, 'updated_at' => $now];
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

    private function storeImages(Listing $listing, array $images, ImageService $imageService, ListingMediaService $mediaService, array &$storedFiles, array &$createdMedia = [], ?int $primaryImageIndex = null, ?int $primaryImageId = null, array $mediaIds = [], ?int $mediaPrimaryId = null): void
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
            throw \Illuminate\Validation\ValidationException::withMessages(['media_ids' => 'تصویر اصلی انتخاب‌شده باید در تصاویر انتخابی وجود داشته باشد.']);
        }

        $hasExplicitPrimary = $selectedPrimary !== null || $primaryImageIndex !== null || $mediaPrimaryId !== null;
        if ($hasExplicitPrimary) {
            $listing->images()->update(['is_primary' => false]);
        }

        $hasPrimary = ! $hasExplicitPrimary && $listing->images()->where('is_primary', true)->exists();
        $sortOrder = (int) $listing->images()->max('sort_order') + 1;
        foreach ($uploads as $index => $image) {
            $media = $mediaService->createFromUpload($listing->user, $image, $imageService);
            $createdMedia[] = $media;
            $isPrimary = $mediaPrimaryId === null
                && ($primaryImageIndex !== null ? $index === $primaryImageIndex : ! $hasPrimary);
            $mediaService->attachToListing($listing, $media, $isPrimary, $sortOrder++);
            $hasPrimary = $hasPrimary || $isPrimary;
        }

        foreach ($selectedMedia as $media) {
            $isPrimary = $mediaPrimaryId !== null
                ? (int) $media->getKey() === $mediaPrimaryId
                : ! $hasPrimary;
            $mediaService->attachToListing($listing, $media, $isPrimary, $sortOrder++);
            $hasPrimary = $hasPrimary || $isPrimary;
        }

        if (! $listing->images()->where('is_primary', true)->exists()) {
            $listing->images()->orderBy('sort_order')->orderBy('id')->first()?->update(['is_primary' => true]);
        }
    }
}
