<x-admin-layout title="کاتالوگ مدل‌های محصول">
    <x-slot name="header">
        <div class="flex items-center gap-3"><span
                class="flex h-12 w-12 items-center justify-center rounded-2xl bg-accent/10 text-accent"><x-heroicon-o-device-phone-mobile
                    class="h-6 w-6" /></span>
            <div>
                <h2 class="text-xl font-black text-slate-900">کاتالوگ مدل‌های محصول · {{ \App\Models\PhoneModel::DEVICE_TYPES[$deviceType] }}</h2>
                <p class="mt-1 text-xs text-slate-400">مدل‌های دوزبانه را برای جستجو و ثبت آگهی مدیریت کنید.</p>
            </div>
        </div>
    </x-slot>
    <section class="space-y-6"><x-admin.feedback /><x-admin.catalog-tabs active="models" :device-type="$deviceType" />
        <form method="GET" action="{{ route('admin.phone-models.index') }}"
            class="admin-card grid gap-3 p-4 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_180px_180px_auto]"
            x-data="{ brandId: @js((string) request('brand_id')) }">
            <input type="hidden" name="device_type" value="{{ $deviceType }}">
            @include('admin.catalog._search', ['placeholder' => 'جستجوی نام فارسی یا انگلیسی مدل'])
            <select name="brand_id" aria-label="برند" x-model="brandId" @change="$refs.filterSeries.value = ''"
                class="rounded-xl border-slate-200 py-2.5 text-sm focus:border-accent focus:ring-accent">
                <option value="">همه برندها</option>
                @foreach ($brands as $brand)
                    <option value="{{ $brand->id }}" @selected((string) request('brand_id') === (string) $brand->id)>{{ $brand->name }}</option>
                @endforeach
            </select>
            <select name="phone_series_id" aria-label="سری" x-ref="filterSeries"
                class="rounded-xl border-slate-200 py-2.5 text-sm focus:border-accent focus:ring-accent">
                <option value="">همه سری‌ها</option>
                @foreach ($series as $item)
                    <option value="{{ $item->id }}" @selected(request()->integer('phone_series_id') === $item->id)
                        x-show="!brandId || brandId == {{ $item->brand_id }}" :disabled="brandId && brandId != {{ $item->brand_id }}">
                        {{ $item->brand?->name }} · {{ $item->name_fa ?: $item->name }}
                    </option>
                @endforeach
            </select>
            <div class="flex gap-2"><button
                    class="rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white transition hover:bg-accent">جستجو</button>
                @if (request()->hasAny(['q', 'brand_id', 'phone_series_id']))
                    <a href="{{ route('admin.phone-models.index', ['device_type' => $deviceType]) }}"
                        class="rounded-xl bg-slate-100 px-4 py-2.5 text-xs font-bold text-slate-600">پاک‌کردن</a>
                @endif
            </div>
        </form>

        <div class="grid gap-6 xl:grid-cols-[390px_minmax(0,1fr)]">
            <form method="POST" action="{{ route('admin.phone-models.store') }}"
                class="admin-card h-fit space-y-4 p-5" x-data="{ brandId: '' }">@csrf
                <div class="flex items-center gap-2"><span
                        class="flex h-9 w-9 items-center justify-center rounded-xl bg-accent/10 text-accent"><x-heroicon-o-plus
                            class="h-5 w-5" /></span>
                    <div>
                        <h3 class="text-sm font-black text-slate-900">افزودن مدل</h3>
                        <p class="mt-1 text-[11px] text-slate-400">اطلاعات فارسی و انگلیسی مدل را کامل کنید.</p>
                    </div>
                </div>
                <select name="brand_id" required x-model="brandId" @change="$refs.series.value = ''"
                    class="w-full rounded-xl border-slate-200 text-sm focus:border-accent focus:ring-accent">
                    <option value="">برند را انتخاب کنید</option>
                    @foreach ($brands as $brand)
                        <option value="{{ $brand->id }}">{{ $brand->name }} / {{ $brand->name_en }}</option>
                    @endforeach
                </select>
                <input type="hidden" name="device_type" value="{{ $deviceType }}">
                <select name="phone_series_id" x-ref="series" class="w-full rounded-xl border-slate-200 text-sm focus:border-accent focus:ring-accent">
                    <option value="">بدون سری</option>
                    @foreach ($series as $item)
                        <option value="{{ $item->id }}" x-show="brandId == {{ $item->brand_id }}" :disabled="brandId != {{ $item->brand_id }}">{{ $item->brand->name ?? '' }} · {{ $item->name_fa ?: $item->name }}</option>
                    @endforeach
                </select>
                <input name="name" required placeholder="نام داخلی مدل"
                    class="w-full rounded-xl border-slate-200 text-sm focus:border-accent focus:ring-accent">
                <div class="grid gap-2 sm:grid-cols-2"><input name="name_fa" placeholder="نام فارسی، مثل آیفون ۱۵ پرو"
                        class="w-full rounded-xl border-slate-200 text-sm focus:border-accent focus:ring-accent"><input
                        name="name_en" placeholder="iPhone 15 Pro" dir="ltr"
                        class="w-full rounded-xl border-slate-200 text-sm focus:border-accent focus:ring-accent"></div>
                <input name="release_year" type="number" placeholder="سال عرضه"
                    class="w-full rounded-xl border-slate-200 text-sm focus:border-accent focus:ring-accent">
                @include('admin.phone-models._attributes', ['model' => null])
                <button
                    class="w-full rounded-xl bg-slate-900 px-4 py-3 text-sm font-bold text-white transition hover:bg-accent">ذخیره
                    مدل</button>
            </form>

            <div class="admin-card overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-100 p-5">
                    <div>
                        <h3 class="text-sm font-black text-slate-900">فهرست مدل‌ها</h3>
                        <p class="mt-1 text-[11px] text-slate-400">{{ number_format($models->total()) }} مدل در نتیجه
                            جستجو</p>
                    </div><x-heroicon-o-list-bullet class="h-6 w-6 text-slate-300" />
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse ($models as $model)
                        @php($images = $modelImages[$model->id])
                        @php($thumbnail = $images->filter()->first())
                        @php($colorAttribute = $model->attributes->firstWhere('slug', 'color'))
                        @php($modelColors = $colorAttribute?->optionsForModel($model->id) ?? [])
                        <div class="p-5 transition hover:bg-slate-50"
                            x-data="{ preview: '', imageColor: @js(session('image_model') === $model->id ? session('image_color', '') : ''), selectedColor: '' }">
                            <div class="flex items-center justify-between gap-3">
                                <div class="flex min-w-0 items-center gap-3">
                                    <button type="button" aria-label="{{ $thumbnail ? 'بزرگ‌نمایی تصویر مدل' : 'افزودن تصویر مدل' }}"
                                        @click="{{ $thumbnail ? 'preview = $el.dataset.image; $refs.imageDialog.showModal()' : '$refs.modelImages.open = true' }}"
                                        data-image="{{ $thumbnail }}"
                                        class="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-white text-slate-400">
                                        @if ($thumbnail)
                                            <img src="{{ $thumbnail }}" alt="" class="h-full w-full object-contain" loading="lazy">
                                        @else
                                            <x-heroicon-o-photo class="h-6 w-6" />
                                        @endif
                                    </button>
                                    <div class="min-w-0">
                                    <h2 class="font-black text-slate-800">{{ $model->brand->name }}
                                        {{ $model->name_fa ?: $model->name }}</h2>
                                    <p class="mt-1 truncate text-xs text-slate-400">
                                        {{ $model->name_en ?: $model->name }} · {{ \App\Models\PhoneModel::DEVICE_TYPES[$model->device_type] ?? '' }} ·
                                        {{ number_format($model->listings_count) }} آگهی</p>
                                    @if ($modelStorage[$model->id] !== [])
                                        <p class="mt-1 text-xs text-slate-600">
                                            <span class="font-bold">حافظه</span>
                                            <span>{{ \App\Support\PersianNumber::digits(implode('، ', $modelStorage[$model->id])) }} {{ $storageUnit }}</span>
                                        </p>
                                    @endif
                                    @if ($modelColors !== [])
                                        <div class="mt-3 flex flex-wrap items-center gap-2" aria-label="رنگ‌های مدل">
                                            <span class="text-[10px] font-bold text-slate-400">رنگ‌ها:</span>
                                            @foreach ($modelColors as $color)
                                                <button type="button" @click="selectedColor = @js($color)"
                                                    :class="selectedColor === @js($color) ? 'ring-2 ring-accent ring-offset-2' : ''"
                                                    class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1 text-[10px] font-bold text-slate-600 transition hover:border-accent"
                                                    title="انتخاب {{ $color }}" aria-label="انتخاب رنگ {{ $color }}">
                                                    <span class="h-3.5 w-3.5 rounded-full border border-slate-300 shadow-inner"
                                                        style="background-color: {{ \App\Support\ColorPalette::hex($color) }}"></span>
                                                    <span>{{ $color }}</span>
                                                </button>
                                            @endforeach
                                        </div>
                                    @endif
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    @if ($model->listings_count > 0)
                                        <span title="این مدل آگهی دارد و قابل حذف نیست" aria-label="این مدل آگهی دارد و قابل حذف نیست"
                                            class="rounded-lg bg-slate-100 p-2 text-slate-400">
                                            <x-heroicon-o-trash class="h-4 w-4" />
                                        </span>
                                    @else
                                        <form method="POST" action="{{ route('admin.phone-models.destroy', $model) }}"
                                            onsubmit="return confirm('مدل و جستجوهای ذخیره‌شده وابسته به آن برای همیشه حذف شوند؟')">
                                            @csrf @method('DELETE')
                                            <button type="submit" title="حذف مدل" aria-label="حذف مدل"
                                                class="rounded-lg bg-red-50 p-2 text-red-600 hover:bg-red-100">
                                                <x-heroicon-o-trash class="h-4 w-4" />
                                            </button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('admin.phone-models.toggle', $model) }}">
                                        @csrf @method('PATCH')<button
                                            class="rounded-full px-3 py-1.5 text-[11px] font-black transition {{ $model->is_active ? 'bg-success/10 text-success hover:bg-success/20' : 'bg-slate-100 text-slate-500 hover:bg-slate-200' }}">{{ $model->is_active ? 'فعال' : 'غیرفعال' }}</button>
                                    </form>
                                    <details>
                                        <summary
                                            class="cursor-pointer list-none rounded-lg bg-slate-100 p-2 text-slate-500 hover:bg-slate-200"
                                            title="ویرایش مدل"><x-heroicon-o-pencil-square class="h-4 w-4" /></summary>
                                        <form method="POST" action="{{ route('admin.phone-models.update', $model) }}" x-data="{ brandId: '{{ $model->brand_id }}' }"
                                            class="mt-4 space-y-3 rounded-2xl border border-slate-100 bg-slate-50 p-4">
                                            @csrf @method('PATCH')<div class="grid gap-3 sm:grid-cols-2">
                                                <div><label
                                                        class="mb-1 block text-[11px] font-bold text-slate-600">برند</label><select
                                                        name="brand_id" required x-model="brandId" @change="$refs.series.value = ''"
                                                        class="w-full rounded-lg border-slate-200 text-sm focus:border-accent focus:ring-accent">
                                                        @foreach ($brands as $brand)
                                                            <option value="{{ $brand->id }}"
                                                                @selected($model->brand_id === $brand->id)>{{ $brand->name }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div><label class="mb-1 block text-[11px] font-bold text-slate-600">سری</label><select
                                                        name="phone_series_id" x-ref="series" class="w-full rounded-lg border-slate-200 text-sm focus:border-accent focus:ring-accent">
                                                        <option value="">بدون سری</option>
                                                        @foreach ($series as $item)
                                                            <option value="{{ $item->id }}" x-show="brandId == {{ $item->brand_id }}" :disabled="brandId != {{ $item->brand_id }}" @selected($model->phone_series_id === $item->id)>{{ $item->name_fa ?: $item->name }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div><label class="mb-1 block text-[11px] font-bold text-slate-600">سال
                                                        عرضه</label><input name="release_year" type="number"
                                                        value="{{ $model->release_year }}"
                                                        class="w-full rounded-lg border-slate-200 text-sm focus:border-accent focus:ring-accent">
                                                </div>
                                                <div><label class="mb-1 block text-[11px] font-bold text-slate-600">نام
                                                        داخلی</label><input name="name"
                                                        value="{{ $model->name }}" required
                                                        class="w-full rounded-lg border-slate-200 text-sm focus:border-accent focus:ring-accent">
                                                </div>
                                                <div><label class="mb-1 block text-[11px] font-bold text-slate-600">نام
                                                        فارسی</label><input name="name_fa"
                                                        value="{{ $model->name_fa }}"
                                                        class="w-full rounded-lg border-slate-200 text-sm focus:border-accent focus:ring-accent">
                                                </div>
                                                <div class="sm:col-span-2"><label
                                                        class="mb-1 block text-[11px] font-bold text-slate-600">نام
                                                        انگلیسی</label><input name="name_en"
                                                        value="{{ $model->name_en }}" dir="ltr"
                                                        class="w-full rounded-lg border-slate-200 text-sm focus:border-accent focus:ring-accent">
                                                </div>
                                            </div>
                                            @include('admin.phone-models._attributes', ['model' => $model])
                                            <button
                                                class="rounded-lg bg-accent px-4 py-2 text-xs font-bold text-white">ذخیره
                                                تغییرات</button>
                                        </form>
                                    </details>
                                </div>
                            </div>
                            @include('admin.phone-models._images')
                        </div>
                    @empty<div class="p-10 text-center text-sm text-slate-400">مدلی وجود ندارد.</div>
                    @endforelse
                </div>
            </div>
        </div>
        <x-admin.pagination :paginator="$models" route="admin.phone-models.index" :per-page-options="$perPageOptions" />
    </section>
</x-admin-layout>
