@props(['listing'])
@php
    $listingView = 'list';
    $isList = true;
    $image = $listing->primaryImage ?? $listing->images->first();
    $cardImages = $listing->images;
    if ($image) {
        $cardImages = collect([$image])->merge($cardImages->reject(fn ($cardImage) => $cardImage->is($image)))->values();
    }
    $defaultImage = $image ? null : app(\App\Services\DefaultListingImage::class)->forListing($listing);
    $imageUrl = $image?->displayUrl(! $isList) ?: ($defaultImage ?? asset('images/listing-placeholder.svg'));
    $cardMedia = $cardImages->map(fn ($cardImage) => ['type' => 'image', 'url' => $cardImage->displayUrl(! $isList)])->values();
    foreach (($listing->videos ?? collect()) as $listingVideo) {
        if ($videoUrl = $listingVideo->displayUrl()) {
            $cardMedia->push(['type' => 'video', 'url' => $videoUrl, 'mime' => $listingVideo->media?->mime_type ?: 'video/mp4']);
        }
    }
    $storefront = $listing->user?->storefront;
    $showListStorefront = $isList && $storefront?->isPubliclyEnabled();
    $isFavorited = filter_var($listing->is_favorited ?? false, FILTER_VALIDATE_BOOLEAN);
    $isEnglishTitle = \App\Support\ListingTitle::isEnglishTitle($listing->title);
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
                'name' => $value->attribute?->slug === 'color'
                    ? 'رنگ'
                    : (in_array($value->attribute?->slug, ['registration_status', 'registered'], true)
                        ? 'وضعیت رجیستری'
                        : \App\Support\ListingTitle::attributeName($value->attribute?->slug, $value->attribute?->name, $isEnglishTitle)),
                'slug' => $value->attribute?->slug,
                'value' => $value->attribute?->slug === 'color'
                    ? $value->attribute->optionLabel((string) $raw)
                    : \App\Support\ListingTitle::attributeValue($value->attribute?->slug, $raw, $isEnglishTitle),
                'boolean' => $value->value_boolean,
                'color' => $value->attribute?->slug === 'color' ? \App\Support\ColorPalette::hex((string) $raw) : null,
            ];
        })
        ->filter(fn($item) => filled($item['name']) && filled($item['value']));
    $cardAttributes = collect(['color', 'registration_status'])
        ->map(fn ($slug) => $allCardAttributes->firstWhere('slug', $slug))
        ->filter();
    if (!$cardAttributes->contains('slug', 'registration_status') && ($registered = $allCardAttributes->firstWhere('slug', 'registered'))) {
        $registered['value'] = \App\Support\RegistrationStatus::fromBoolean($registered['boolean']);
        $cardAttributes->push($registered);
    }
    $cardAttributes = $cardAttributes->isNotEmpty()
        ? $cardAttributes
        : $allCardAttributes->reject(fn ($item) => $item['slug'] === 'color')->take(2);
@endphp
<article x-data="favoriteToggle('{{ route('listings.favorite.toggle', $listing) }}', {{ $isFavorited ? 'true' : 'false' }}, {{ auth()->check() ? 'true' : 'false' }})"
    dir="rtl"
    class="group {{ $isList ? 'listing-card--list flex min-h-[152px] flex-row items-center' : 'listing-card--grid' }} overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm transition-all duration-300 hover:shadow-lg hover:shadow-slate-900/5">
    <div x-data="listingCardGallery(@js($cardMedia), @js($imageUrl))"
        data-listing-card-gallery aria-label="تصاویر آگهی {{ $listing->title }}"
        class="relative shrink-0 overflow-hidden {{ $isList ? 'flex h-32 w-[40%] basis-[40%] items-center justify-center bg-transparent p-0 pr-1' : 'h-32 w-full bg-slate-100' }}">
        <template x-if="currentMedia.type === 'video'">
            <video class="h-full w-full rounded-2xl bg-black object-contain" controls preload="none" playsinline aria-label="ویدیوی آگهی {{ $listing->title }}">
                <source :src="currentMedia.url" :type="currentMedia.mime || 'video/mp4'">
            </video>
        </template>
        <a x-show="currentMedia.type !== 'video'" href="{{ route('listings.show', ['listing' => $listing, 'search_id' => request()->attributes->get('search_analytics_id')]) }}" data-search-result-event data-search-id="{{ request()->attributes->get('search_analytics_id', '') }}" data-listing-id="{{ $listing->id }}" data-event-url="{{ route('search.analytics.events.store') }}" class="{{ $isList ? 'flex h-full w-full items-center justify-center overflow-hidden rounded-2xl' : 'block h-full w-full overflow-hidden' }}">
            <img src="{{ $imageUrl }}" :src="currentMedia.url" alt="{{ $listing->title }}"
                class="h-full {{ $isList ? 'w-[99%] rounded-2xl object-cover' : 'w-full object-cover transition duration-500 group-hover:scale-105' }}" loading="lazy" decoding="async">
        </a>
        @if ($cardMedia->count() > 1)
            <button type="button" data-listing-gallery-prev @click.stop.prevent="move(-1)" aria-label="تصویر قبلی آگهی {{ $listing->title }}"
                x-cloak x-show="items.length > 1" :disabled="items.length < 2"
                class="absolute right-1 top-1/2 z-20 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-full border border-white/70 bg-white/80 text-slate-700 shadow backdrop-blur transition hover:bg-white focus:outline-none focus:ring-2 focus:ring-primary">
                <x-heroicon-o-chevron-right class="h-4 w-4" />
            </button>
            <button type="button" data-listing-gallery-next @click.stop.prevent="move(1)" aria-label="تصویر بعدی آگهی {{ $listing->title }}"
                x-cloak x-show="items.length > 1" :disabled="items.length < 2"
                class="absolute left-1 top-1/2 z-20 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-full border border-white/70 bg-white/80 text-slate-700 shadow backdrop-blur transition hover:bg-white focus:outline-none focus:ring-2 focus:ring-primary">
                <x-heroicon-o-chevron-left class="h-4 w-4" />
            </button>
        @endif
        @if ($cardMedia->contains(fn ($item) => $item['type'] === 'video'))
            <span class="absolute bottom-2 right-2 z-20 rounded-full bg-slate-950/75 px-2 py-1 text-[10px] font-bold text-white shadow" aria-label="این آگهی ویدیو هم دارد">عکس و ویدیو</span>
        @endif
        <button type="button" @click.stop.prevent="toggle" :aria-pressed="favorited.toString()"
            :aria-label="favorited ? 'حذف آگهی از علاقه‌مندی‌ها' : 'افزودن آگهی به علاقه‌مندی‌ها'"
            class="absolute left-1 bottom-12 flex h-8 w-8 items-center justify-center rounded-full border border-slate-200 bg-white/50 shadow-sm transition hover:text-red-600 focus:outline-none focus:ring-4 focus:ring-primary/20"
            :class="favorited ? 'text-error' : 'text-slate-300'"><x-heroicon-o-heart x-show="!favorited"
                class="h-[18px] w-[18px]" /><x-heroicon-s-heart x-show="favorited" x-cloak
                class="h-[18px] w-[18px] fill-current" /></button>
        @include('components.listing-compare-actions', ['listingId' => $listing->id])
        <span
            class="absolute right-2 top-2 z-20 inline-flex h-6 min-w-6 items-center justify-center gap-0.5 rounded-md bg-neutral/90 px-1 text-[8px] font-black text-white shadow-sm"
            aria-label="{{ \App\Support\PersianNumber::digits($cardMedia->count()) }} رسانه"><x-heroicon-o-camera
                class="h-2.5 w-2.5" /><span>{{ \App\Support\PersianNumber::digits($cardMedia->count()) }}</span></span>
    </div>
    <div class="{{ $isList ? 'w-[60%] basis-[60%] flex-none' : 'min-w-0 flex-1' }}">
    <a href="{{ route('listings.show', ['listing' => $listing, 'search_id' => request()->attributes->get('search_analytics_id')]) }}" data-search-result-event data-search-id="{{ request()->attributes->get('search_analytics_id', '') }}" data-listing-id="{{ $listing->id }}" data-event-url="{{ route('search.analytics.events.store') }}" class="block {{ $isList ? 'p-1.5 sm:p-2' : 'p-2.5' }}">
        <div dir="{{ $isEnglishTitle ? 'ltr' : 'rtl' }}" class="min-w-0">
            <h3 class="min-w-0 line-clamp-2 {{ $isList ? 'min-h-9 text-[13px] leading-5' : 'min-h-10 text-sm leading-5' }} {{ $isEnglishTitle ? 'text-left' : 'text-right' }} font-black text-neutral">{{ $listing->title }}</h3>
        </div>
        @if ($cardAttributes->isNotEmpty())
            <div dir="{{ $isEnglishTitle ? 'ltr' : 'rtl' }}" class="mt-1 flex flex-col gap-y-0.5 text-slate-500">
                @foreach ($cardAttributes as $attribute)
                    <p @class(['flex w-full items-center gap-1.5 truncate text-[11px]', 'rounded-md bg-slate-100 px-1 py-0.5 text-slate-700' => $attribute['slug'] === 'color', 'text-[10px]' => in_array($attribute['slug'], ['registration_status', 'registered'], true)])>@if (in_array($attribute['slug'], ['registration_status', 'registered'], true))<img
                            src="{{ asset('images/registration-icon.png') }}" alt="" aria-hidden="true"
                            class="h-5 w-5 shrink-0 object-contain">@else<span
                            class="h-3 w-3 shrink-0 rounded-full border border-slate-300"
                            @if ($attribute['color']) style="background-color: {{ $attribute['color'] }}" @else style="background-color: rgb(148 163 184 / .8)" @endif></span>@endif<span
                            class="font-bold">{{ $attribute['name'] }}:</span><span
                            class="truncate">{{ $attribute['value'] }}</span></p>
                @endforeach
            </div>
        @endif
        <div class="{{ $isList ? 'mt-1 pt-1.5' : 'mt-2 pt-2' }} border-t border-slate-100">
            <p dir="rtl" class="{{ $isList ? 'text-left text-sm' : 'text-base' }} font-black text-primary">
                {{ $listing->price_on_request ? ($isEnglishTitle ? 'Contact seller' : 'تماس بگیرید') : \App\Support\PersianNumber::format($listing->price) . ' تومان' }}
            </p>
            <div dir="rtl" class="{{ $isList ? 'mt-1 text-[9px]' : 'mt-2 text-[10px]' }} flex items-center justify-between gap-1 font-medium text-slate-400"><span
                    class="inline-flex min-w-0 items-center gap-1 truncate"><x-heroicon-o-map-pin
                        class="h-3.5 w-3.5 shrink-0" />{{ $listing->province?->name ?: 'استان ثبت نشده' }}{{ $listing->city?->name ? '، ' . $listing->city->name : '' }}@if ($showListStorefront)<span class="text-slate-400"> ({{ $storefront->name }})</span>@endif</span><span
                    class="shrink-0">{{ \App\Support\PersianNumber::digits(\App\Support\PersianDate::human($listing->published_at ?? $listing->created_at)) }}</span>
            </div>
        </div>
    </a>
    @if ($listing->price_changed_at)
        <div class="flex flex-wrap items-center gap-2 px-3 pb-2 text-xs">
            <span class="text-[10px] text-slate-500">تغییر قیمت {{ \App\Support\PersianNumber::digits(\App\Support\PersianDate::human($listing->price_changed_at)) }}</span>
        </div>
    @endif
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
