    <div class="mb-4 flex min-w-0 items-center gap-2 rounded-lg border border-slate-200 bg-white p-3 shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <button type="button" data-drawer-target="listing-filters" data-drawer-show="listing-filters"
            data-drawer-placement="left" @click="filtersOpen = true" :aria-expanded="filtersOpen.toString()"
            aria-controls="listing-filters" aria-haspopup="true"
            class="relative inline-flex h-[28px] shrink-0 flex-row-reverse items-center justify-center gap-1 rounded-full border border-slate-200 bg-white px-2 text-xs font-black text-slate-700 shadow-sm transition hover:border-primary/40 hover:text-primary focus-visible:ring-2 focus-visible:ring-primary dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
            <x-heroicon-o-adjustments-horizontal class="h-5 w-5 shrink-0 text-primary" />
            <span>فیلترها</span>
        </button>
    @if (count($activeFilters))
        <div data-drag-scroll aria-label="فیلترهای انتخاب‌شده"
            class="flex min-w-0 flex-1 cursor-grab select-none items-center gap-2 overflow-x-auto overscroll-x-contain whitespace-nowrap [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        @foreach ($activeFilters as $filter)
            <a href="{{ $filter['url'] }}"
                aria-label="حذف {{ $filter['label'] }}"
                class="listing-filter-chip inline-flex shrink-0 items-center gap-1 rounded-full bg-primary-50 px-3 py-1.5 text-[11px] font-bold text-primary transition hover:bg-primary-100">
                <span>{{ $filter['label'] }}</span>
                <x-heroicon-o-x-mark class="h-3.5 w-3.5" />
            </a>
        @endforeach
        </div>
    @endif
    </div>

@if (!empty($naturalSearchCriteria) && count($naturalSearchCriteria) > 1)
    <p class="mb-3 flex flex-wrap gap-2 text-xs font-bold text-slate-600 dark:text-slate-300">
        @isset($naturalSearchCriteria['storage'])
            <span class="rounded-lg bg-slate-100 px-2 py-1 dark:bg-slate-800">{{ \App\Support\PersianNumber::format($naturalSearchCriteria['storage']) }} گیگابایت</span>
        @endisset
        @isset($naturalSearchCriteria['color'])
            <span class="rounded-lg bg-slate-100 px-2 py-1 dark:bg-slate-800">{{ $naturalSearchCriteria['color'] }}</span>
        @endisset
        @isset($naturalSearchCriteria['registered'])
            <span class="rounded-lg bg-slate-100 px-2 py-1 dark:bg-slate-800">{{ $naturalSearchCriteria['registered'] ? 'رجیستر شده' : 'رجیستر نشده' }}</span>
        @endisset
    </p>
@endif

@auth
    <div class="mb-4 flex flex-wrap items-center gap-3 text-sm">
        @if (!empty($naturalSearchCriteria))
            <form method="POST" action="{{ route('listings.searches.store') }}">
                @csrf
                <input type="hidden" name="query" value="{{ request('q') }}">
                <button class="rounded-lg bg-primary px-3 py-2 font-bold text-white">ذخیرهٔ جستجو و دریافت اعلان</button>
            </form>
        @endif
        <a href="{{ route('listings.searches.index') }}" class="font-bold text-primary">جستجوهای ذخیره‌شده</a>
    </div>
@endauth

@if ($listings->count())
    @php($listingView = 'list')
    <div data-listing-feed data-pagination-mode="{{ $paginationMode }}"
        data-next-page-url="{{ $listings->nextPageUrl() ?? '' }}">
        <div data-listing-items class="-mx-2 space-y-2 sm:mx-0 sm:space-y-3">
            @include('listings.partials.cards', ['listings' => $listings])
        </div>

        @if ($paginationMode === 'pagination')
            <div class="listing-pagination mt-5">
                {{ $listings->links('vendor.pagination.flowbite') }}
            </div>
        @else
            <div data-infinite-skeleton hidden class="hidden -mx-2 space-y-2 sm:mx-0 sm:space-y-3" aria-live="polite">
                @for ($index = 0; $index < 4; $index++)
                    <div class="animate-pulse overflow-hidden rounded-lg border border-slate-200 bg-white">
                        <div class="h-48 bg-slate-200"></div>
                        <div class="space-y-3 p-4">
                            <div class="h-4 rounded bg-slate-200"></div>
                            <div class="h-3 w-2/3 rounded bg-slate-200"></div>
                            <div class="h-4 w-1/2 rounded bg-slate-200"></div>
                        </div>
                    </div>
                @endfor
            </div>
            <div data-infinite-sentinel class="h-4" aria-hidden="true"></div>
        @endif
    </div>
@else
    <div class="rounded-lg border border-dashed border-slate-200 bg-white p-10 text-center shadow-sm">
        <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-lg bg-primary-50 text-primary">
            <x-heroicon-o-magnifying-glass class="h-7 w-7" />
        </span>
        <h3 class="mt-4 font-black text-neutral">نتیجه‌ای پیدا نشد</h3>
        <p class="mt-2 text-xs leading-6 text-slate-500">فیلترها را تغییر دهید یا عبارت جستجو را ساده‌تر کنید.</p>
        <a href="{{ route('listings.index') }}"
            class="mt-4 inline-flex rounded-lg bg-primary px-5 py-2.5 text-xs font-bold text-white transition hover:bg-primary-600 focus:outline-none focus:ring-4 focus:ring-primary/30 focus:ring-offset-2">پاک
            کردن فیلترها</a>
    </div>
@endif
