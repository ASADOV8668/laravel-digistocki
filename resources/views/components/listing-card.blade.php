@props(['listing'])
@php
    $listingView = in_array(request()->input('view', request()->cookie('listing_view', 'list')), ['list', 'grid'], true)
        ? request()->input('view', request()->cookie('listing_view', 'list'))
        : 'list';
    $isList = $listingView === 'list';
    $image = $listing->primaryImage ?? $listing->images->first();
    $storefront = $listing->user?->storefront;
    $showListStorefront = $isList && $storefront?->isPubliclyEnabled();
    $isFavorited = filter_var($listing->is_favorited ?? false, FILTER_VALIDATE_BOOLEAN);
    $isEnglishTitle = \App\Support\ListingTitle::isEnglishTitle($listing->title);
    $brandName = \App\Support\ListingTitle::brandName($listing->brand, $isEnglishTitle);
    $modelName = \App\Support\ListingTitle::modelName($listing->phoneModel, $isEnglishTitle);
    $allCardAttributes = collect($listing->attributeValues ?? [])
        ->map(function ($value) use ($isEnglishTitle) {
            $raw = $value->value_json ?? ($value->value_string ?? ($value->value_integer ?? $value->value_decimal));
            if ($raw === null && $value->value_boolean !== null) {
                $raw = $value->value_boolean ? 'دارد' : 'ندارد';
            }
            if (is_array($raw)) {
                $raw = implode('، ', $raw);
            }
            return [
                'name' => \App\Support\ListingTitle::attributeName($value->attribute?->slug, $value->attribute?->name, $isEnglishTitle),
                'slug' => $value->attribute?->slug,
                'value' => \App\Support\ListingTitle::attributeValue($value->attribute?->slug, $raw, $isEnglishTitle),
                'boolean' => $value->value_boolean,
                'color' => $value->attribute?->slug === 'color' ? \App\Support\ColorPalette::hex((string) $raw) : null,
            ];
        })
        ->filter(fn($item) => filled($item['name']) && filled($item['value']));
    $cardAttributes = collect(['color', 'storage', 'battery_health', 'registration_status'])
        ->map(fn ($slug) => $allCardAttributes->firstWhere('slug', $slug))
        ->filter();
    if (!$cardAttributes->contains('slug', 'registration_status') && ($registered = $allCardAttributes->firstWhere('slug', 'registered'))) {
        $registered['value'] = \App\Support\RegistrationStatus::fromBoolean($registered['boolean']);
        $cardAttributes->push($registered);
    }
    $cardAttributes = $cardAttributes->isNotEmpty() ? $cardAttributes : $allCardAttributes->take(2);
@endphp
<article x-data="favoriteToggle('{{ route('listings.favorite.toggle', $listing) }}', {{ $isFavorited ? 'true' : 'false' }}, {{ auth()->check() ? 'true' : 'false' }})"
    dir="rtl"
    class="group {{ $isList ? 'listing-card--list flex flex-row items-center' : 'listing-card--grid' }} overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm transition-all duration-300 hover:shadow-lg hover:shadow-slate-900/5">
    <div class="relative shrink-0 overflow-hidden {{ $isList ? 'flex h-40 w-[40%] basis-[40%] items-center justify-center bg-transparent p-0 pr-1 sm:h-44' : 'h-40 w-full bg-slate-100' }}">
        <a href="{{ route('listings.show', $listing) }}" class="{{ $isList ? 'flex h-full w-full items-center justify-center overflow-hidden rounded-2xl' : 'block overflow-hidden' }}">
            <img src="{{ $image?->displayUrl(! $isList) ?: asset('images/listing-placeholder.svg') }}"
                alt="{{ $image ? $listing->title : 'تصویر پیش‌فرض آگهی موبایل' }}"
                class="h-full {{ $isList ? 'w-[99%] rounded-2xl object-cover' : 'w-full object-cover transition duration-500 group-hover:scale-105' }}" loading="lazy"
                decoding="async">
        </a>
        <button type="button" @click.stop.prevent="toggle" :aria-pressed="favorited.toString()"
            :aria-label="favorited ? 'حذف آگهی از علاقه‌مندی‌ها' : 'افزودن آگهی به علاقه‌مندی‌ها'"
            class="absolute left-2 top-2 flex h-8 w-8 items-center justify-center rounded-full border border-slate-200 bg-white/95 shadow-sm transition hover:text-red-600 focus:outline-none focus:ring-4 focus:ring-primary/20"
            :class="favorited ? 'text-error' : 'text-slate-300'"><x-heroicon-o-heart x-show="!favorited"
                class="h-4 w-4" /><x-heroicon-s-heart x-show="favorited" x-cloak
                class="h-4 w-4 fill-current" /></button>
        @include('components.listing-compare-actions', ['listingId' => $listing->id])
        <span
            class="absolute right-2 top-2 inline-flex h-6 min-w-6 items-center justify-center gap-0.5 rounded-md bg-neutral/90 px-1 text-[8px] font-black text-white shadow-sm"
            aria-label="{{ \App\Support\PersianNumber::digits($listing->images->count()) }} تصویر"><x-heroicon-o-camera
                class="h-2.5 w-2.5" /><span>{{ \App\Support\PersianNumber::digits($listing->images->count()) }}</span></span>
    </div>
    <div class="{{ $isList ? 'w-[60%] basis-[60%] flex-none' : 'min-w-0 flex-1' }}">
    <a href="{{ route('listings.show', $listing) }}" class="block {{ $isList ? 'p-2.5 sm:p-3' : 'p-3.5' }}">
        <h3 dir="{{ $isEnglishTitle ? 'ltr' : 'rtl' }}" class="line-clamp-2 {{ $isList ? 'min-h-9 text-[13px] leading-5' : 'min-h-10 text-sm leading-5' }} {{ $isEnglishTitle ? 'text-left' : 'text-right' }} font-black text-neutral">{{ $listing->title }}</h3>
        <p dir="{{ $isEnglishTitle ? 'ltr' : 'rtl' }}" class="{{ $isList ? 'mt-1' : 'mt-2' }} truncate text-[11px] text-slate-500">{{ $brandName }} · {{ $modelName }}</p>
        @if ($cardAttributes->isNotEmpty())
            <div dir="{{ $isEnglishTitle ? 'ltr' : 'rtl' }}" class="mt-2 flex flex-wrap gap-x-2 gap-y-1 text-[11px] text-slate-500">
                @foreach ($cardAttributes as $attribute)
                    <p @class(['flex items-center gap-1.5 truncate', 'rounded-md bg-slate-100 px-1.5 py-0.5 text-slate-700' => $attribute['slug'] === 'color'])><span
                            class="h-3 w-3 shrink-0 rounded-full border border-slate-300"
                            @if ($attribute['color']) style="background-color: {{ $attribute['color'] }}" @else style="background-color: rgb(148 163 184 / .8)" @endif></span><span
                            class="font-bold">{{ $attribute['name'] }}:</span><span
                            class="truncate">{{ $attribute['value'] }}</span></p>
                @endforeach
            </div>
        @endif
        <div class="{{ $isList ? 'mt-2 pt-2' : 'mt-3 pt-3' }} border-t border-slate-100">
            <div class="flex items-center justify-between gap-2 text-[10px] font-medium text-slate-400"><span
                    class="inline-flex min-w-0 items-center gap-1 truncate"><x-heroicon-o-map-pin
                        class="h-3.5 w-3.5 shrink-0" />{{ $listing->province?->name ?: 'استان ثبت نشده' }}{{ $listing->city?->name ? '، ' . $listing->city->name : '' }}@if ($showListStorefront)<span class="text-slate-400"> ({{ $storefront->name }})</span>@endif</span><span
                    class="shrink-0">{{ \App\Support\PersianNumber::digits(\App\Support\PersianDate::human($listing->published_at ?? $listing->created_at)) }}</span>
            </div>
            <p dir="rtl" class="{{ $isList ? 'mt-1 text-[13px]' : 'mt-2 text-sm' }} font-black text-primary">
                {{ $listing->price_on_request ? ($isEnglishTitle ? 'Contact seller' : 'تماس بگیرید') : \App\Support\PersianNumber::format($listing->price) . ' ' . \App\Support\ListingTitle::priceUnit($isEnglishTitle) }}
            </p>
        </div>
    </a>
    <div class="flex flex-wrap items-center gap-2 px-3 pb-2 text-xs">
        <label class="inline-flex items-center gap-1 font-bold text-slate-600 dark:text-slate-300">
            <input type="checkbox" class="rounded border-slate-300 text-primary"
                :checked="$store.listingCompare.ids.includes({{ $listing->id }})"
                :disabled="$store.listingCompare.ids.length >= 3 && !$store.listingCompare.ids.includes({{ $listing->id }})"
                @change="$store.listingCompare.toggle({{ $listing->id }})">
            مقایسه
        </label>
        <a x-cloak x-show="$store.listingCompare.ids.length >= 2" :href="$store.listingCompare.url(@js(route('listings.index')))" class="font-bold text-primary">دیدن مقایسه</a>
        @if ($listing->price_changed_at)
            <span class="text-[10px] text-slate-500">تغییر قیمت {{ \App\Support\PersianNumber::digits(\App\Support\PersianDate::human($listing->price_changed_at)) }}</span>
        @endif
    </div>
    @if (! $isList && $storefront?->isPubliclyEnabled())
        <div class="border-t border-slate-100 px-3.5 py-2.5">
            <span class="inline-flex items-center gap-1 text-[11px] font-medium text-slate-400">
                <x-heroicon-o-building-storefront class="h-4 w-4" />
                <span class="truncate">{{ $storefront->name }}</span>
            </span>
        </div>
    @endif
    </div>
</article>
