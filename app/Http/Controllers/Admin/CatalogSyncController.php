<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\PhoneModel;
use App\Models\PhoneSeries;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CatalogSyncController extends Controller
{
    public function index()
    {
        return view('admin.catalog.sync', [
            'apiBrands' => collect(),
            'apiDevices' => collect(),
            'localSeries' => collect(),
            'seriesOptionsByType' => collect(),
            'selectedBrand' => null,
            'page' => 1,
        ]);
    }

    public function preview(Request $request)
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['brands', 'devices'])],
            'brand_id' => ['required_if:action,devices', 'nullable', 'integer', 'min:1'],
            'brand_key' => ['required_if:action,devices', 'nullable', 'string', 'max:100', 'regex:/^[a-zA-Z0-9 ._-]+$/'],
            'brand_name' => ['required_if:action,devices', 'nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'between:1,1000'],
        ]);

        $endpoint = (string) config('services.gsmarena_catalog.endpoint');
        if (! filter_var($endpoint, FILTER_VALIDATE_URL) || parse_url($endpoint, PHP_URL_SCHEME) !== 'https') {
            Log::warning('Catalog sync request failed.', [
                'action' => $validated['action'],
                'failure' => 'invalid_endpoint_configuration',
            ]);

            return back()->withInput()->with('error', 'نشانی امن سرویس کاتالوگ تنظیم نشده است.');
        }

        $startedAt = hrtime(true);
        try {
            $http = Http::acceptJson()->timeout(15)->retry(1, 250);
            $response = $validated['action'] === 'brands'
                ? $http->get($endpoint, ['route' => 'brand-list'])
                : $http->post($endpoint, [
                    'route' => 'device-list-by-brand',
                    'brand_id' => (int) $validated['brand_id'],
                    'brand_name' => $validated['brand_key'],
                    'page' => (int) ($validated['page'] ?? 1),
                ]);
        } catch (ConnectionException) {
            Log::warning('Catalog sync request failed.', [
                'action' => $validated['action'],
                'failure' => 'connection_error_or_timeout',
                'duration_ms' => $this->durationMs($startedAt),
            ]);

            return back()->withInput()->with('error', 'ارتباط با سرویس کاتالوگ برقرار نشد. کمی بعد دوباره تلاش کنید.');
        }

        $payload = $response->json();
        if (! $response->successful() || ! is_array($payload) || (int) ($payload['status'] ?? 0) !== 200 || ! is_array($payload['data'] ?? null)) {
            Log::warning('Catalog sync request failed.', [
                'action' => $validated['action'],
                'failure' => 'upstream_error_or_invalid_payload',
                'http_status' => $response->status(),
                'duration_ms' => $this->durationMs($startedAt),
            ]);

            return back()->withInput()->with('error', 'سرویس کاتالوگ پاسخ قابل‌استفاده‌ای برنگرداند.');
        }

        $apiBrands = collect();
        $apiDevices = collect();
        $localSeries = collect();
        $seriesOptionsByType = collect();
        $selectedBrand = null;
        $page = (int) ($validated['page'] ?? 1);

        if ($validated['action'] === 'brands') {
            $localBrands = Brand::query()->get(['device_type', 'name', 'name_en']);

            $apiBrands = collect($payload['data'])
                ->filter(fn ($brand) => is_array($brand) && isset($brand['brand_id'], $brand['brand_name']))
                ->map(function (array $brand) use ($localBrands): array {
                    $name = (string) $brand['brand_name'];
                    $key = (string) ($brand['key'] ?? Str::slug($name));
                    $normalizedNames = [$this->normalized($name), $this->normalized($key)];
                    $match = $localBrands->first(fn (Brand $localBrand): bool => in_array(
                        $this->normalized($localBrand->name), $normalizedNames, true,
                    ) || in_array($this->normalized($localBrand->name_en), $normalizedNames, true));

                    return [
                        'id' => (int) $brand['brand_id'],
                        'name' => $name,
                        'key' => $key,
                        'device_count' => (int) ($brand['device_count'] ?? 0),
                        'matched_name' => $match ? (($match->name_en ?: $match->name).' · '.(PhoneModel::DEVICE_TYPES[$match->device_type] ?? $match->device_type)) : null,
                    ];
                })->values();
        } else {
            $selectedBrand = [
                'id' => (int) $validated['brand_id'],
                'name' => (string) $validated['brand_name'],
                'key' => (string) $validated['brand_key'],
            ];
            $remoteData = $payload['data'];
            $devices = collect($remoteData['device_list'] ?? []);
            $localBrandsByType = collect(array_keys(PhoneModel::DEVICE_TYPES))
                ->mapWithKeys(fn (string $deviceType): array => [$deviceType => $this->findLocalBrand($selectedBrand['name'], $selectedBrand['key'], $deviceType)]);
            $seriesOptionsByType = $localBrandsByType->map(fn (?Brand $brand) => $brand
                ? PhoneSeries::query()->where('brand_id', $brand->id)->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get()
                : collect());
            $localSeries = $seriesOptionsByType->get('mobile', collect());
            $localBrandIds = $localBrandsByType->filter()->pluck('id')->all();
            $localModels = $localBrandIds !== []
                ? PhoneModel::query()->whereIn('brand_id', $localBrandIds)->get(['name', 'name_en'])
                : collect();
            $selectedBrand['local_match_name'] = $localBrandsByType->get('mobile')?->name_en ?: $localBrandsByType->get('mobile')?->name;

            $apiDevices = $devices
                ->filter(fn ($device) => is_array($device) && isset($device['device_name'], $device['key']))
                ->map(function (array $device) use ($localModels, $selectedBrand, $seriesOptionsByType): array {
                    $name = (string) $device['device_name'];
                    $remoteNames = [
                        $this->normalized($name),
                        $this->normalized($selectedBrand['name'].' '.$name),
                        $this->normalized($selectedBrand['key'].' '.$name),
                    ];
                    $match = $localModels->first(fn (PhoneModel $localModel): bool => in_array(
                        $this->normalized($localModel->name), $remoteNames, true,
                    ) || in_array($this->normalized($localModel->name_en), $remoteNames, true));

                    $typeDetection = $this->detectDeviceType($name);
                    $detectedType = $typeDetection['type'];
                    $detectedSeries = $this->detectSeries($selectedBrand['name'].' '.$name, $seriesOptionsByType->get($detectedType, collect()));

                    return [
                        'name' => $name,
                        'key' => (string) $device['key'],
                        'image' => isset($device['device_image']) && is_string($device['device_image']) ? $device['device_image'] : null,
                        'matched_name' => $match?->name_en ?: ($match?->name),
                        'detected_device_type' => $detectedType,
                        'device_type_detection_method' => $typeDetection['method'],
                        'detected_series_id' => $detectedSeries?->id,
                        'series_detection_failed' => $detectedSeries === null,
                    ];
                })->values();
            $page = max(1, (int) ($validated['page'] ?? 1));
            $selectedBrand['total_pages'] = max(1, (int) ($remoteData['total_page'] ?? 1));
            $selectedBrand['local_exists'] = $localBrandIds !== [];
        }

        Log::info('Catalog sync request completed.', [
            'action' => $validated['action'],
            'outcome' => 'success',
            'http_status' => $response->status(),
            'duration_ms' => $this->durationMs($startedAt),
            'record_count' => $validated['action'] === 'brands' ? $apiBrands->count() : $apiDevices->count(),
            'page' => $validated['action'] === 'devices' ? $page : null,
        ]);

        return view('admin.catalog.sync', compact('apiBrands', 'apiDevices', 'localSeries', 'seriesOptionsByType', 'selectedBrand', 'page'))
            ->with('status', 'دادهٔ سرویس دریافت شد. این صفحه فقط پیش‌نمایش می‌دهد و چیزی در کاتالوگ ذخیره نکرده است.');
    }

    public function importSelected(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'confirm_import' => ['accepted'],
            'brand_id' => ['required', 'integer', 'min:1'],
            'brand_key' => ['required', 'string', 'max:100', 'regex:/^[a-zA-Z0-9 ._-]+$/'],
            'brand_name' => ['required', 'string', 'max:100'],
            'page' => ['required', 'integer', 'between:1,1000'],
            'device_keys' => ['required', 'array', 'min:1', 'max:50'],
            'device_keys.*' => ['required', 'string', 'max:180', 'distinct'],
            'model_data' => ['required', 'array'],
            'model_data.*.key' => ['required', 'string', 'max:180'],
            'model_data.*.device_type' => ['required', Rule::in(array_keys(PhoneModel::DEVICE_TYPES))],
            'model_data.*.name_fa' => ['nullable', 'string', 'max:100'],
            'model_data.*.series_choice' => ['nullable', 'string', 'max:30'],
            'model_data.*.new_series_name_en' => ['nullable', 'string', 'max:100'],
            'model_data.*.new_series_name_fa' => ['nullable', 'string', 'max:100'],
        ], [
            'confirm_import.accepted' => 'برای افزودن اطلاعات، تأیید مدیر لازم است.',
            'device_keys.required' => 'حداقل یک مدل برای افزودن انتخاب کنید.',
            'device_keys.min' => 'حداقل یک مدل برای افزودن انتخاب کنید.',
        ]);
        $validator->after(function ($validator) use ($request): void {
            $rows = collect($request->input('model_data', []))->keyBy('key');
            foreach ((array) $request->input('device_keys', []) as $key) {
                $row = $rows->get($key);
                if (! is_array($row)) {
                    $validator->errors()->add('device_keys', 'اطلاعات مدل انتخاب‌شده کامل نیست؛ پیش‌نمایش را دوباره دریافت کنید.');

                    continue;
                }
                if (! filled($row['name_fa'] ?? null)) {
                    $validator->errors()->add('model_data', 'برای هر مدل انتخاب‌شده، نام فارسی را وارد کنید.');
                }
                $choice = $row['series_choice'] ?? null;
                if (! filled($choice)) {
                    $validator->errors()->add('model_data', 'برای هر مدل انتخاب‌شده، یک سری موجود یا سری جدید مشخص کنید.');
                } elseif ((string) $choice === '__new__'
                    && (! filled($row['new_series_name_en'] ?? null) || ! filled($row['new_series_name_fa'] ?? null))) {
                    $validator->errors()->add('model_data', 'برای سری جدید، نام انگلیسی و فارسی هر دو لازم است.');
                } elseif ((string) $choice !== '__new__' && ! ctype_digit((string) $choice)) {
                    $validator->errors()->add('model_data', 'سری انتخاب‌شده معتبر نیست.');
                }
            }
        });
        $validated = $validator->validate();

        $endpoint = (string) config('services.gsmarena_catalog.endpoint');
        if (! filter_var($endpoint, FILTER_VALIDATE_URL) || parse_url($endpoint, PHP_URL_SCHEME) !== 'https') {
            Log::warning('Catalog sync import rejected.', ['failure' => 'invalid_endpoint_configuration']);

            return back()->withInput()->with('error', 'نشانی امن سرویس کاتالوگ تنظیم نشده است.');
        }

        $startedAt = hrtime(true);
        try {
            $brandResponse = Http::acceptJson()->timeout(15)->retry(1, 250)->get($endpoint, ['route' => 'brand-list']);
            $deviceResponse = Http::acceptJson()->timeout(15)->retry(1, 250)->post($endpoint, [
                'route' => 'device-list-by-brand',
                'brand_id' => (int) $validated['brand_id'],
                'brand_name' => $validated['brand_key'],
                'page' => (int) $validated['page'],
            ]);
        } catch (ConnectionException) {
            Log::warning('Catalog sync import rejected.', [
                'failure' => 'connection_error_or_timeout',
                'duration_ms' => $this->durationMs($startedAt),
            ]);

            return back()->withInput()->with('error', 'ارتباط با سرویس کاتالوگ برقرار نشد؛ چیزی به کاتالوگ اضافه نشد.');
        }

        $brandPayload = $brandResponse->json();
        $devicePayload = $deviceResponse->json();
        $remoteBrand = collect(is_array($brandPayload['data'] ?? null) ? $brandPayload['data'] : [])
            ->first(fn ($brand): bool => is_array($brand)
                && (int) ($brand['brand_id'] ?? 0) === (int) $validated['brand_id']
                && $this->normalized((string) ($brand['key'] ?? '')) === $this->normalized($validated['brand_key'])
                && $this->normalized((string) ($brand['brand_name'] ?? '')) === $this->normalized($validated['brand_name']));
        $remoteDevices = collect(is_array($devicePayload['data']['device_list'] ?? null) ? $devicePayload['data']['device_list'] : [])
            ->filter(fn ($device): bool => is_array($device));
        $remoteKeys = $remoteDevices->pluck('key')->filter(fn ($key) => is_string($key))->values();

        if (! $brandResponse->successful() || (int) ($brandPayload['status'] ?? 0) !== 200
            || ! is_array($devicePayload) || ! $deviceResponse->successful() || (int) ($devicePayload['status'] ?? 0) !== 200
            || ! is_array($remoteBrand)
            || array_diff($validated['device_keys'], $remoteKeys->all()) !== []) {
            Log::warning('Catalog sync import rejected.', [
                'failure' => 'source_changed_or_invalid_payload',
                'brand_http_status' => $brandResponse->status(),
                'device_http_status' => $deviceResponse->status(),
                'duration_ms' => $this->durationMs($startedAt),
            ]);

            return back()->withInput()->with('error', 'اطلاعات منبع با پیش‌نمایش مطابقت ندارد؛ چیزی اضافه نشد. دوباره پیش‌نمایش بگیرید.');
        }

        $remoteName = trim((string) $remoteBrand['brand_name']);
        $remoteKey = (string) ($remoteBrand['key'] ?? $remoteName);
        $selectedDevices = $remoteDevices->filter(fn (array $device): bool => in_array($device['key'] ?? null, $validated['device_keys'], true));
        $selectedData = collect($validated['model_data'])->keyBy('key');

        try {
            $result = DB::transaction(function () use ($remoteName, $remoteKey, $selectedDevices, $selectedData): array {
                $brandsCreated = 0;
                $created = 0;
                $skipped = 0;
                foreach ($selectedDevices as $device) {
                    $name = trim((string) ($device['device_name'] ?? ''));
                    if ($name === '') {
                        $skipped++;

                        continue;
                    }

                    $modelData = $selectedData->get($device['key']);
                    $deviceType = (string) $modelData['device_type'];
                    $brand = $this->findLocalBrand($remoteName, $remoteKey, $deviceType);
                    if (! $brand) {
                        $brand = Brand::create([
                            'device_type' => $deviceType,
                            'name' => $remoteName,
                            'name_en' => $remoteName,
                            'slug' => $this->uniqueBrandSlug($remoteName, $deviceType),
                            'is_active' => true,
                        ]);
                        $brandsCreated++;
                    }

                    $remoteNames = [
                        $this->normalized($name),
                        $this->normalized($remoteName.' '.$name),
                        $this->normalized($remoteKey.' '.$name),
                    ];
                    $exists = PhoneModel::query()->where('brand_id', $brand->id)->get(['name', 'name_en'])->contains(
                        fn (PhoneModel $model): bool => in_array($this->normalized($model->name), $remoteNames, true)
                            || in_array($this->normalized($model->name_en), $remoteNames, true),
                    );

                    if ($exists) {
                        $skipped++;

                        continue;
                    }

                    $seriesChoice = (string) $modelData['series_choice'];
                    if ($seriesChoice === '__new__') {
                        $seriesNameEn = trim((string) $modelData['new_series_name_en']);
                        $seriesNameFa = trim((string) $modelData['new_series_name_fa']);
                        $series = PhoneSeries::query()->where('brand_id', $brand->id)->get()->first(
                            fn (PhoneSeries $item): bool => $this->normalized($item->name_en) === $this->normalized($seriesNameEn),
                        );
                        if (! $series) {
                            $series = PhoneSeries::create([
                                'brand_id' => $brand->id,
                                'name' => $seriesNameEn,
                                'name_en' => $seriesNameEn,
                                'name_fa' => $seriesNameFa,
                                'slug' => $this->uniqueSeriesSlug($brand->id, $seriesNameEn),
                                'is_active' => true,
                                'sort_order' => 0,
                            ]);
                        }
                    } else {
                        $series = PhoneSeries::query()->where('brand_id', $brand->id)->whereKey((int) $seriesChoice)->first();
                        if (! $series) {
                            throw ValidationException::withMessages(['model_data' => 'سری انتخاب‌شده برای این برند نیست یا دیگر در دسترس نیست.']);
                        }
                    }

                    PhoneModel::create([
                        'brand_id' => $brand->id,
                        'phone_series_id' => $series->id,
                        'device_type' => $deviceType,
                        'name' => $name,
                        'name_en' => $name,
                        'name_fa' => trim((string) $modelData['name_fa']),
                        'slug' => $this->uniqueModelSlug($brand->id, $name),
                        'is_active' => true,
                    ]);
                    $created++;
                }

                return ['brands_created' => $brandsCreated, 'models_created' => $created, 'models_skipped' => $skipped];
            });
        } catch (ValidationException $exception) {
            return back()->withInput()->withErrors($exception->errors());
        } catch (\Throwable $exception) {
            report($exception);
            Log::error('Catalog sync import failed.', [
                'brand_id' => (int) $validated['brand_id'],
                'selected_count' => count($validated['device_keys']),
                'duration_ms' => $this->durationMs($startedAt),
            ]);

            return back()->withInput()->with('error', 'افزودن اطلاعات انجام نشد؛ دیتابیس تغییر ناقصی نگرفت.');
        }

        Log::notice('Catalog sync import approved by administrator.', [
            'admin_user_id' => $request->user()?->id,
            'brands_created' => $result['brands_created'],
            'models_created' => $result['models_created'],
            'models_skipped' => $result['models_skipped'],
            'duration_ms' => $this->durationMs($startedAt),
        ]);

        return redirect()->route('admin.catalog.sync.index')->with('status', sprintf(
            'ثبت مدیر انجام شد. %s برند و %s مدل با نام فارسی و سری تأییدشده اضافه شد؛ %s مدل تکراری یا نامعتبر رد شد.',
            number_format($result['brands_created']),
            number_format($result['models_created']),
            number_format($result['models_skipped']),
        ));
    }

    private function durationMs(int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }

    private function normalized(?string $value): string
    {
        $digits = array_combine(['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], array_merge(range(0, 9), range(0, 9)));

        return preg_replace('/[^a-z0-9]+/u', '', Str::lower(strtr(trim((string) $value), $digits))) ?? '';
    }

    private function findLocalBrand(string $name, string $key, string $deviceType): ?Brand
    {
        $normalizedNames = [$this->normalized($name), $this->normalized($key)];

        return Brand::query()->where('device_type', $deviceType)->get()->first(
            fn (Brand $brand): bool => in_array($this->normalized($brand->name), $normalizedNames, true)
                || in_array($this->normalized($brand->name_en), $normalizedNames, true),
        );
    }

    private function detectDeviceType(string $modelName): array
    {
        $normalized = Str::lower($modelName);
        if (preg_match('/\b(watch|band|smartwatch)\b/i', $normalized) === 1) {
            return ['type' => 'smartwatch', 'method' => 'keyword'];
        }
        if (preg_match('/\b(book|laptop|notebook)\b/i', $normalized) === 1) {
            return ['type' => 'laptop', 'method' => 'keyword'];
        }
        if (preg_match('/\b(tab|tabs|pad|tablet|ipad)\b/i', $normalized) === 1) {
            return ['type' => 'tablet', 'method' => 'keyword'];
        }

        return ['type' => 'mobile', 'method' => 'default'];
    }

    private function detectSeries(string $modelName, $seriesOptions): ?PhoneSeries
    {
        $normalizedModel = $this->normalized($modelName);
        $matches = collect($seriesOptions)->filter(function (PhoneSeries $series) use ($normalizedModel, $modelName): bool {
            $names = [$series->name_en, $series->name];

            return collect($names)->contains(function (?string $name) use ($normalizedModel, $modelName): bool {
                $normalizedName = $this->normalized($name);

                if ($normalizedName === '') {
                    return false;
                }
                if (strlen($normalizedName) >= 4 && str_contains($normalizedModel, $normalizedName)) {
                    return true;
                }

                return strlen($normalizedName) >= 2
                    && preg_match('/(?<![a-z0-9])'.preg_quote(Str::lower($name), '/').'(?![a-z0-9])/i', $modelName) === 1;
            });
        });

        if ($matches->isEmpty()) {
            return null;
        }

        $longestLength = $matches->map(fn (PhoneSeries $series): int => max(
            strlen($this->normalized($series->name_en)),
            strlen($this->normalized($series->name)),
        ))->max();
        $longestMatches = $matches->filter(fn (PhoneSeries $series): bool => max(
            strlen($this->normalized($series->name_en)),
            strlen($this->normalized($series->name)),
        ) === $longestLength);

        return $longestMatches->count() === 1 ? $longestMatches->first() : null;
    }

    private function uniqueBrandSlug(string $name, string $deviceType): string
    {
        $base = Str::slug($name) ?: 'brand';
        if ($deviceType !== 'mobile') {
            $base .= '-'.$deviceType;
        }
        $slug = $base;
        $suffix = 2;
        while (Brand::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    private function uniqueModelSlug(int $brandId, string $name): string
    {
        $base = Str::slug($name) ?: 'model';
        $slug = $base;
        $suffix = 2;
        while (PhoneModel::query()->where('brand_id', $brandId)->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    private function uniqueSeriesSlug(int $brandId, string $name): string
    {
        $base = Str::slug($name) ?: 'series';
        $slug = $base;
        $suffix = 2;
        while (PhoneSeries::query()->where('brand_id', $brandId)->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
