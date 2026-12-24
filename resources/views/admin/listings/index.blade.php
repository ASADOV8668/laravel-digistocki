@php
    $indexRoute = request()->routeIs('admin.bale.mini.panel') ? 'admin.bale.mini.panel' : 'admin.listings.index';
    $indexParameters = request()->routeIs('admin.bale.mini.panel') ? ['section' => 'listings'] : [];
    $sortColumns = [
        'status' => ['asc' => 'status', 'desc' => 'status_desc', 'first' => 'status'],
        'date' => ['asc' => 'oldest', 'desc' => 'newest', 'first' => 'newest'],
        'price' => ['asc' => 'price_asc', 'desc' => 'price_desc', 'first' => 'price_desc'],
    ];
    $sortDirections = collect($sortColumns)->mapWithKeys(fn ($values, $column) =>
        [$column => $sort === $values['asc'] ? 'ascending' : ($sort === $values['desc'] ? 'descending' : 'none')]);
    $sortUrl = function (string $column) use ($sortColumns, $sortDirections, $indexRoute, $indexParameters) {
        $values = $sortColumns[$column];
        $next = match ($sortDirections[$column]) {
            'ascending' => $values['desc'],
            'descending' => $values['asc'],
            default => $values['first'],
        };
        return route($indexRoute, $indexParameters + array_merge(request()->except(['page', 'sort']), ['sort' => $next]));
    };
@endphp
<x-admin-layout title="مدیریت آگهی‌ها">
    <div class="mb-3">
        <a class="inline-block rounded-lg border px-4 py-2 text-sm font-bold text-primary" href="{{ route('admin.listings.archive') }}">بایگانی آگهی‌ها</a>
        <a class="inline-block rounded-lg border px-4 py-2 text-sm font-bold text-primary" href="{{ route('admin.listings.rejection-reasons.index') }}">مدیریت دلایل آماده رد آگهی</a>
    </div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
                <span
                    class="flex h-12 w-12 items-center justify-center rounded-2xl bg-primary-50 text-primary"><x-heroicon-o-rectangle-stack
                        class="h-6 w-6" /></span>
                <div>
                    <h2 class="text-xl font-black text-slate-900">مدیریت آگهی‌ها</h2>
                    <p class="mt-1 text-xs text-slate-400">بررسی، تأیید و کنترل چرخه انتشار آگهی‌ها</p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <div class="rounded-2xl bg-slate-100 px-4 py-3 text-center"><strong
                        class="block text-lg font-black text-slate-900">{{ number_format($listings->total()) }}</strong><span
                        class="text-[11px] font-bold text-slate-500">آگهی در نتایج</span></div><a
                    href="{{ route('admin.listings.create') }}"
                    class="inline-flex items-center gap-2 rounded-2xl bg-primary px-4 py-3 text-sm font-black text-white shadow-sm transition hover:bg-primary/90"><x-heroicon-o-plus
                        class="h-5 w-5" />افزودن آگهی</a>
            </div>
        </div>
    </x-slot>

    <section class="space-y-6">
        @if (session('status'))
            <div class="flex items-center gap-2 rounded-2xl border border-success/15 bg-success/10 px-4 py-3 text-sm font-bold text-success"
                role="status">
                <x-heroicon-o-check-circle class="h-5 w-5 shrink-0" />
                {{ session('status') }}
            </div>
        @endif

        @php
            $statusCards = [
                [
                    'key' => 'pending',
                    'label' => 'در انتظار بررسی',
                    'icon' => 'heroicon-o-clock',
                    'class' => 'bg-warning/10 text-warning',
                ],
                [
                    'key' => 'approved',
                    'label' => 'منتشرشده',
                    'icon' => 'heroicon-o-check-badge',
                    'class' => 'bg-success/10 text-success',
                ],
                [
                    'key' => 'rejected',
                    'label' => 'ردشده',
                    'icon' => 'heroicon-o-x-circle',
                    'class' => 'bg-error/10 text-error',
                ],
                [
                    'key' => 'sold',
                    'label' => 'فروخته‌شده',
                    'icon' => 'heroicon-o-shopping-bag',
                    'class' => 'bg-info/10 text-info',
                ],
                [
                    'key' => 'expired',
                    'label' => 'منقضی‌شده',
                    'icon' => 'heroicon-o-clock',
                    'class' => 'bg-slate-100 text-slate-500',
                ],
            ];
        @endphp
        <div class="grid grid-cols-2 gap-3 xl:grid-cols-5">
            @foreach ($statusCards as $card)
                <a href="{{ route($indexRoute, $indexParameters + ['status' => $card['key']] + ($owner ? ['user_id' => $owner->id] : [])) }}"
                    class="admin-card flex items-center gap-3 p-4 transition hover:-translate-y-0.5 hover:shadow-md">
                    <span
                        class="flex h-10 w-10 items-center justify-center rounded-2xl {{ $card['class'] }}"><x-dynamic-component
                            :component="$card['icon']" class="h-5 w-5" /></span>
                    <span><strong
                            class="block text-lg font-black text-slate-900">{{ number_format((int) ($statusCounts[$card['key']] ?? 0)) }}</strong><span
                            class="block whitespace-nowrap text-[11px] font-bold text-slate-500">{{ $card['label'] }}</span></span>
                </a>
            @endforeach
        </div>

        <div class="admin-card p-5">
            @if ($owner)
                <div class="mb-4 flex flex-wrap items-center gap-3 text-sm font-bold">
                    <span>آگهی‌های {{ $owner->name }}</span>
                    <a class="text-primary" href="{{ route($indexRoute, $indexParameters) }}">نمایش همه آگهی‌ها</a>
                    @if ($owner->storefront)
                        <a class="text-primary" href="{{ route('admin.storefronts.index') }}">بازگشت به فروشگاه‌ها</a>
                    @endif
                </div>
            @endif
            <div class="mb-4 flex items-center gap-2"><x-heroicon-o-funnel class="h-5 w-5 text-primary" />
                <div>
                    <h3 class="text-sm font-black text-slate-900">فیلتر و جستجو</h3>
                    <p class="mt-1 text-[11px] text-slate-400">آگهی موردنظر را بر اساس عنوان، کاربر یا وضعیت پیدا کنید.
                    </p>
                </div>
            </div>
            <form method="GET" class="grid gap-3 md:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_160px_150px_140px_auto]">
                @if ($owner)<input type="hidden" name="user_id" value="{{ $owner->id }}">@endif
                @if ($sort !== 'newest')<input type="hidden" name="sort" value="{{ $sort }}">@endif
                <div class="relative"><label for="admin-listings-search" class="sr-only">جستجوی آگهی، کاربر، برند یا
                        مدل</label><x-heroicon-o-magnifying-glass
                        class="pointer-events-none absolute right-3 top-3 h-5 w-5 text-slate-400" /><input
                        id="admin-listings-search" name="q" value="{{ request('q') }}"
                        placeholder="عنوان، کاربر، برند یا مدل"
                        class="w-full rounded-xl border-slate-200 py-3 pr-10 text-sm focus:border-primary focus:ring-primary">
                </div>
                <select name="status"
                    class="rounded-xl border-slate-200 py-3 text-sm focus:border-primary focus:ring-primary">
                    <option value="">همه وضعیت‌ها</option>
                    @foreach ($statuses as $item)
                        <option value="{{ $item }}" @selected($status === $item)>
                            {{ \App\Enums\ListingStatus::from($item)->label() }}</option>
                    @endforeach
                </select>
                <div><label for="admin-listings-date-from" class="sr-only">از تاریخ ثبت</label><input
                        id="admin-listings-date-from" data-persian-datepicker name="date_from"
                        value="{{ request('date_from') }}" placeholder="از تاریخ" autocomplete="off"
                        class="w-full rounded-xl border-slate-200 py-3 text-sm focus:border-primary focus:ring-primary">
                </div>
                <div><label for="admin-listings-date-to" class="sr-only">تا تاریخ ثبت</label><input
                        id="admin-listings-date-to" data-persian-datepicker name="date_to"
                        value="{{ request('date_to') }}" placeholder="تا تاریخ" autocomplete="off"
                        class="w-full rounded-xl border-slate-200 py-3 text-sm focus:border-primary focus:ring-primary">
                </div>
                <div class="flex gap-2"><button
                        class="flex-1 rounded-xl bg-slate-900 px-5 py-3 text-sm font-bold text-white transition hover:bg-primary">اعمال
                        فیلتر</button>
                    @if (request()->hasAny(['q', 'status', 'date_from', 'date_to']))
                        <a href="{{ route($indexRoute, $indexParameters) }}"
                            class="inline-flex items-center justify-center rounded-xl bg-slate-100 px-4 py-3 text-sm font-bold text-slate-600 transition hover:bg-slate-200">پاک‌کردن</a>
                    @endif
                </div>
            </form>
        </div>

        @if ($errors->has('bulk') || $errors->has('ids') || $errors->has('ids.*') || $errors->has('action') || $errors->has('rejection_reason'))
            <p role="alert" class="rounded-xl bg-error/10 p-3 text-sm font-bold text-error">{{ $errors->first('bulk') ?: $errors->first('ids') ?: $errors->first('ids.*') ?: $errors->first('action') ?: $errors->first('rejection_reason') }}</p>
        @endif
        <div class="admin-card overflow-hidden"
            x-data="{ ids: @js($listings->pluck('id')->map(fn ($id) => (string) $id)->values()), selected: [], allSelected() { return this.ids.length > 0 && this.selected.length === this.ids.length } }">
            <form method="POST" action="{{ route('admin.listings.bulk-action') }}"
                x-data="{ bulkAction: '' }"
                @submit="if (!confirm('عملیات برای آگهی‌های انتخاب‌شده اعمال شود؟')) $event.preventDefault()"
                class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
                @csrf
                <label class="inline-flex items-center gap-2 text-sm font-bold">
                    <input type="checkbox" class="rounded border-slate-300 text-primary" :checked="allSelected()"
                        x-effect="$el.indeterminate = selected.length > 0 && !allSelected()"
                        @change="selected = $event.target.checked ? [...ids] : []" :disabled="ids.length === 0">
                    انتخاب همه این صفحه
                </label>
                <span class="text-xs text-slate-500"><span x-text="selected.length">0</span> انتخاب‌شده</span>
                <button type="button" @click="selected = []" :disabled="selected.length === 0"
                    class="rounded-lg px-3 py-2 text-xs font-bold text-slate-600 disabled:opacity-40">لغو انتخاب</button>
                <label class="sr-only" for="listing-bulk-action">عملیات گروهی</label>
                <select id="listing-bulk-action" name="action" x-model="bulkAction" required
                    class="w-[120px] rounded-lg border-slate-300 text-sm font-bold dark:border-slate-700 dark:bg-slate-800">
                    <option value="">عملیات گروهی</option>
                    <option value="approve">تأیید آگهی‌ها</option>
                    <option value="reject">رد آگهی‌ها</option>
                    <option value="sold">فروخته شده</option>
                    <option value="expired">منقضی شده</option>
                    <option value="archive">حذف و بایگانی</option>
                </select>
                <input x-show="bulkAction === 'reject'" :required="bulkAction === 'reject'" :disabled="bulkAction !== 'reject'"
                    name="rejection_reason" type="text" minlength="5" maxlength="1000" placeholder="دلیل رد آگهی‌ها"
                    class="rounded-lg border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-800">
                <button type="submit" :disabled="selected.length === 0 || !bulkAction"
                    class="rounded-lg bg-primary px-3 py-2 text-xs font-bold text-white disabled:opacity-40">اعمال عملیات</button>
                <template x-for="id in selected" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
            </form>
            <div class="hidden overflow-x-auto lg:block">
                <table class="min-w-full text-right text-sm">
                    <thead class="border-b border-slate-100 bg-slate-50 text-xs font-black text-slate-500">
                        <tr>
                            <th class="px-3 py-4"><span class="sr-only">انتخاب</span></th>
                            <th class="px-5 py-4">آگهی</th>
                            <th class="px-5 py-4">ثبت‌کننده</th>
                            <th scope="col" class="px-5 py-4" aria-sort="{{ $sortDirections['status'] }}">@include('admin.listings.partials.sort-link', ['column' => 'status', 'label' => 'وضعیت'])</th>
                            <th scope="col" class="px-5 py-4" aria-sort="{{ $sortDirections['date'] }}">@include('admin.listings.partials.sort-link', ['column' => 'date', 'label' => 'تاریخ ثبت'])</th>
                            <th scope="col" class="px-5 py-4" aria-sort="{{ $sortDirections['price'] }}">@include('admin.listings.partials.sort-link', ['column' => 'price', 'label' => 'قیمت']) · آمار</th>
                            <th class="px-5 py-4 text-left">عملیات</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($listings as $listing)
                            @php(
    $statusClass = match ($listing->status->value) {
        'approved' => 'bg-success/10 text-success',
        'rejected' => 'bg-error/10 text-error',
        'pending' => 'bg-warning/10 text-warning',
        'sold' => 'bg-info/10 text-info',
        default => 'bg-slate-100 text-slate-500'
    }
)
                            <tr class="transition hover:bg-slate-50">
                                <td class="px-3 py-4"><input type="checkbox" value="{{ $listing->id }}" x-model="selected"
                                    aria-label="انتخاب {{ $listing->title }}" class="rounded border-slate-300 text-primary"></td>
                                <td class="px-5 py-4">
                                    <div class="flex min-w-[250px] items-center gap-3">
                                        @if ($listing->primaryImage)
                                            <img src="{{ $listing->primaryImage->displayUrl(true) }}"
                                                alt="{{ $listing->title }}" class="h-12 w-12 rounded-xl object-cover"
                                            loading="lazy" decoding="async">@else<img
                                                src="{{ asset('images/listing-placeholder.svg') }}"
                                                alt="تصویر پیش‌فرض آگهی" class="h-12 w-12 rounded-xl object-cover"
                                                loading="lazy" decoding="async">
                                        @endif
                                        <div>
                                            <p class="font-black text-slate-800"><a
                                                    href="{{ route('admin.listings.edit', $listing) }}"
                                                    class="transition hover:text-primary">{{ $listing->title }}</a></p>
                                            <p class="mt-1 text-xs text-slate-400">{{ $listing->brand->name }}
                                                {{ $listing->phoneModel->name }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-5 py-4">
                                    <p class="font-bold text-slate-700">{{ $listing->user->name }}</p>
                                    <p class="mt-1 text-xs text-slate-400">
                                        {{ $listing->user->mobile ?: $listing->user->email }}</p>
                                </td>
                                <td class="px-5 py-4"><span
                                        class="inline-flex whitespace-nowrap rounded-full px-3 py-1.5 text-[11px] font-black {{ $statusClass }}">{{ $listing->status->label() }}</span>
                                </td>
                                <td class="px-5 py-4">
                                    <p class="font-bold text-slate-700">
                                        {{ \App\Support\PersianDate::format($listing->created_at) }}</p>
                                    <p class="mt-1 text-xs text-slate-400">
                                        {{ \App\Support\PersianDate::human($listing->created_at) }}</p>
                                    @if ($listing->published_at)
                                        <p class="mt-1 text-[11px] text-success">انتشار:
                                            {{ \App\Support\PersianDate::format($listing->published_at) }}</p>
                                    @endif
                                </td>
                                <td class="px-5 py-4">
                                    <p class="font-bold text-slate-700">
                                        {{ $listing->price_on_request ? 'تماس بگیرید' : number_format($listing->price) . ' تومان' }}
                                    </p>
                                    <p class="mt-1 text-xs text-slate-400">{{ number_format($listing->views_count) }}
                                        بازدید</p>
                                </td>
                                <td class="px-5 py-4">
                                    <div class="flex min-w-[250px] flex-wrap justify-end gap-2">
                                        <form method="POST" action="{{ route('admin.listings.destroy', $listing) }}" onsubmit="return confirm('آگهی به بایگانی منتقل شود؟')">
                                            @csrf @method('DELETE')
                                            <button class="rounded-lg border border-error/20 px-3 py-2 text-xs font-bold text-error">حذف و بایگانی</button>
                                        </form>
                                        @include('components.listing-rejection', ['showModerator' => true])
                                        @if (in_array($listing->status->value, ['pending', 'rejected'], true))
                                            <form method="POST"
                                                action="{{ route('admin.listings.approve', $listing) }}">@csrf
                                                @method('PATCH')
                                                <input type="hidden" name="expected_status" value="{{ $listing->status->value }}">
                                                <button
                                                    class="rounded-lg bg-success px-3 py-2 text-xs font-bold text-white transition hover:bg-success/80">تأیید</button>
                                            </form>
                                            @endif @if (in_array($listing->status->value, ['pending', 'approved'], true))
                                                <button type="button" x-data @click="document.getElementById($el.getAttribute('aria-controls')).showModal()"
                                                    aria-haspopup="dialog" aria-controls="reject-listing-{{ $listing->id }}"
                                                    class="rounded-lg border border-error/20 px-3 py-2 text-xs font-bold text-error hover:bg-error/10">رد آگهی</button>
                                            @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-14 text-center text-sm text-slate-400">آگهی‌ای با
                                    این فیلتر پیدا نشد.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4 text-xs font-bold lg:hidden">
                <span>مرتب‌سازی</span>
                @foreach (['status' => 'وضعیت', 'date' => 'تاریخ ثبت', 'price' => 'قیمت'] as $column => $label)
                    @include('admin.listings.partials.sort-link')
                @endforeach
            </div>
            <div class="divide-y divide-slate-100 lg:hidden">
                @forelse ($listings as $listing)
                    @php(
    $statusClass = match ($listing->status->value) {
        'approved' => 'bg-success/10 text-success',
        'rejected' => 'bg-error/10 text-error',
        'pending' => 'bg-warning/10 text-warning',
        'sold' => 'bg-info/10 text-info',
        default => 'bg-slate-100 text-slate-500'
    }
)
                    <article class="p-5">
                        <div class="flex gap-3">
                            <input type="checkbox" value="{{ $listing->id }}" x-model="selected"
                                aria-label="انتخاب {{ $listing->title }}" class="mt-1 rounded border-slate-300 text-primary">
                            @if ($listing->primaryImage)
                                <img src="{{ $listing->primaryImage->displayUrl(true) }}"
                                    alt="{{ $listing->title }}" class="h-14 w-14 shrink-0 rounded-xl object-cover"
                                loading="lazy" decoding="async">@else<img
                                    src="{{ asset('images/listing-placeholder.svg') }}" alt="تصویر پیش‌فرض آگهی"
                                    class="h-14 w-14 shrink-0 rounded-xl object-cover" loading="lazy"
                                    decoding="async">
                            @endif
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-2">
                                    <h2 class="font-black text-slate-800">{{ $listing->title }}</h2><span
                                        class="inline-flex shrink-0 whitespace-nowrap rounded-full px-2 py-1 text-[10px] font-black {{ $statusClass }}">{{ $listing->status->label() }}</span>
                                </div>
                                <p class="mt-1 text-xs text-slate-400">{{ $listing->user->name }} ·
                                    {{ $listing->brand->name }} {{ $listing->phoneModel->name }}</p>
                                <p class="mt-2 text-xs font-bold text-slate-600">
                                    {{ $listing->price_on_request ? 'تماس بگیرید' : number_format($listing->price) . ' تومان' }}
                                    · {{ number_format($listing->views_count) }} بازدید</p>
                                <p class="mt-2 text-[11px] text-slate-400">ثبت:
                                    {{ \App\Support\PersianDate::format($listing->created_at) }}
                                    ({{ \App\Support\PersianDate::human($listing->created_at) }})@if ($listing->published_at)
                                        · انتشار: {{ \App\Support\PersianDate::format($listing->published_at) }}
                                    @endif
                                </p>
                            </div>
                        </div>
                        @include('components.listing-rejection', ['showModerator' => true])
                        <div class="mt-4 flex flex-wrap gap-2">
                            @if (in_array($listing->status->value, ['pending', 'rejected'], true))
                                <form method="POST" action="{{ route('admin.listings.approve', $listing) }}">@csrf
                                    @method('PATCH')
                                    <input type="hidden" name="expected_status" value="{{ $listing->status->value }}">
                                    <button
                                        class="rounded-lg bg-success px-3 py-2 text-xs font-bold text-white">تأیید</button>
                                </form>
                                @endif @if (in_array($listing->status->value, ['pending', 'approved'], true))
                                    <button type="button" x-data @click="document.getElementById($el.getAttribute('aria-controls')).showModal()"
                                        aria-haspopup="dialog" aria-controls="reject-listing-{{ $listing->id }}"
                                        class="rounded-lg border border-error/20 px-3 py-2 text-xs font-bold text-error hover:bg-error/10">رد آگهی</button>
                                @endif
                        </div>
                    </article>
                @empty
                    <div class="p-10 text-center text-sm text-slate-400">آگهی‌ای با این فیلتر پیدا نشد.</div>
                @endforelse
            </div>
        </div>
        @foreach ($listings as $listing)
            @if (in_array($listing->status->value, ['pending', 'approved'], true))
                @include('admin.listings.reject-form')
            @endif
        @endforeach
        <x-admin.pagination :paginator="$listings" route="admin.listings.index" :per-page-options="$perPageOptions" />
    </section>
</x-admin-layout>
