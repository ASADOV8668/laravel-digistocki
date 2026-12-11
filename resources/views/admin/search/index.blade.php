<x-admin-layout title="مدیریت جستجو">
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-black text-gray-900 dark:text-white">مدیریت جستجوی هوشمند</h2>
            <p class="mt-1 text-xs text-gray-400">کنترل جستجوی مرحله‌ای، مراحل مستقل، مترادف‌ها و وابستگی ویژگی‌ها.</p>
        </div>
    </x-slot>

    <section class="space-y-6">
        <x-admin.feedback />
        @unless ($managementTablesReady)
            <div class="rounded-2xl border border-warning/30 bg-warning/10 p-4 text-sm leading-7 text-warning">
                ساختار جدید مدیریت جستجو هنوز روی این دیتابیس فعال نشده است. فایل Migration آماده است و پس از اجرای آن، فرم‌های نام جایگزین، مترادف‌ها و محدودیت‌ها فعال می‌شوند.
            </div>
        @endunless
        <div class="grid gap-5 lg:grid-cols-3">
            <div class="admin-card p-5 lg:col-span-2">
                <h3 class="font-black text-gray-900 dark:text-white">مسیرهای مرحله‌ای کاتالوگ</h3>
                <p class="mt-2 text-sm leading-7 text-gray-500 dark:text-gray-300">مراحل اختصاصی هر برند را از صفحهٔ کاتالوگ مدیریت کنید. هر مرحله می‌تواند مستقل باشد یا با یک مرحلهٔ والد وابستگی شرطی داشته باشد.</p>
                <a href="{{ route('admin.brands.index', ['device_type' => 'mobile']) }}" class="mt-4 inline-flex rounded-xl bg-primary px-4 py-3 text-sm font-bold text-white">مدیریت مراحل برندها</a>
            </div>
            <form method="POST" action="{{ route('admin.search.settings.update') }}" class="admin-card space-y-4 p-5">
                @csrf @method('PATCH')
                <h3 class="font-black text-gray-900 dark:text-white">تنظیمات عمومی</h3>
                <label class="flex items-center gap-2 text-sm font-bold text-gray-700 dark:text-gray-200">
                    <input type="checkbox" name="search_wizard_enabled" value="1" @checked($searchWizardEnabled)>
                    جستجوی مرحله‌ای فعال باشد
                </label>
                <button class="rounded-xl bg-primary px-4 py-3 text-sm font-bold text-white">ذخیره تنظیمات</button>
            </form>
        </div>

        <div class="admin-card space-y-5 p-5">
            <div>
                <h3 class="font-black text-gray-900 dark:text-white">پیشنهادهای فرهنگ لغت خودکار</h3>
                <p class="mt-1 text-xs leading-6 text-gray-500 dark:text-gray-400">جستجوهای کم‌نتیجه با واژه‌های نزدیک به کاتالوگ بررسی می‌شوند. فقط واژهٔ مشکوک و پیشنهاد متناظر ذخیره می‌شود؛ عبارت کامل جستجو و اطلاعات هویتی ذخیره نمی‌شود. پیشنهادها تا تأیید مدیر در جستجو اثر ندارند.</p>
            </div>
            @unless ($dictionaryCandidatesReady)
                <p class="rounded-xl bg-warning/10 p-4 text-sm text-warning">برای فعال شدن این بخش، migration افزایشی «فرهنگ لغت خودکار» باید اجرا شود.</p>
            @else
                <div class="space-y-3">
                    @forelse ($dictionaryCandidates as $candidate)
                        <div class="rounded-2xl border border-gray-100 p-4 dark:border-gray-800">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-sm">
                                <span class="font-black text-gray-900 dark:text-white"><bdi>{{ $candidate->term }}</bdi> ← <bdi>{{ $candidate->replacement }}</bdi></span>
                                <span class="text-xs text-gray-500 dark:text-gray-400">تکرار {{ number_format($candidate->search_count) }} · {{ number_format($candidate->result_count) }} نتیجه · اطمینان {{ $candidate->confidence }}٪</span>
                            </div>
                            <p class="mb-3 text-xs text-gray-500 dark:text-gray-400">
                                نوع: {{ ['brand' => 'برند', 'model' => 'مدل', 'attribute_value' => 'مقدار ویژگی'][$candidate->target_type] ?? 'کاتالوگ' }}
                                @if($candidate->brand) · {{ $candidate->brand->name }} @endif
                                @if($candidate->phoneModel) · {{ $candidate->phoneModel->name_fa ?: $candidate->phoneModel->name }} @endif
                                @if($candidate->attribute) · {{ $candidate->attribute->name }}: {{ $candidate->attribute_value }} @endif
                                · آخرین مشاهده: {{ $candidate->last_seen_at?->format('Y/m/d H:i') ?: '—' }}
                            </p>
                            <div class="grid gap-3 lg:grid-cols-[1fr_1fr_140px_auto]">
                                <form method="POST" action="{{ route('admin.search.dictionary-candidates.approve', $candidate) }}" class="contents">
                                    @csrf @method('PATCH')
                                    <input name="term" required maxlength="150" class="public-input" aria-label="واژهٔ واردشده" value="{{ $candidate->term }}">
                                    <input name="replacement" required maxlength="150" class="public-input" aria-label="واژهٔ کاتالوگ" value="{{ $candidate->replacement }}">
                                    <input name="priority" type="number" min="0" max="999" class="public-input" aria-label="اولویت" value="50">
                                    <button class="rounded-xl bg-primary px-4 py-3 text-sm font-bold text-white">تأیید و فعال‌سازی</button>
                                </form>
                                <form method="POST" action="{{ route('admin.search.dictionary-candidates.reject', $candidate) }}" class="lg:col-span-4">@csrf @method('PATCH')<button class="text-xs font-bold text-error">رد پیشنهاد</button></form>
                            </div>
                        </div>
                    @empty
                        <p class="rounded-xl bg-gray-50 p-4 text-sm text-gray-500 dark:bg-white/5 dark:text-gray-400">پیشنهاد در انتظار بررسی وجود ندارد. پیشنهادها پس از جستجوی واقعی کاربران و تطبیق واژه با کاتالوگ ساخته می‌شوند.</p>
                    @endforelse
                </div>
            @endunless
        </div>

        <div class="grid gap-6 xl:grid-cols-2">
            <div class="admin-card space-y-5 p-5">
                <div><h3 class="font-black text-gray-900 dark:text-white">نام‌های جایگزین</h3><p class="mt-1 text-xs text-gray-400">مثال: `samsong` → `Samsung`</p></div>
                <form method="POST" action="{{ route('admin.search.aliases.store') }}" class="grid gap-3 sm:grid-cols-2">@csrf
                    <input name="term" required maxlength="150" class="public-input" placeholder="عبارت ورودی">
                    <input name="replacement" required maxlength="150" class="public-input" placeholder="عبارت اصلی / جایگزین">
                    <select name="language" class="public-input"><option value="auto">خودکار</option><option value="fa">فارسی</option><option value="en">انگلیسی</option></select>
                    <select name="target_type" class="public-input"><option value="">بدون اتصال مستقیم</option><option value="brand">برند</option><option value="model">مدل</option><option value="attribute">ویژگی</option><option value="attribute_value">مقدار ویژگی</option></select>
                    <input name="brand_id" type="number" min="1" class="public-input" placeholder="شناسه برند (اختیاری)">
                    <input name="phone_model_id" type="number" min="1" class="public-input" placeholder="شناسه مدل (اختیاری)">
                    <select name="attribute_id" class="public-input"><option value="">ویژگی (اختیاری)</option>@foreach($attributes as $attribute)<option value="{{ $attribute->id }}">{{ $attribute->name }} · {{ $attribute->slug }}</option>@endforeach</select>
                    <input name="attribute_value" maxlength="150" class="public-input" placeholder="مقدار ویژگی (اختیاری)">
                    <input name="priority" type="number" min="0" max="999" value="0" class="public-input" placeholder="اولویت">
                    <label class="flex items-center gap-2 text-xs font-bold"><input type="checkbox" name="is_active" value="1" checked> فعال</label>
                    <button class="rounded-xl bg-primary px-4 py-3 text-sm font-bold text-white sm:col-span-2">افزودن نام جایگزین</button>
                </form>
                <div class="space-y-2 border-t border-gray-100 pt-4 dark:border-gray-800">
                    @forelse ($aliases as $alias)
                        <div class="flex items-center justify-between gap-3 rounded-xl bg-gray-50 p-3 text-sm dark:bg-white/5"><span><b>{{ $alias->term }}</b> ← {{ $alias->replacement }} @if(!$alias->is_active)<small class="text-error">(غیرفعال)</small>@endif</span><form method="POST" action="{{ route('admin.search.aliases.destroy', $alias) }}">@csrf @method('DELETE')<button class="text-xs font-bold text-error">حذف</button></form></div>
                    @empty <p class="text-xs text-gray-400">نام جایگزینی ثبت نشده است.</p> @endforelse
                </div>
            </div>

            <div class="admin-card space-y-5 p-5">
                <div><h3 class="font-black text-gray-900 dark:text-white">مترادف‌ها</h3><p class="mt-1 text-xs text-gray-400">مثال: `حافظه داخلی` ↔ `Storage`</p></div>
                <form method="POST" action="{{ route('admin.search.synonyms.store') }}" class="grid gap-3 sm:grid-cols-2">@csrf
                    <input name="term" required maxlength="150" class="public-input" placeholder="عبارت اصلی">
                    <input name="synonym" required maxlength="150" class="public-input" placeholder="مترادف">
                    <select name="language" class="public-input"><option value="auto">خودکار</option><option value="fa">فارسی</option><option value="en">انگلیسی</option></select>
                    <select name="target_type" class="public-input"><option value="">بدون اتصال مستقیم</option><option value="brand">برند</option><option value="model">مدل</option><option value="attribute">ویژگی</option><option value="attribute_value">مقدار ویژگی</option></select>
                    <input name="brand_id" type="number" min="1" class="public-input" placeholder="شناسه برند (اختیاری)">
                    <input name="phone_model_id" type="number" min="1" class="public-input" placeholder="شناسه مدل (اختیاری)">
                    <select name="attribute_id" class="public-input"><option value="">ویژگی (اختیاری)</option>@foreach($attributes as $attribute)<option value="{{ $attribute->id }}">{{ $attribute->name }} · {{ $attribute->slug }}</option>@endforeach</select>
                    <input name="attribute_value" maxlength="150" class="public-input" placeholder="مقدار ویژگی (اختیاری)">
                    <input name="priority" type="number" min="0" max="999" value="0" class="public-input" placeholder="اولویت">
                    <label class="flex items-center gap-2 text-xs font-bold"><input type="checkbox" name="is_active" value="1" checked> فعال</label>
                    <button class="rounded-xl bg-primary px-4 py-3 text-sm font-bold text-white sm:col-span-2">افزودن مترادف</button>
                </form>
                <div class="space-y-2 border-t border-gray-100 pt-4 dark:border-gray-800">
                    @forelse ($synonyms as $synonym)
                        <div class="space-y-3 rounded-xl bg-gray-50 p-3 text-sm dark:bg-white/5">
                            <div class="flex items-center justify-between gap-3">
                                <span><b>{{ $synonym->term }}</b> ↔ {{ $synonym->synonym }} @if(!$synonym->is_active)<small class="text-error">(غیرفعال)</small>@endif</span>
                                <form method="POST" action="{{ route('admin.search.synonyms.destroy', $synonym) }}">@csrf @method('DELETE')<button class="text-xs font-bold text-error">حذف</button></form>
                            </div>
                            <details>
                                <summary class="cursor-pointer text-xs font-bold text-primary">ویرایش مترادف</summary>
                                <form method="POST" action="{{ route('admin.search.synonyms.update', $synonym) }}" class="mt-3 grid gap-3 sm:grid-cols-2">@csrf @method('PATCH')
                                    <input name="term" required maxlength="150" class="public-input" aria-label="عبارت اصلی" value="{{ $synonym->term }}">
                                    <input name="synonym" required maxlength="150" class="public-input" aria-label="مترادف" value="{{ $synonym->synonym }}">
                                    <select name="language" class="public-input" aria-label="زبان">
                                        <option value="auto" @selected($synonym->language === 'auto')>خودکار</option>
                                        <option value="fa" @selected($synonym->language === 'fa')>فارسی</option>
                                        <option value="en" @selected($synonym->language === 'en')>انگلیسی</option>
                                    </select>
                                    <select name="target_type" class="public-input" aria-label="نوع اتصال">
                                        <option value="" @selected(!$synonym->target_type)>بدون اتصال مستقیم</option>
                                        <option value="brand" @selected($synonym->target_type === 'brand')>برند</option>
                                        <option value="model" @selected($synonym->target_type === 'model')>مدل</option>
                                        <option value="attribute" @selected($synonym->target_type === 'attribute')>ویژگی</option>
                                        <option value="attribute_value" @selected($synonym->target_type === 'attribute_value')>مقدار ویژگی</option>
                                    </select>
                                    <input name="brand_id" type="number" min="1" class="public-input" aria-label="شناسه برند" placeholder="شناسه برند (اختیاری)" value="{{ $synonym->brand_id }}">
                                    <input name="phone_model_id" type="number" min="1" class="public-input" aria-label="شناسه مدل" placeholder="شناسه مدل (اختیاری)" value="{{ $synonym->phone_model_id }}">
                                    <input name="target_id" type="number" min="1" class="public-input" aria-label="شناسه مقصد" placeholder="شناسه مقصد (اختیاری)" value="{{ $synonym->target_id }}">
                                    <select name="attribute_id" class="public-input" aria-label="ویژگی">
                                        <option value="">ویژگی (اختیاری)</option>
                                        @foreach($attributes as $attribute)
                                            <option value="{{ $attribute->id }}" @selected((int) $synonym->attribute_id === (int) $attribute->id)>{{ $attribute->name }} · {{ $attribute->slug }}</option>
                                        @endforeach
                                    </select>
                                    <input name="attribute_value" maxlength="150" class="public-input" aria-label="مقدار ویژگی" placeholder="مقدار کاتالوگ، مثلاً طلایی" value="{{ $synonym->attribute_value }}">
                                    <input name="priority" type="number" min="0" max="999" class="public-input" aria-label="اولویت" value="{{ $synonym->priority }}">
                                    <label class="flex items-center gap-2 text-xs font-bold"><input type="checkbox" name="is_active" value="1" @checked($synonym->is_active)> فعال</label>
                                    <button class="rounded-xl bg-primary px-4 py-3 text-sm font-bold text-white sm:col-span-2">ذخیره ویرایش</button>
                                </form>
                            </details>
                        </div>
                    @empty <p class="text-xs text-gray-400">مترادفی ثبت نشده است.</p> @endforelse
                </div>
            </div>
        </div>

        <div class="admin-card space-y-5 p-5">
            <div><h3 class="font-black text-gray-900 dark:text-white">محدودیت بین مراحل و ویژگی‌ها</h3><p class="mt-1 text-xs text-gray-400">برای نمونه: اگر مقدار حافظه ۲۵۶ بود، فقط پارت‌نامبرهای معتبر را نمایش بده.</p></div>
            <form method="POST" action="{{ route('admin.search.constraints.store') }}" class="grid gap-3 lg:grid-cols-4">@csrf
                <select name="source_step_id" required class="public-input"><option value="">مرحلهٔ شرط</option>@foreach($steps as $step)<option value="{{ $step->id }}">{{ $step->brand?->name }} · {{ $step->attribute?->name ?: $step->step_type }}</option>@endforeach</select>
                <select name="target_step_id" required class="public-input"><option value="">مرحلهٔ مقصد</option>@foreach($steps as $step)<option value="{{ $step->id }}">{{ $step->brand?->name }} · {{ $step->attribute?->name ?: $step->step_type }}</option>@endforeach</select>
                <input name="source_value" maxlength="150" class="public-input" placeholder="مقدار شرط، مثال: 256">
                <input name="allowed_values" maxlength="5000" class="public-input" placeholder="مقادیر مجاز با ویرگول جدا شوند">
                <input name="blocked_values" maxlength="5000" class="public-input" placeholder="مقادیر غیرمجاز با ویرگول جدا شوند">
                <button class="rounded-xl bg-primary px-4 py-3 text-sm font-bold text-white lg:col-span-3">ثبت محدودیت</button>
            </form>
            <div class="overflow-x-auto"><table class="w-full text-right text-sm"><thead><tr class="border-b border-gray-100 dark:border-gray-800"><th class="p-3">شرط</th><th class="p-3">مقصد</th><th class="p-3">مقادیر</th><th class="p-3"></th></tr></thead><tbody>
                @forelse($constraints as $constraint)<tr class="border-b border-gray-100 dark:border-gray-800"><td class="p-3">{{ $constraint->sourceStep?->attribute?->name ?: $constraint->sourceStep?->step_type }} = {{ $constraint->source_value ?: 'همه' }}</td><td class="p-3">{{ $constraint->targetStep?->attribute?->name ?: $constraint->targetStep?->step_type }}</td><td class="p-3">{{ implode('، ', $constraint->allowed_values ?? $constraint->blocked_values ?? []) }}</td><td class="p-3"><form method="POST" action="{{ route('admin.search.constraints.destroy', $constraint) }}">@csrf @method('DELETE')<button class="text-xs font-bold text-error">حذف</button></form></td></tr>@empty<tr><td colspan="4" class="p-5 text-center text-xs text-gray-400">محدودیتی ثبت نشده است.</td></tr>@endforelse
            </tbody></table></div>
        </div>
    </section>
</x-admin-layout>
