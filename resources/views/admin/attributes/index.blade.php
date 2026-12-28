<x-admin-layout title="ویژگی‌های محصول">
    <x-slot name="header">
        <div class="flex items-center gap-3"><span
                class="flex h-12 w-12 items-center justify-center rounded-2xl bg-accent/10 text-accent"><x-heroicon-o-adjustments-horizontal
                    class="h-6 w-6" /></span>
            <div>
                <h2 class="text-xl font-black text-slate-900">ویژگی‌های پویا</h2>
                <p class="mt-1 text-xs text-slate-400">فیلدهای قابل فیلتر و مشخصات موردنیاز آگهی‌ها را تنظیم کنید.</p>
            </div>
        </div>
    </x-slot>

    <section class="space-y-6"><x-admin.feedback /><x-admin.catalog-tabs active="attributes" />
        <form method="GET" action="{{ route('admin.attributes.index') }}"
            class="admin-card flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
            <div class="relative flex-1"><x-heroicon-o-magnifying-glass
                    class="pointer-events-none absolute right-3 top-2.5 h-5 w-5 text-slate-400" /><input name="q"
                    value="{{ request('q') }}" placeholder="جستجوی نام ویژگی"
                    class="w-full rounded-xl border-slate-200 py-2.5 pr-10 text-sm focus:border-accent focus:ring-accent">
            </div>
            <div class="flex gap-2"><button
                    class="rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white transition hover:bg-accent">جستجو</button>
                @if (request('q'))
                    <a href="{{ route('admin.attributes.index') }}"
                        class="rounded-xl bg-slate-100 px-4 py-2.5 text-xs font-bold text-slate-600">پاک‌کردن</a>
                @endif
            </div>
        </form>

        <div class="grid gap-6 xl:grid-cols-[390px_minmax(0,1fr)]">
            <form method="POST" action="{{ route('admin.attributes.store') }}" class="admin-card h-fit space-y-4 p-5">
                @csrf
                <div class="flex items-center gap-2"><span
                        class="flex h-9 w-9 items-center justify-center rounded-xl bg-accent/10 text-accent"><x-heroicon-o-plus
                            class="h-5 w-5" /></span>
                    <div>
                        <h3 class="text-sm font-black text-slate-900">افزودن ویژگی</h3>
                        <p class="mt-1 text-[11px] text-slate-400">ویژگی‌هایی مثل حافظه، رنگ یا سلامت.</p>
                    </div>
                </div>
                <div><label class="mb-2 block text-xs font-bold text-slate-700">نام ویژگی</label><input name="name"
                        required placeholder="مثلاً حافظه داخلی"
                        class="w-full rounded-xl border-slate-200 text-sm focus:border-accent focus:ring-accent"></div>
                <div class="grid gap-2 sm:grid-cols-2"><select name="type" required
                        class="rounded-xl border-slate-200 text-sm focus:border-accent focus:ring-accent">
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}">{{ $type->value }}</option>
                        @endforeach
                    </select>
                    <input name="unit" placeholder="واحد، مثل GB"
                        class="rounded-xl border-slate-200 text-sm focus:border-accent focus:ring-accent">
                </div>
                <input name="options" placeholder="گزینه‌ها با کاما جدا شوند"
                    class="w-full rounded-xl border-slate-200 text-sm focus:border-accent focus:ring-accent">
                <p class="text-[10px] leading-5 text-slate-400">پس از ذخیره ویژگی‌های Select یا Multi_select، امکان محدودسازی گزینه‌ها بر اساس مدل در صفحه ویرایش فعال می‌شود.</p>
                @include('admin.attributes._visibility-fields', ['selectedModelIds' => [], 'selectedRule' => 'all'])
                <div class="space-y-2 rounded-xl bg-slate-50 p-3"><label
                        class="flex items-center gap-2 text-xs font-bold text-slate-600"><input type="checkbox"
                            name="is_filterable" value="1"
                            class="rounded border-slate-300 text-accent focus:ring-accent"> قابل استفاده در
                        فیلترها</label><label class="flex items-center gap-2 text-xs font-bold text-slate-600"><input
                            type="checkbox" name="is_required" value="1"
                            class="rounded border-slate-300 text-accent focus:ring-accent"> اجباری برای ثبت آگهی</label>
                </div>
                <button
                    class="w-full rounded-xl bg-slate-900 px-4 py-3 text-sm font-bold text-white transition hover:bg-accent">ذخیره
                    ویژگی</button>
            </form>

            <div class="admin-card overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-100 p-5">
                    <div>
                        <h3 class="text-sm font-black text-slate-900">فهرست ویژگی‌ها</h3>
                        <p class="mt-1 text-[11px] text-slate-400">{{ number_format($attributes->count()) }} ویژگی در
                            نتیجه جستجو</p>
                    </div><x-heroicon-o-adjustments-horizontal class="h-6 w-6 text-slate-300" />
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse ($attributes as $attribute)
                        <div class="p-5 transition hover:bg-slate-50">
                            <div class="flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h2 class="font-black text-slate-800">{{ $attribute->name }}</h2><span
                                            class="rounded-full bg-slate-100 px-2 py-1 text-[10px] font-bold text-slate-500">{{ $attribute->type->value }}</span>
                                        @if ($attribute->is_filterable)
                                            <span
                                                class="rounded-full bg-info/10 px-2 py-1 text-[10px] font-bold text-info">قابل
                                                فیلتر</span>
                                        @endif
                                    </div>
                                    <p class="mt-1 text-xs text-slate-400">{{ $attribute->unit ?: 'بدون واحد' }} ·
                                        {{ number_format($attribute->visible_model_count) }} مدل</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <form method="POST" action="{{ route('admin.attributes.toggle', $attribute) }}">
                                        @csrf @method('PATCH')<button
                                            class="rounded-full px-3 py-1.5 text-[11px] font-black transition {{ $attribute->is_active ? 'bg-success/10 text-success hover:bg-success/20' : 'bg-slate-100 text-slate-500 hover:bg-slate-200' }}">{{ $attribute->is_active ? 'فعال' : 'غیرفعال' }}</button>
                                    </form>
                                    @if (auth()->user()->canDeleteAttributes())
                                        <form method="POST" action="{{ route('admin.attributes.destroy', $attribute) }}"
                                            onsubmit="return confirm('این ویژگی و ارتباطات آن حذف شود؟')">
                                            @csrf @method('DELETE')
                                            <button class="rounded-lg bg-error/10 p-2 text-error hover:bg-error/20" title="حذف ویژگی" aria-label="حذف ویژگی">
                                                <x-heroicon-o-trash class="h-4 w-4" />
                                            </button>
                                        </form>
                                    @endif
                                    <details>
                                        <summary
                                            class="cursor-pointer list-none rounded-lg bg-slate-100 p-2 text-slate-500 hover:bg-slate-200"
                                            title="ویرایش ویژگی"><x-heroicon-o-pencil-square class="h-4 w-4" />
                                        </summary>
                                        <form method="POST"
                                            action="{{ route('admin.attributes.update', $attribute) }}"
                                            class="mt-4 space-y-3 rounded-2xl border border-slate-100 bg-slate-50 p-4">
                                            @csrf @method('PATCH')<div class="grid gap-3 sm:grid-cols-2">
                                                <div><label
                                                        class="mb-1 block text-[11px] font-bold text-slate-600">نام</label><input
                                                        name="name" value="{{ $attribute->name }}" required
                                                        class="w-full rounded-lg border-slate-200 text-sm focus:border-accent focus:ring-accent">
                                                </div>
                                                <div><label
                                                        class="mb-1 block text-[11px] font-bold text-slate-600">نوع</label><select
                                                        name="type" required
                                                        class="w-full rounded-lg border-slate-200 text-sm focus:border-accent focus:ring-accent">
                                                        @foreach ($types as $type)
                                                            <option value="{{ $type->value }}"
                                                                @selected($attribute->type === $type)>{{ $type->value }}
                                                            </option>
                                                        @endforeach
                                                    </select></div>
                                                <div><label
                                                        class="mb-1 block text-[11px] font-bold text-slate-600">واحد</label><input
                                                        name="unit" value="{{ $attribute->unit }}"
                                                        class="w-full rounded-lg border-slate-200 text-sm focus:border-accent focus:ring-accent">
                                                </div>
                                                <div><label
                                                        class="mb-1 block text-[11px] font-bold text-slate-600">ترتیب
                                                        نمایش</label><input name="sort_order" type="number"
                                                        min="0" value="{{ $attribute->sort_order }}"
                                                        class="w-full rounded-lg border-slate-200 text-sm focus:border-accent focus:ring-accent">
                                                </div>
                                            </div>
                                            <div class="flex items-center justify-between gap-3">
                                                <label class="text-[11px] font-bold text-slate-600">گزینه‌ها</label>
                                                @if ($attribute->supportsCustomOptions())
                                                    <a href="{{ route('admin.attributes.option-restrictions.index', $attribute) }}"
                                                        class="inline-flex items-center gap-1 text-[11px] font-bold text-accent hover:underline">
                                                        <x-heroicon-o-funnel class="h-4 w-4" />
                                                        محدودسازی ویژگی مدل‌ها
                                                    </a>
                                                @endif
                                            </div>
                                            <input name="options"
                                                value="{{ implode(', ', $attribute->options ?? []) }}"
                                                placeholder="گزینه‌ها با کاما جدا شوند"
                                                class="w-full rounded-lg border-slate-200 text-sm focus:border-accent focus:ring-accent">
                                            @if ($attribute->slug === 'color' && $attribute->type->value === 'select')
                                                <details class="rounded-xl border border-slate-200 bg-white p-3">
                                                    <summary class="cursor-pointer text-xs font-bold text-slate-700">نام فارسی هر رنگ</summary>
                                                    <p class="mt-2 text-[10px] leading-5 text-slate-400">نام انگلیسی مقدار اصلی باقی می‌ماند؛ این برچسب فقط برای نمایش فارسی است.</p>
                                                    <div class="mt-3 grid gap-2 sm:grid-cols-2">
                                                        @foreach ($attribute->options ?? [] as $optionIndex => $option)
                                                            <label class="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] items-center gap-2 text-[11px]">
                                                                <span class="truncate font-semibold text-slate-600" dir="auto">{{ $option }}</span>
                                                                <input type="hidden" name="option_keys[{{ $optionIndex }}]" value="{{ $option }}">
                                                                <input name="option_labels[{{ $optionIndex }}]"
                                                                    value="{{ $attribute->option_labels[$option] ?? '' }}"
                                                                    placeholder="نام فارسی"
                                                                    class="rounded-lg border-slate-200 text-xs focus:border-accent focus:ring-accent">
                                                            </label>
                                                        @endforeach
                                                    </div>
                                                </details>
                                            @endif
                                            @include('admin.attributes._visibility-fields', ['selectedModelIds' => $attribute->visibility_model_ids ?? [], 'selectedRule' => $attribute->visibility_rule ?? 'all'])
                                            <div class="flex flex-wrap gap-4"><label
                                                    class="flex items-center gap-2 text-xs font-bold text-slate-600"><input
                                                        type="checkbox" name="is_filterable" value="1"
                                                        @checked($attribute->is_filterable)
                                                        class="rounded border-slate-300 text-accent focus:ring-accent">
                                                    قابل فیلتر</label><label
                                                    class="flex items-center gap-2 text-xs font-bold text-slate-600"><input
                                                        type="checkbox" name="is_required" value="1"
                                                        @checked($attribute->is_required)
                                                        class="rounded border-slate-300 text-accent focus:ring-accent">
                                                    اجباری</label></div><button
                                                class="rounded-lg bg-accent px-4 py-2 text-xs font-bold text-white">ذخیره
                                                تغییرات</button>
                                        </form>
                                    </details>
                                </div>
                            </div>
                        </div>
                    @empty<div class="p-10 text-center text-sm text-slate-400">ویژگی‌ای وجود ندارد.</div>
                    @endforelse
                </div>
            </div>
        </div>
        <x-admin.pagination :paginator="$attributes" route="admin.attributes.index" :per-page-options="$perPageOptions" />
    </section>
</x-admin-layout>
