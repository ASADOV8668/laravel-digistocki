@props(['brands'])

<section class="home-brand-section" aria-labelledby="home-brands-heading">
    <div class="mb-3 flex items-end justify-between gap-3">
        <div>
            <p class="text-xs font-bold text-slate-500 dark:text-slate-400">انتخاب سریع</p>
            <h2 id="home-brands-heading" class="mt-1 text-base font-black text-neutral">برندهای محبوب</h2>
        </div>
        <div class="flex items-center gap-2">
            @if (auth()->check() && app(\App\Services\ListingRules::class)->canCreate(auth()->user()))
                <a href="{{ route('listings.create') }}" data-camera-listing-url="{{ route('listings.create', ['camera' => 1]) }}" class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-3 text-xs font-black text-white shadow-sm transition hover:bg-primary-600" aria-label="ثبت آگهی جدید">
                    <x-heroicon-o-plus class="h-4 w-4" /><span>ثبت آگهی</span>
                </a>
            @endif
            <a href="{{ route('listings.index') }}" class="inline-flex min-h-11 items-center px-2 text-xs font-bold text-primary">همه آگهی‌ها</a>
        </div>
    </div>
    <div data-drag-scroll class="home-brand-scroller flex cursor-grab select-none snap-x snap-mandatory gap-3 overflow-x-auto pb-2">
        @foreach ($brands as $brand)
            @if ($brand->is_active)
                <a href="{{ route('listings.index', ['brand_id' => $brand->id]) }}"
                    class="home-brand-card group flex w-28 shrink-0 snap-start flex-col items-center rounded-2xl border border-slate-200 bg-white p-3 text-center shadow-sm transition hover:-translate-y-0.5 hover:border-primary/20 hover:shadow-md dark:border-slate-700 dark:bg-slate-900">
                    <span class="mb-2 flex h-12 w-12 items-center justify-center overflow-hidden rounded-xl bg-slate-50 dark:bg-slate-800">
                        <img src="{{ $brand->featuredImageUrl() }}" alt="لوگوی {{ $brand->name }}" loading="lazy" decoding="async" width="48" height="48" class="h-full w-full object-contain">
                    </span>
                    <span class="text-xs font-black text-neutral">{{ $brand->name }}</span>
                </a>
            @else
                <div aria-disabled="true" class="home-brand-card flex w-28 shrink-0 snap-start flex-col items-center rounded-2xl border border-slate-200 bg-slate-100 p-3 text-center opacity-60 grayscale dark:border-slate-700 dark:bg-slate-800">
                    <span class="mb-2 flex h-12 w-12 items-center justify-center overflow-hidden rounded-xl bg-white dark:bg-slate-900">
                        <img src="{{ $brand->featuredImageUrl() }}" alt="لوگوی {{ $brand->name }}" loading="lazy" decoding="async" width="48" height="48" class="h-full w-full object-contain">
                    </span>
                    <span class="text-xs font-black text-slate-700 dark:text-slate-300">{{ $brand->name }}</span>
                </div>
            @endif
        @endforeach
    </div>
</section>
