<x-admin-layout title="همگام‌سازی کاتالوگ">
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-black text-slate-900">همگام‌سازی کاتالوگ</h2>
            <p class="mt-1 text-xs text-slate-500">دریافت و مقایسهٔ برندها و مدل‌ها با کاتالوگ فعلی</p>
        </div>
    </x-slot>

    <section class="space-y-6">
        <x-admin.feedback />
        <x-admin.catalog-tabs active="sync" />

        <nav class="grid grid-cols-2 gap-2 rounded-2xl border border-slate-200 bg-white/70 p-2 sm:grid-cols-4" aria-label="نوع کالای دیجیتال">
            @foreach (\App\Models\PhoneModel::DEVICE_TYPES as $type => $label)
                <a href="{{ route('admin.catalog.sync.index', ['device_type' => $type]) }}" @if ($selectedDeviceType === $type) aria-current="page" @endif class="rounded-xl px-3 py-3 text-center text-sm {{ $selectedDeviceType === $type ? 'bg-accent font-black text-white shadow-sm' : 'font-bold text-slate-600 hover:bg-slate-100' }}">{{ $label }}</a>
            @endforeach
        </nav>

        <div class="admin-card space-y-3 p-5 text-sm leading-7 text-slate-700">
            <h3 class="font-black text-slate-900">همگام‌سازی {{ \App\Models\PhoneModel::DEVICE_TYPES[$selectedDeviceType] }}</h3>
            <p>پیش‌نمایش برند و مدل فقط برای همین نوع کالا انجام می‌شود. دریافت و مقایسه فقط خواندنی است و هیچ داده‌ای بدون تأیید مدیر ذخیره نمی‌شود.</p>
            <p class="text-xs text-slate-500">نوع مدل از دادهٔ منبع، در صورت وجود، و در غیر این صورت از نام آن پیشنهاد می‌شود. مدیر باید نام فارسی و سری همین نوع را بررسی کند.</p>
        </div>

        @if ($apiBrands->isEmpty() && ! $selectedBrand)
            <div class="admin-card p-5">
                <h3 class="mb-2 font-black text-slate-900">دریافت فهرست برندها</h3>
                <p class="mb-4 text-sm text-slate-500">فهرست برندهای منبع را دریافت می‌کند و فقط با برندهای {{ \App\Models\PhoneModel::DEVICE_TYPES[$selectedDeviceType] }} موجود مقایسه می‌کند.</p>
                <form method="GET" action="{{ route('admin.catalog.sync.preview') }}">
                    <input type="hidden" name="action" value="brands">
                    <input type="hidden" name="device_type" value="{{ $selectedDeviceType }}">
                    <button class="rounded-xl bg-slate-900 px-5 py-3 text-sm font-bold text-white transition hover:bg-accent">دریافت برندها</button>
                </form>
            </div>
        @endif

        @if ($apiBrands->isNotEmpty())
            <div class="admin-card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-5">
                    <div>
                        <h3 class="font-black text-slate-900">برندهای {{ \App\Models\PhoneModel::DEVICE_TYPES[$selectedDeviceType] }} دریافت‌شده</h3>
                        <p class="mt-1 text-xs text-slate-500">{{ number_format($apiBrands->count()) }} برند، تطبیق فقط با برندهای همین نوع کالا</p>
                    </div>
                    <form method="GET" action="{{ route('admin.catalog.sync.preview') }}">
                        <input type="hidden" name="action" value="brands">
                        <input type="hidden" name="device_type" value="{{ $selectedDeviceType }}">
                        <button class="rounded-lg bg-slate-100 px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-200">به‌روزرسانی فهرست</button>
                    </form>
                </div>
                <form method="GET" action="{{ route('admin.catalog.sync.preview') }}" class="grid gap-3 border-b border-slate-100 p-5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
                    <input type="hidden" name="action" value="devices">
                    <input type="hidden" name="device_type" value="{{ $selectedDeviceType }}">
                    <input type="hidden" name="brand_key" id="catalog-sync-brand-key" value="{{ old('brand_key') }}">
                    <label class="block text-sm font-bold text-slate-700">
                        انتخاب برند برای دریافت مدل‌های {{ \App\Models\PhoneModel::DEVICE_TYPES[$selectedDeviceType] }}
                        <select name="brand_id" id="catalog-sync-brand-id" required class="mt-2 block w-full rounded-xl border-slate-200 text-sm" onchange="document.getElementById('catalog-sync-brand-key').value=this.selectedOptions[0]?.dataset.key||'';document.getElementById('catalog-sync-brand-name').value=this.selectedOptions[0]?.dataset.name||''">
                            <option value="">برند را انتخاب کنید</option>
                            @foreach ($apiBrands as $brand)
                                <option value="{{ $brand['id'] }}" data-key="{{ $brand['key'] }}" data-name="{{ $brand['name'] }}" @selected((int) old('brand_id') === $brand['id'])>{{ $brand['name'] }} · {{ number_format($brand['device_count']) }} مدل · {{ $brand['matched_name'] ? 'تطبیق با '.$brand['matched_name'] : 'نیازمند تطبیق برند' }}</option>
                            @endforeach
                        </select>
                    </label>
                    <input type="hidden" name="brand_name" id="catalog-sync-brand-name" value="{{ old('brand_name') }}">
                    <label class="block text-sm font-bold text-slate-700 sm:max-w-36">
                        شمارهٔ صفحه
                        <input type="number" name="page" min="1" value="{{ old('page', 1) }}" class="mt-2 block w-full rounded-xl border-slate-200 text-sm">
                    </label>
                    <button class="rounded-xl bg-accent px-5 py-3 text-sm font-bold text-white sm:col-span-2 sm:justify-self-start">دریافت پیش‌نمایش مدل‌ها</button>
                </form>
            </div>
        @endif

        @if ($selectedBrand)
            <div class="admin-card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-5">
                    <div>
                        <h3 class="font-black text-slate-900">مدل‌های {{ $selectedBrand['name'] }}</h3>
                        <p class="mt-1 text-xs text-slate-500">صفحهٔ {{ number_format($page) }} از {{ number_format($selectedBrand['total_pages']) }} · {{ $selectedBrand['local_match_name'] ? 'برند محلی: '.$selectedBrand['local_match_name'] : 'برای این برند تطبیق محلی پیدا نشد' }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if ($page > 1)
                            <form method="GET" action="{{ route('admin.catalog.sync.preview') }}">
                                <input type="hidden" name="action" value="devices"><input type="hidden" name="device_type" value="{{ $selectedDeviceType }}"><input type="hidden" name="brand_id" value="{{ $selectedBrand['id'] }}"><input type="hidden" name="brand_name" value="{{ $selectedBrand['name'] }}"><input type="hidden" name="brand_key" value="{{ $selectedBrand['key'] }}"><input type="hidden" name="page" value="{{ $page - 1 }}">
                                <button class="rounded-lg bg-slate-100 px-3 py-2 text-xs font-bold text-slate-700">صفحهٔ قبل</button>
                            </form>
                        @endif
                        @if ($page < $selectedBrand['total_pages'])
                            <form method="GET" action="{{ route('admin.catalog.sync.preview') }}">
                                <input type="hidden" name="action" value="devices"><input type="hidden" name="device_type" value="{{ $selectedDeviceType }}"><input type="hidden" name="brand_id" value="{{ $selectedBrand['id'] }}"><input type="hidden" name="brand_name" value="{{ $selectedBrand['name'] }}"><input type="hidden" name="brand_key" value="{{ $selectedBrand['key'] }}"><input type="hidden" name="page" value="{{ $page + 1 }}">
                                <button class="rounded-lg bg-slate-100 px-3 py-2 text-xs font-bold text-slate-700">صفحهٔ بعد</button>
                            </form>
                        @endif
                    </div>
                </div>
                <form method="POST" action="{{ route('admin.catalog.sync.import') }}">
                    @csrf
                    <input type="hidden" name="brand_id" value="{{ $selectedBrand['id'] }}">
                    <input type="hidden" name="brand_name" value="{{ $selectedBrand['name'] }}">
                    <input type="hidden" name="brand_key" value="{{ $selectedBrand['key'] }}">
                    <input type="hidden" name="catalog_device_type" value="{{ $selectedDeviceType }}">
                    <input type="hidden" name="page" value="{{ $page }}">
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[700px] text-right text-sm">
                            <thead class="bg-slate-50 text-xs text-slate-500"><tr><th class="px-4 py-3">افزودن</th><th class="px-5 py-3">مدل</th><th class="px-5 py-3">شناسهٔ منبع</th><th class="px-5 py-3">تطبیق محلی</th><th class="px-5 py-3">نوع کالا، نام فارسی و سری</th></tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse ($apiDevices as $index => $device)
                                    <tr>
                                        <td class="px-4 py-3">
                                            @unless ($device['matched_name'])
                                                <input type="checkbox" name="device_keys[]" value="{{ $device['key'] }}" aria-label="انتخاب {{ $device['name'] }} برای افزودن" class="h-4 w-4 rounded border-slate-300 text-accent focus:ring-accent">
                                            @else
                                                <span class="text-xs text-emerald-700">موجود</span>
                                            @endunless
                                        </td>
                                        <td class="px-5 py-3 font-bold text-slate-800">{{ $device['name'] }}</td>
                                        <td dir="ltr" class="px-5 py-3 text-left text-xs text-slate-500">{{ $device['key'] }}</td>
                                        <td class="px-5 py-3"><span class="rounded-full px-3 py-1 text-xs font-bold {{ $device['matched_name'] ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">{{ $device['matched_name'] ? 'تطبیق با '.$device['matched_name'] : 'تطبیق محلی پیدا نشد · نیازمند بررسی' }}</span></td>
                                        <td class="px-5 py-3">
                                            @unless ($device['matched_name'])
                                                <input type="hidden" name="model_data[{{ $index }}][key]" value="{{ $device['key'] }}">
                                                <input type="hidden" name="model_data[{{ $index }}][device_type]" value="{{ $selectedDeviceType }}">
                                                <div class="min-w-64 space-y-2">
                                                    <p class="text-xs font-bold text-slate-600">نوع کالا: {{ \App\Models\PhoneModel::DEVICE_TYPES[$selectedDeviceType] }} · تشخیص خودکار در این بخش</p>
                                                    <p class="text-xs text-slate-500">پیشنهاد نوع: {{ \App\Models\PhoneModel::DEVICE_TYPES[$device['detected_device_type']] }}@if ($device['device_type_detection_method'] === 'default') · پیش‌فرض سامانه است، لطفاً نوع را بررسی کنید @else · بر اساس واژهٔ مدل @endif</p>
                                                    <label class="block text-xs font-bold text-slate-600">نام فارسی
                                                        <input type="text" name="model_data[{{ $index }}][name_fa]" value="{{ old('model_data.'.$index.'.name_fa') }}" maxlength="100" placeholder="مثلاً شیائومی ۱۶ اولترا" class="mt-1 block w-full rounded-lg border-slate-200 text-sm" autocomplete="off">
                                                    </label>
                                                    <label class="block text-xs font-bold text-slate-600">سری محصول
                                                        <select name="model_data[{{ $index }}][series_choice]" data-series-select class="mt-1 block w-full rounded-lg border-slate-200 text-sm">
                                                            <option value="">انتخاب سری</option>
                                                            @foreach ($localSeries as $series)
                                                                <option value="{{ $series->id }}" @selected((string) old('model_data.'.$index.'.series_choice', $device['detected_series_id']) === (string) $series->id)>{{ $series->name_fa ?: $series->name_en ?: $series->name }}</option>
                                                            @endforeach
                                                            <option value="__new__" @selected(old('model_data.'.$index.'.series_choice', $device['inferred_series_name_en'] ? '__new__' : '') === '__new__')>{{ $device['inferred_series_name_en'] ? 'ساخت خودکار سری '.$device['inferred_series_name_en'] : 'تعریف سری جدید' }}</option>
                                                        </select>
                                                    </label>
                                                    @if ($device['series_detection_failed'])
                                                        @if ($device['inferred_series_name_en'])
                                                            <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs leading-5 text-amber-800">سری موجود نبود. سری «{{ $device['inferred_series_name_en'] }}» به‌صورت خودکار پیشنهاد شده و پس از تأیید مدیر ساخته و به مدل وصل می‌شود.</p>
                                                        @else
                                                            <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs leading-5 text-amber-800">سری مربوط به مدل تعریف نشده است، لطفاً تعریف کنید.</p>
                                                        @endif
                                                    @else
                                                        <p class="text-xs text-emerald-700">سری پیشنهادی به‌صورت خودکار تشخیص داده شد؛ لطفاً آن را بررسی کنید.</p>
                                                    @endif
                                                    <details class="rounded-lg border border-slate-200 p-2" @if (old('model_data.'.$index.'.series_choice', $device['inferred_series_name_en'] ? '__new__' : '') === '__new__') open @endif>
                                                        <summary class="cursor-pointer text-xs font-bold text-slate-600">نام سری جدید (در صورت انتخاب)</summary>
                                                        <input type="text" name="model_data[{{ $index }}][new_series_name_en]" value="{{ old('model_data.'.$index.'.new_series_name_en', $device['inferred_series_name_en']) }}" maxlength="100" placeholder="نام انگلیسی سری" class="mt-2 block w-full rounded-lg border-slate-200 text-sm" autocomplete="off">
                                                        <input type="text" name="model_data[{{ $index }}][new_series_name_fa]" value="{{ old('model_data.'.$index.'.new_series_name_fa', $device['inferred_series_name_fa']) }}" maxlength="100" placeholder="نام فارسی سری" class="mt-2 block w-full rounded-lg border-slate-200 text-sm" autocomplete="off">
                                                    </details>
                                                </div>
                                            @else
                                                <span class="text-xs text-slate-400">برای مدل موجود تغییری لازم نیست</span>
                                            @endunless
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="p-8 text-center text-slate-500">در این صفحه مدلی دریافت نشد.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if ($apiDevices->contains(fn ($device) => ! $device['matched_name']))
                        <div class="space-y-4 border-t border-amber-100 bg-amber-50/60 p-5">
                            <p class="text-xs leading-6 text-amber-900">فقط مدل‌های بخش {{ \App\Models\PhoneModel::DEVICE_TYPES[$selectedDeviceType] }} در این فهرست نمایش داده می‌شوند. برای هر مدل نام فارسی و سری موجود را تعیین کنید؛ اگر سری تازه‌ای می‌سازید، نام فارسی و انگلیسی آن را هر دو وارد کنید. مدل بدون این اطلاعات ذخیره نمی‌شود.</p>
                            <label class="flex items-start gap-3 text-sm font-bold leading-6 text-slate-700">
                                <input type="checkbox" name="confirm_import" value="1" required class="mt-1 h-4 w-4 rounded border-slate-300 text-accent focus:ring-accent">
                                <span>فهرست را بررسی کردم و افزودن مدل‌های انتخاب‌شده و برند متناظر را تأیید می‌کنم.</span>
                            </label>
                            <button class="rounded-xl bg-accent px-5 py-3 text-sm font-bold text-white transition hover:bg-rose-700">تأیید مدیر و افزودن انتخاب‌ها</button>
                        </div>
                    @endif
                </form>
                <p class="border-t border-slate-100 p-4 text-xs leading-6 text-slate-500">تطبیق نام و سری پیشنهادی است. پیش از افزودن، نام فارسی و سری را بررسی کنید. اطلاعات تنها در دستهٔ {{ \App\Models\PhoneModel::DEVICE_TYPES[$selectedDeviceType] }} ثبت می‌شود.</p>
            </div>
        @endif
    </section>
</x-admin-layout>
