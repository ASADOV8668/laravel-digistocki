<nav id="public-bottom-navigation"
    class="public-bottom-navigation fixed bottom-[max(0.625rem,env(safe-area-inset-bottom))] left-1/2 z-30 h-16 w-[calc(100%-1.5rem)] max-w-md -translate-x-1/2 overflow-hidden rounded-[2rem] border border-white/60 bg-white/[0.12] pb-[max(0.375rem,env(safe-area-inset-bottom))] pt-0.5 shadow-[0_12px_35px_rgb(15_23_42/0.16),inset_0_1px_0_rgb(255_255_255/0.75)] backdrop-blur-md backdrop-saturate-150 transition-[height,background-color,box-shadow] duration-300 dark:border-white/15 dark:bg-slate-950/[0.28] dark:shadow-[0_12px_35px_rgb(0_0_0/0.35),inset_0_1px_0_rgb(255_255_255/0.18)]"
    aria-label="ناوبری پایین">
@php($canPostListings = auth()->check() && app(\App\Services\ListingRules::class)->canCreate(auth()->user()))
@php($priceListsEnabled = (bool) config('price_lists.enabled', true))
@php($unreadChatLabel = \App\Support\PersianNumber::digits($unreadChats > 99 ? '+99' : $unreadChats))
    <div @class(['mx-auto grid h-full min-w-0 max-w-lg font-medium', 'grid-cols-6' => $canPostListings && $priceListsEnabled, 'grid-cols-5' => ($canPostListings && ! $priceListsEnabled) || (! $canPostListings && $priceListsEnabled), 'grid-cols-4' => ! $canPostListings && ! $priceListsEnabled])>
        <a href="{{ route('home') }}" @class([
            'group inline-flex flex-col items-center justify-center rounded-lg px-2 text-[11px] leading-tight transition',
            'text-primary' => request()->routeIs('home'),
                'text-neutral hover:text-primary dark:text-slate-100' => !request()->routeIs('home'),
        ])
            @if (request()->routeIs('home')) aria-current="page" @endif><x-heroicon-o-home
                class="mb-0.5 h-5 w-5 group-hover:text-primary" /><span class="public-bottom-navigation-label"><span>خانه</span></span></a>
        <a href="{{ auth()->check() ? route('favorites.index') : route('login') }}" @class([
            'group inline-flex flex-col items-center justify-center rounded-lg px-2 text-[11px] leading-tight transition',
            'text-primary' => request()->routeIs('favorites.index'),
                'text-neutral hover:text-primary dark:text-slate-100' => !request()->routeIs('favorites.index'),
        ])
            @if (request()->routeIs('favorites.index')) aria-current="page" @endif><x-heroicon-o-heart
                class="mb-0.5 h-5 w-5 group-hover:text-primary" /><span class="public-bottom-navigation-label">موردعلاقه</span></a>
        @if ($canPostListings)
            <a href="{{ route('listings.create') }}"
                    data-camera-listing-url="{{ route('listings.create', ['camera' => 1]) }}" style="touch-action: pan-y; -webkit-touch-callout: none; user-select: none;"
                    class="group inline-flex min-w-0 flex-col items-center justify-center rounded-lg px-2 text-[11px] font-bold leading-tight text-neutral transition dark:text-slate-100" @if (request()->routeIs('listings.create')) aria-current="page" @endif><span
                        class="mb-0.5 flex h-5 w-5 items-center justify-center text-neutral transition group-hover:text-primary dark:text-slate-100"><x-heroicon-o-plus
                        class="h-5 w-5" /></span><span class="public-bottom-navigation-label">ثبت آگهی</span></a>
        @endif
        @if ($priceListsEnabled)
            <a href="{{ route('price-lists.index') }}" @class([
                'group inline-flex min-w-0 flex-col items-center justify-center rounded-lg px-1 text-[10px] leading-tight transition sm:px-2 sm:text-[11px]',
                'text-primary' => request()->routeIs('price-lists.*'),
                'text-neutral hover:text-primary dark:text-slate-100' => ! request()->routeIs('price-lists.*'),
            ]) @if (request()->routeIs('price-lists.*')) aria-current="page" @endif>
                <x-heroicon-o-queue-list class="mb-0.5 h-5 w-5 group-hover:text-primary" /><span class="public-bottom-navigation-label">لیست قیمت</span>
            </a>
        @endif
        <a href="{{ route('storefront.index') }}" @class([
            'group inline-flex flex-col items-center justify-center rounded-lg px-2 text-[11px] leading-tight transition',
            'text-primary' => request()->routeIs('storefront.index'),
                'text-neutral hover:text-primary dark:text-slate-100' => !request()->routeIs(
                'storefront.index'),
        ])
            @if (request()->routeIs('storefront.index')) aria-current="page" @endif><x-heroicon-o-building-storefront
                class="mb-0.5 h-5 w-5 group-hover:text-primary" /><span class="public-bottom-navigation-label">فروشگاه‌ها</span></a>
        <a href="{{ auth()->check() ? route('chats.index') : route('login') }}" @class([
            'group relative inline-flex flex-col items-center justify-center rounded-lg px-2 text-[11px] leading-tight transition',
            'text-primary' => request()->routeIs('chats.*'),
            'text-neutral hover:text-primary dark:text-slate-100' => !request()->routeIs('chats.*'),
        ]) @if (request()->routeIs('chats.*')) aria-current="page" @endif>
            <span class="relative"><x-heroicon-o-chat-bubble-left-right class="mb-0.5 h-5 w-5 group-hover:text-primary" />
                @if ($unreadChats > 0)
                    <span class="absolute -right-3 -top-3 min-w-5 rounded-full bg-error px-1.5 py-0.5 text-center text-[9px] font-black leading-4 text-white">
                        {{ $unreadChatLabel }}
                    </span>
                @endif
            </span>
            <span class="public-bottom-navigation-label">چت</span>
        </a>
    </div>
</nav>
