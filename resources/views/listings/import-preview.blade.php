@php
    $telegramMedia = $telegramMedia ?? [];
    $evidenceStatusLabels = [
        'confirmed' => 'تأییدشده از متن',
        'suggested' => 'پیشنهادی',
        'ambiguous' => 'مبهم',
        'missing' => 'نامشخص',
        'conflicting' => 'متناقض',
        'manual' => 'انتخاب دستی',
    ];
    $adminImport = request()->routeIs('admin.listing-imports.test.*');
    $mediaUrl = $adminImport
        ? route('admin.listings.media.index', ['user_id' => $seller->id])
        : route('listings.media.index');
    $storeUrl = $adminImport
        ? route('admin.listing-imports.test.store', ['seller' => $seller->id])
        : route('listings.import.store');
@endphp
<x-dynamic-component :component="$adminImport ? 'admin-layout' : 'app-layout'" title="پیش‌نمایش ایمپورت آگهی">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <span class="flex h-11 w-11 items-center justify-center rounded-lg bg-primary-50 text-primary"><x-heroicon-o-check-badge class="h-6 w-6" /></span>
                <div>
                    <p class="text-xs font-bold text-primary">{{ $parser->title }}</p>
                    <h1 class="mt-1 text-xl font-black text-neutral">پیش‌نمایش آگهی‌ها</h1>
                </div>
            </div>
            <span class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-200">{{ count($rows) }} ردیف یکتا</span>
        </div>
    </x-slot>

    @if ($adminImport)
        <p class="px-4 pt-4 text-sm font-bold">فروشنده: {{ $seller->name }}</p>
    @endif
    <section x-data="listingImportPreview(@js($rows), @js($colorOptions), @js($mediaUrl) )" class="space-y-5 px-4 py-6" @if ($adminImport) data-admin-import-test @endif>
        @if ($errors->any())
            <x-flowbite-alert type="danger">{{ $errors->first() }}</x-flowbite-alert>
        @endif
        <form method="POST" action="{{ $storeUrl }}" enctype="multipart/form-data" class="space-y-5">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            @php
                $states = [
                    'new' => 'آگهی جدید',
                    'price_change' => 'تغییر قیمت پیشنهادی',
                    'unchanged' => 'قیمت بدون تغییر',
                    'review' => 'نیاز به بررسی',
                    'unsupported' => 'ثبت نمی‌شود',
                ];
                $counts = collect($rows)->countBy(fn ($row) => $row['inventory_state'] ?? 'new');
            @endphp
            <div class="flex flex-wrap gap-2" aria-label="خلاصهٔ تطبیق موجودی">
                @foreach ($states as $state => $label)
                    @if ($counts->get($state))
                        <span class="rounded-lg bg-slate-100 px-3 py-2 text-sm font-bold text-slate-700 dark:bg-slate-800 dark:text-slate-100">{{ $counts->get($state) }} {{ $label }}</span>
                    @endif
                @endforeach
            </div>
            @if (!empty($unmatchedListings))
                <details class="rounded-lg border border-slate-200 p-4 dark:border-slate-700">
                    <summary class="cursor-pointer text-sm font-bold">آگهی‌های فعالی که در این لیست پیدا نشدند ({{ count($unmatchedListings) }})</summary>
                    <p class="mt-2 text-xs text-slate-500">موجودی این آگهی‌ها را جداگانه بررسی کنید. وضعیت آن‌ها با ایمپورت تغییر نمی‌کند.</p>
                    <ul class="mt-2 list-disc space-y-1 pr-5 text-sm">
                        @foreach ($unmatchedListings as $missing)
                            <li><a class="font-bold text-primary" href="{{ route('listings.edit', $missing['id']) }}">{{ $missing['title'] }}</a> <span class="text-xs text-slate-500">#{{ $missing['id'] }}</span></li>
                        @endforeach
                    </ul>
                </details>
            @endif
            <div class="{{ $adminImport ? 'admin-import-glass-surface' : 'rounded-lg bg-white shadow-sm dark:bg-slate-900' }} flex flex-wrap items-end gap-4 p-4">
                <div class="min-w-[220px] flex-1">
                    <label for="preview-listing-date" class="mb-2 block text-sm font-bold text-neutral dark:text-slate-100">تاریخ شمسی آگهی</label>
                    <input id="preview-listing-date" type="text" name="listing_date" dir="ltr" required maxlength="10" placeholder="۱۴۰۵/۰۹/۰۵"
                        value="{{ old('listing_date', \App\Support\PersianNumber::digits(\App\Support\PersianDate::format($listingDate))) }}"
                        class="w-full rounded-lg border-slate-200 text-sm focus:border-primary focus:ring-primary dark:border-slate-700 dark:bg-slate-800">
                </div>
                <p class="text-xs leading-6 text-slate-500 dark:text-slate-400">مقادیر تشخیص‌داده‌شده را بررسی کنید و هر فیلدی را که لازم است اصلاح کنید. ردیف‌های خاکستری ثبت نمی‌شوند.</p>
            </div>

            <div class="space-y-4">
                @foreach ($rows as $index => $row)
                    @php
                        $state = $row['inventory_state'] ?? ($row['supported'] ? 'new' : 'unsupported');
                    @endphp
                    <article class="{{ $adminImport ? 'admin-import-glass-row' : 'rounded-lg border '.($row['supported'] ? 'border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900' : 'border-slate-200 bg-slate-50 opacity-75 dark:border-slate-800 dark:bg-slate-900/60').' shadow-sm' }} p-3" @if ($adminImport) data-import-supported="{{ $row['supported'] ? 'true' : 'false' }}" @endif>
                        <input type="hidden" name="rows[{{ $index }}][enabled]" :value="rows[{{ $index }}].supported ? 1 : 0">
                        <input type="hidden" name="rows[{{ $index }}][price]" :value="rows[{{ $index }}].price">
                        <input type="hidden" name="rows[{{ $index }}][price_unit]" :value="rows[{{ $index }}].price_unit || ''">
                        <input type="hidden" name="rows[{{ $index }}][color]" :value="rows[{{ $index }}].color || ''">
                        <input type="hidden" name="media_ids[{{ $index }}]" :value="rows[{{ $index }}].media_id || ''">
                        @php
                            $rowErrors = collect($errors->get("rows.$index.*"))->flatten()->merge($errors->get("uploads.$index"))->unique();
                            $detectedIssues = collect($row['issues'] ?? [])->filter()->values();
                        @endphp
                        @if ($detectedIssues->isNotEmpty() || $rowErrors->isNotEmpty())
                            <div role="alert" x-show="rows[{{ $index }}].action !== 'skip' && (visibleIssues(rows[{{ $index }}]).length || {{ $rowErrors->isNotEmpty() ? 'true' : 'false' }})" class="mb-3 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                                <p class="font-bold">ردیف {{ \App\Support\PersianNumber::digits($index + 1) }} · {{ $row['model_name'] }}</p>
                                <p x-show="issueFields(rows[{{ $index }}]).length" class="mt-1 font-bold">فیلدهای نیازمند اصلاح: <span x-text="issueFields(rows[{{ $index }}]).join('، ')"></span></p>
                                <template x-for="issue in visibleIssues(rows[{{ $index }}])" :key="issue">
                                    <p class="mt-1" x-text="issue"></p>
                                </template>
                                @foreach ($rowErrors as $rowError)
                                    <p class="mt-1">{{ $rowError }}</p>
                                @endforeach
                            </div>
                        @endif
                        @if (!empty($row['field_evidence']))
                            <details class="mb-3 rounded-lg border border-slate-200/80 bg-white/70 p-3 text-xs dark:border-slate-700 dark:bg-slate-900/50">
                                <summary class="cursor-pointer font-bold text-slate-700 dark:text-slate-200">
                                    جزئیات تشخیص · امتیاز راهنمای بازبینی {{ $row['confidence_score'] ?? 0 }} از ۱۰۰
                                    <span class="font-normal text-slate-500">(امتیاز آماری احتمال نیست)</span>
                                </summary>
                                <div class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                    @foreach ($row['field_evidence'] as $field => $evidence)
                                        <div class="rounded-md bg-slate-50 p-2 dark:bg-slate-800">
                                            <p class="font-bold">{{ ['model' => 'مدل', 'price' => 'قیمت', 'storage' => 'حافظه', 'battery_health' => 'سلامت باتری', 'color' => 'رنگ', 'registration_status' => 'رجیستری', 'repair_status' => 'تعمیرات'][$field] ?? $field }} · {{ $evidenceStatusLabels[$evidence['status'] ?? 'missing'] ?? 'نامشخص' }} · {{ $evidence['score'] }}/۱۰۰</p>
                                            <p class="mt-1 text-slate-600 dark:text-slate-300">{{ $evidence['method'] }}</p>
                                            @if (!empty($evidence['source']))
                                                <p class="mt-1 break-words text-slate-500" dir="auto">شاهد: {{ $evidence['source'] }}</p>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </details>
                        @endif
                        <div class="min-w-0">
                            <div class="flex items-start gap-3">
                                <div class="flex w-20 shrink-0 flex-col items-center gap-1.5">
                                    <template x-if="rows[{{ $index }}].media_url"><img :src="rows[{{ $index }}].media_url" alt="" class="h-16 w-16 rounded-lg object-cover"></template>
                                    <template x-if="!rows[{{ $index }}].media_url"><div class="flex h-16 w-16 items-center justify-center rounded-lg bg-slate-200 text-slate-400 dark:bg-slate-700"><x-heroicon-o-photo class="h-6 w-6" /></div></template>
                                    <button type="button" @click="openMedia({{ $index }})" class="inline-flex items-center gap-1 rounded-md bg-slate-100 px-2 py-1 text-[10px] font-bold text-primary dark:bg-slate-800"><x-heroicon-o-photo class="h-3.5 w-3.5" />انتخاب</button>
                                    <label class="cursor-pointer text-center text-[10px] font-bold text-slate-500"><input type="file" name="uploads[{{ $index }}]" accept="image/*" capture="environment" class="sr-only" @change="uploadName({{ $index }}, $event)">تصویر جدید<span x-show="rows[{{ $index }}].upload_name" x-text="rows[{{ $index }}].upload_name" class="mt-0.5 block max-w-[78px] truncate text-primary"></span></label>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-start justify-between gap-2">
                                        <div class="min-w-0">
                                        <span class="mb-2 inline-flex rounded-full px-2.5 py-1 text-[11px] font-black {{ $state === 'new' ? 'bg-success/10 text-success' : 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-200' }}">{{ $states[$state] }}</span>
                                            <h2 class="truncate text-left text-base font-black text-neutral dark:text-slate-100" dir="auto" x-text="previewTitle(rows[{{ $index }}])">{{ $row['brand_name'] }} {{ $row['model_name'] }}</h2>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            @if ($telegramMedia !== [] && $row['supported'])
                                @php
                                    $selectedTelegramMedia = (array) old('telegram_media.'.$index, []);
                                    $telegramMediaGroups = [
                                        'image' => ['label' => 'عکس', 'items' => collect($telegramMedia)->where('kind', 'image')->values()],
                                        'video' => ['label' => 'ویدیو', 'items' => collect($telegramMedia)->where('kind', 'video')->values()],
                                    ];
                                @endphp
                                <div class="{{ $adminImport ? 'admin-import-glass-media' : 'rounded-xl border border-info/20 bg-info/5' }} mt-3 p-3">
                                    <p class="text-xs font-black text-info">رسانه‌های مربوط به {{ $row['brand_name'] }} {{ $row['model_name'] }}</p>
                                    <p class="mt-1 text-[11px] leading-5 text-slate-500">عکس نمونهٔ مدل به‌صورت پیش‌فرض حفظ می‌شود. فقط عکس یا ویدیویی را که برای همین ردیف است علامت بزنید؛ انتخاب عکس تلگرام عکس نمونه را جایگزین می‌کند و ویدیو جداگانه به گالری کارت آگهی افزوده می‌شود.</p>
                                    <div class="mt-3 space-y-2">
                                        @foreach ($telegramMediaGroups as $kind => $group)
                                            @if ($group['items']->isNotEmpty())
                                                <details open class="{{ $adminImport ? 'admin-import-glass-media-group' : 'rounded-lg border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900' }} p-2">
                                                    <summary class="cursor-pointer text-xs font-black text-primary">نمایش {{ $group['label'] }} آگهی ({{ $group['items']->count() }})</summary>
                                                    <div class="mt-3 grid gap-2 sm:grid-cols-2">
                                                        @foreach ($group['items'] as $telegramItem)
                                                            <div class="{{ $adminImport ? 'admin-import-glass-media-item' : 'min-w-0 rounded-lg border border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800' }} min-w-0 p-2">
                                                                @if ($kind === 'video')
                                                                    <video class="max-h-48 w-full rounded bg-black" controls preload="none" playsinline>
                                                                        <source src="{{ $telegramItem['url'] }}" type="{{ $telegramItem['mime_type'] }}">
                                                                    </video>
                                                                @else
                                                                    <a href="{{ $telegramItem['url'] }}" target="_blank" rel="noopener" aria-label="نمایش عکس {{ $telegramItem['name'] }} در اندازهٔ اصلی">
                                                                        <img src="{{ $telegramItem['url'] }}" alt="{{ $telegramItem['name'] }}" loading="lazy" class="max-h-48 w-full rounded bg-slate-100 object-contain">
                                                                    </a>
                                                                @endif
                                                                <label class="mt-2 flex min-w-0 items-center gap-2 text-xs font-bold">
                                                                    <input type="checkbox" name="telegram_media[{{ $index }}][]" value="{{ $telegramItem['index'] }}" @checked(in_array((string) $telegramItem['index'], array_map('strval', $selectedTelegramMedia), true)) class="rounded border-slate-300 text-primary focus:ring-primary">
                                                                    <span class="min-w-0 truncate">پیوست به این آگهی · {{ $telegramItem['name'] }}</span>
                                                                </label>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </details>
                                            @endif
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                                @php
                                    $actions = ['skip' => 'رد کردن'];
                                    $actions['new'] = isset($row['inventory_match']) ? 'ثبت آگهی جدید با همین مشخصات' : 'ثبت آگهی جدید';
                                    if ($row['supported'] && isset($row['inventory_match'])) {
                                        $actions['update'] = 'به‌روزرسانی قیمت آگهی موجود';
                                    }
                                    $selectedAction = old("rows.$index.action", match ($state) {
                                        'price_change' => 'update',
                                        'new' => 'new',
                                        default => 'skip',
                                    });
                                @endphp
                                <fieldset class="mt-3 flex flex-wrap gap-3 text-sm">
                                    <legend class="mb-1 text-xs font-bold text-slate-500">عملیات این ردیف</legend>
                                    @foreach ($actions as $action => $label)
                                        <label class="inline-flex items-center gap-1.5">
                                            <input type="radio" name="rows[{{ $index }}][action]" value="{{ $action }}" @checked($selectedAction === $action) x-model="rows[{{ $index }}].action" @disabled(! $row['supported'] && empty($row['model_candidates']) && $action !== 'skip') class="border-slate-300 text-primary focus:ring-primary">
                                            {{ $label }}
                                        </label>
                                    @endforeach
                                </fieldset>
                                @if (isset($row['inventory_match']))
                                    <p class="mt-2 text-xs text-slate-500">{{ $row['inventory_match']['title'] }} #{{ $row['inventory_match']['id'] }}، قیمت فعلی {{ $row['inventory_match']['price_on_request'] ? 'تماس بگیرید' : number_format($row['inventory_match']['price']) . ' تومان' }}</p>
                                    <p class="mt-1 text-xs text-slate-500">با انتخاب ثبت آگهی جدید، توضیحات و رسانه‌های آگهی موجود قابل استفاده‌اند و آگهی قبلی تغییر نمی‌کند.</p>
                                @elseif ($state === 'review')
                                    <p class="mt-2 text-xs text-slate-500">برای تطبیق مطمئن، مشخصات کافی نیست یا چند گوشی مشابه پیدا شد.</p>
                                    @foreach ($row['inventory_candidates'] ?? [] as $candidate)
                                        <p class="mt-1 text-xs text-slate-500">
                                            {{ $candidate['title'] }} · #{{ $candidate['id'] }}
                                            @if ($candidate['differences'])
                                                · تفاوت یا اطلاعات ناقص: {{ implode('، ', $candidate['differences']) }}
                                            @endif
                                        </p>
                                    @endforeach
                                @endif
                                @if (!empty($row['model_candidates']))
                                    <div class="mb-3 rounded-xl border border-amber-200 bg-amber-50/80 p-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-100">
                                        <p class="font-bold">مدل‌های نزدیک برای بررسی</p>
                                        <label class="mt-2 block text-xs font-bold">انتخاب مدل درست
                                            <select name="rows[{{ $index }}][suggested_model_id]" x-model="rows[{{ $index }}].suggested_model_id" @change="selectSuggestedModel({{ $index }})" class="mt-1 w-full rounded-lg border-amber-300 bg-white text-sm text-slate-900">
                                                <option value="">هنوز انتخاب نشده</option>
                                                @foreach ($row['model_candidates'] as $candidate)
                                                    <option value="{{ $candidate['phone_model_id'] }}">{{ $candidate['name'] }} · شباهت متنی {{ $candidate['score'] }} از ۱۰۰</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <p class="mt-1 text-xs">این امتیاز احتمال صحت نیست و سیستم مدل مبهم را خودکار انتخاب نکرده است.</p>
                                    </div>
                                @endif
                            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                    <label class="block"><span class="mb-2 block text-xs font-bold text-slate-500">پارت نامبر</span><input type="text" dir="ltr" name="rows[{{ $index }}][part_number]" value="{{ old("rows.$index.part_number", $row['part_number'] ?? '') }}" class="w-full rounded-lg border-slate-200 text-sm dark:border-slate-700 dark:bg-slate-800"></label>
                                    <div>
                                        <label class="block"><span class="mb-1 block text-xs font-bold text-slate-500">قیمت (تومان)</span><input type="text" inputmode="numeric" dir="ltr" x-model="rows[{{ $index }}].price" :disabled="rows[{{ $index }}].price_on_request" class="w-full rounded-lg border-slate-200 text-sm focus:border-primary focus:ring-primary disabled:opacity-50 dark:border-slate-700 dark:bg-slate-800"></label>
                                        @if (!empty($row['price_unit_confirmation_required']))
                                            <label class="mt-2 block text-xs font-bold text-amber-800">واحد مبلغ این ردیف مشخص نیست
                                                <select name="rows[{{ $index }}][price_unit_choice]" x-model="rows[{{ $index }}].price_unit_choice" @change="applyPriceUnit({{ $index }})" class="mt-1 w-full rounded-lg border-amber-300 text-sm">
                                                    <option value="">واحد را انتخاب کنید</option>
                                                    <option value="toman">تومان</option>
                                                    <option value="thousand_toman">هزار تومان</option>
                                                    <option value="million_toman">میلیون تومان</option>
                                                    <option value="rial">ریال</option>
                                                </select>
                                            </label>
                                            <label class="mt-2 inline-flex items-center gap-2 text-xs font-bold text-amber-900">
                                                <input type="checkbox" name="rows[{{ $index }}][price_unit_confirmed]" value="1" x-model="rows[{{ $index }}].price_unit_confirmed" :required="rows[{{ $index }}].action !== 'skip' && !rows[{{ $index }}].price_on_request" class="rounded border-amber-400 text-primary">
                                                واحد و مبلغ نمایش‌داده‌شده را تأیید می‌کنم
                                            </label>
                                        @elseif (!empty($row['price_unit_label']))
                                            <p class="mt-1 text-xs text-slate-500">{{ $row['price_unit_label'] }}</p>
                                        @endif
                                        @if (app(\App\Services\SystemOptions::class)->allowContactPrice())
                                            <input type="hidden" name="rows[{{ $index }}][price_on_request]" value="0">
                                            <label class="mt-2 inline-flex items-center gap-2 text-xs font-bold">
                                                <input type="checkbox" name="rows[{{ $index }}][price_on_request]" value="1" x-model="rows[{{ $index }}].price_on_request" class="rounded border-slate-300 text-primary"> تماس بگیرید
                                            </label>
                                        @else
                                            <input type="hidden" name="rows[{{ $index }}][price_on_request]" value="0">
                                        @endif
                                    </div>
                                    <label class="block"><span class="mb-2 block text-xs font-bold text-slate-500">توضیحات</span><textarea rows="3" name="rows[{{ $index }}][description]" class="w-full rounded-lg border-slate-200 text-sm focus:border-primary focus:ring-primary dark:border-slate-700 dark:bg-slate-800">{{ old("rows.$index.description", $row['inventory_match']['description'] ?? $row['description']) }}</textarea></label>
                            </div>
                                <div x-show="rows[{{ $index }}].attribute_definitions.length" class="mt-4 grid gap-3 sm:grid-cols-2">
                                    <template x-for="attribute in visibleAttributes(rows[{{ $index }}])" :key="`import-attribute-${attribute.id}`">
                                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 dark:border-slate-700 dark:bg-slate-800/70">
                                            <div class="mb-2 flex items-center justify-between gap-2">
                                                <span class="text-xs font-black text-neutral dark:text-slate-100" x-text="attribute.name"></span>
                                                <span x-show="attribute.unit" class="text-[10px] font-bold text-slate-400" x-text="attribute.unit"></span>
                                            </div>
                                            <template x-if="attribute.slug === 'registered' && attribute.type === 'boolean'">
                                                <div role="group" aria-label="وضعیت رجیستری" class="flex flex-wrap items-center gap-1.5">
                                                    <template x-for="option in [{value: '1', text: 'رجیستر شده'}, {value: '0', text: 'رجیستر نشده'}, {value: '', text: 'نامشخص'}]" :key="option.value">
                                                        <button type="button"
                                                            @click="setAttributeValue({{ $index }}, attribute, option.value)"
                                                            :aria-pressed="(attributeValue(rows[{{ $index }}], attribute) === option.value).toString()"
                                                            :class="attributeValue(rows[{{ $index }}], attribute) === option.value ? 'border-primary bg-primary text-white' : 'border-slate-200 bg-white text-slate-600 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-200'"
                                                            class="rounded-lg border px-2.5 py-1.5 text-xs font-bold" x-text="option.text"></button>
                                                    </template>
                                                </div>
                                            </template>
                                            <template x-if="attribute.slug !== 'registered' && attribute.type === 'boolean'">
                                                <button type="button"
                                                    @click="setAttributeValue({{ $index }}, attribute, attributeValue(rows[{{ $index }}], attribute) === '1' ? '' : '1')"
                                                    :aria-pressed="(attributeValue(rows[{{ $index }}], attribute) === '1').toString()"
                                                    :class="attributeValue(rows[{{ $index }}], attribute) === '1' ? 'border-primary bg-primary text-white shadow-sm' : 'border-slate-200 bg-white text-slate-600 hover:border-primary/50 hover:bg-primary-50 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-200'"
                                                    class="rounded-lg border px-3 py-1.5 text-xs font-bold transition">
                                                    دارد
                                                </button>
                                            </template>
                                            <template x-if="attribute.type !== 'boolean' && attribute.options.length">
                                                <div class="flex max-h-28 flex-wrap gap-1.5 overflow-y-auto">
                                                    <template x-for="option in attribute.options" :key="`${attribute.id}-${option}`">
                                                        <button type="button"
                                                            @click="toggleAttribute({{ $index }}, attribute, option)"
                                                            :aria-pressed="isAttributeSelected(rows[{{ $index }}], attribute, option).toString()"
                                                            :class="isAttributeSelected(rows[{{ $index }}], attribute, option) ? 'border-primary bg-primary text-white shadow-sm' : 'border-slate-200 bg-white text-slate-600 hover:border-primary/50 hover:bg-primary-50 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-200'"
                                                            class="rounded-lg border px-2.5 py-1.5 text-xs font-bold transition">
                                                            <span x-text="attribute.slug === 'color' ? option : (attribute.option_labels?.[option] || option)"></span>
                                                            <span x-show="attribute.unit && attribute.slug !== 'color' && (attribute.slug !== 'storage' || /^\d+$/.test(option))" x-text="attribute.unit"></span>
                                                        </button>
                                                    </template>
                                                </div>
                                            </template>
                                            <template x-if="attribute.type !== 'boolean' && (!attribute.options.length || ['storage', 'battery_health', 'color'].includes(attribute.slug))">
                                                <input type="text" :aria-label="attribute.name"
                                                    :inputmode="['storage', 'battery_health'].includes(attribute.slug) ? 'numeric' : 'text'"
                                                    :value="attributeValue(rows[{{ $index }}], attribute)"
                                                    @input="setAttributeValue({{ $index }}, attribute, $event.target.value)"
                                                    class="mt-2 w-full rounded-lg border-slate-200 text-sm focus:border-primary focus:ring-primary dark:border-slate-700 dark:bg-slate-900">
                                            </template>
                                            <template x-if="attribute.type === 'multi_select'">
                                                <template x-for="value in attributeValues(rows[{{ $index }}], attribute)" :key="`${attribute.id}-hidden-${value}`">
                                                    <input type="hidden" :name="`rows[{{ $index }}][attributes][${attribute.id}][]`" :value="value">
                                                </template>
                                            </template>
                                            <template x-if="attribute.type !== 'multi_select'">
                                                <input type="hidden" :name="`rows[{{ $index }}][attributes][${attribute.id}]`" :value="attributeValue(rows[{{ $index }}], attribute)">
                                            </template>
                                        </div>
                                    </template>
                                </div>
                                <p class="mt-3 rounded-lg bg-slate-50 p-3 text-xs leading-6 text-slate-500 dark:bg-slate-800 dark:text-slate-300" dir="ltr">{{ $row['raw'] }}</p>
                            </div>
                    </article>
                @endforeach
            </div>
            <button class="w-full rounded-lg bg-primary px-5 py-4 text-sm font-black text-white shadow-lg shadow-primary/20 transition hover:bg-primary-600">اعمال عملیات انتخاب‌شده</button>
        </form>

        <div x-show="mediaOpen" x-cloak class="fixed inset-0 z-[80] flex items-end justify-center bg-slate-950/60 p-4 sm:items-center" @keydown.escape.window="mediaOpen = false">
            <div @click.outside="mediaOpen = false" class="max-h-[85vh] w-full max-w-2xl overflow-hidden rounded-lg bg-white shadow-2xl dark:bg-slate-900">
                <div class="flex items-center justify-between border-b border-slate-100 p-4 dark:border-slate-800"><h2 class="font-black text-neutral dark:text-white">انتخاب از رسانه‌های قبلی</h2><button type="button" @click="mediaOpen = false" class="rounded-lg p-2 text-slate-400 hover:bg-slate-100"><x-heroicon-o-x-mark class="h-5 w-5" /></button></div>
                <div class="grid max-h-[60vh] grid-cols-3 gap-3 overflow-y-auto p-4 sm:grid-cols-5"><template x-for="media in mediaItems" :key="media.id"><button type="button" @click="selectMedia(media)" class="overflow-hidden rounded-lg border-2 border-transparent bg-slate-50 p-1 hover:border-primary dark:bg-slate-800"><img :src="media.thumbnail_url || media.url" alt="" class="aspect-square w-full rounded object-cover"></button></template><p x-show="!mediaItems.length" class="col-span-full py-10 text-center text-sm text-slate-500">رسانه‌ای پیدا نشد.</p></div>
            </div>
        </div>
    </section>

    @push('scripts')
        <script>
            function listingImportPreview(initialRows, colorOptions, mediaEndpoint) {
                return {
                    rows: initialRows.map(row => ({...row, action: row.action || (row.inventory_state === 'price_change' ? 'update' : row.inventory_state === 'new' ? 'new' : 'skip'), attributes: row.attributes || {}, attribute_definitions: row.attribute_definitions || [], media_id: row.media_id || null, media_url: row.media_url || '', upload_name: '', suggested_model_id: row.suggested_model_id || '', price_unit_choice: row.price_unit_choice || '', price_unit_confirmed: Boolean(row.price_unit_confirmed)})),
                    colorOptions, mediaEndpoint, mediaItems: [], mediaOpen: false, activeRow: null,
                    init() {
                        this.rows.forEach((row, index) => {
                            if (row.suggested_model_id) this.selectSuggestedModel(index);
                        });
                    },
                    visibleIssues(row) {
                        const color = row.attribute_definitions.find(attribute => attribute.slug === 'color');
                        return (row.issues || []).filter(issue => !(color && issue.includes('رنگ') && this.attributeValue(row, color)));
                    },
                    issueFields(row) {
                        return [...new Set(this.visibleIssues(row).map(issue =>
                            issue.includes('مدل') ? 'مدل' : issue.includes('رنگ') || issue.includes('ایموجی') ? 'رنگ' :
                            issue.includes('قیمت') ? 'قیمت' : issue.includes('حافظه') ? 'حافظه' :
                            issue.includes('تصویر') ? 'تصویر' : issue.includes('رجیستر') ? 'وضعیت رجیستری' : 'اطلاعات محصول'
                        ))];
                    },
                    previewTitle(row) {
                        const storage = row.attribute_definitions.find(attribute => attribute.slug === 'storage');
                        const values = {...row.attributes};
                        const terabytes = storage && /^(\d+)\s*(?:tb?|ترابایت)$/i.exec(values[storage.id]);
                        if (terabytes) values[storage.id] = Number(terabytes[1]) * 1024;

                        return window.listingTitleGenerator.generate({
                            models: [{id: row.phone_model_id, label: row.model_name, secondary: row.model_name}],
                            modelId: row.phone_model_id,
                            definitions: row.attribute_definitions,
                            rows: Object.entries(values).map(([attributeId, value]) => ({attributeId, value})),
                            language: @js(app(\App\Services\SystemOptions::class)->listingTitleLanguage()),
                            brandName: row.brand_name,
                            partNumber: row.part_number || '',
                        }) || [row.brand_name, row.model_name].filter(Boolean).join(' ');
                    },
                    visibleAttributes(row) {
                        const hasRegistrationStatus = row.attribute_definitions.some(attribute => attribute.slug === 'registration_status');
                        return row.attribute_definitions.filter(attribute => !hasRegistrationStatus || attribute.slug !== 'registered');
                    },
                    attributeValues(row, attribute) {
                        const value = row.attributes?.[attribute.id] ?? '';
                        return Array.isArray(value) ? value.map(String) : (value === '' || value === null ? [] : [String(value)]);
                    },
                    attributeValue(row, attribute) {
                        return this.attributeValues(row, attribute)[0] || '';
                    },
                    isAttributeSelected(row, attribute, option) {
                        return this.attributeValues(row, attribute).includes(String(option));
                    },
                    setAttributeValue(index, attribute, value) {
                        const row = this.rows[index];
                        row.attributes = {...row.attributes, [attribute.id]: value};
                        if (attribute.slug === 'color' && !row.media_id && !row.upload_name) {
                            row.media_url = row.color_image_urls?.[String(value)] || '';
                        }
                    },
                    applyPriceUnit(index) {
                        const row = this.rows[index];
                        const amount = Number(row.price_raw_amount || 0);
                        const multiplier = {toman: 1, thousand_toman: 1000, million_toman: 1000000, rial: 0.1}[row.price_unit_choice];
                        if (Number.isFinite(amount) && multiplier) {
                            row.price = String(Math.floor(amount * multiplier));
                        }
                    },
                    selectSuggestedModel(index) {
                        const row = this.rows[index];
                        const candidate = (row.model_candidates || []).find(item => String(item.phone_model_id) === String(row.suggested_model_id));
                        if (!candidate) return;
                        const details = row.model_candidate_details?.[String(candidate.phone_model_id)];
                        if (!details) return;
                        row.model_name = details.model_name;
                        row.brand_name = details.brand_name;
                        row.brand_id = details.brand_id;
                        row.phone_model_id = Number(details.phone_model_id);
                        row.manual_model_candidate_id = Number(candidate.phone_model_id);
                        row.attributes = {};
                        row.attribute_definitions = details.attribute_definitions || [];
                        row.color_image_urls = details.color_image_urls || {};
                        row.media_url = details.media_url || '';
                        row.default_image_source = details.default_image_source || '';
                        row.action = 'new';
                        row.supported = true;
                    },
                    toggleAttribute(index, attribute, option) {
                        const row = this.rows[index];
                        const current = this.attributeValues(row, attribute);
                        const normalized = String(option);
                        const values = attribute.type === 'multi_select'
                            ? (current.includes(normalized) ? current.filter(value => value !== normalized) : [...current, normalized])
                            : [normalized];
                        this.setAttributeValue(index, attribute, attribute.type === 'multi_select' ? values : values[0]);
                    },
                    async openMedia(index) {
                        this.activeRow = index; this.mediaOpen = true;
                        if (this.mediaItems.length) return;
                        const response = await fetch(mediaEndpoint, {headers: {'Accept': 'application/json'}});
                        if (response.ok) this.mediaItems = (await response.json()).media || [];
                    },
                    selectMedia(media) {
                        this.rows[this.activeRow].media_id = media.id;
                        this.rows[this.activeRow].media_url = media.thumbnail_url || media.url;
                        this.mediaOpen = false;
                    },
                    uploadName(index, event) {
                        this.rows[index].media_id = null; this.rows[index].media_url = '';
                        this.rows[index].upload_name = event.target.files[0]?.name || '';
                    }
                };
            }
        </script>
    @endpush
</x-dynamic-component>
