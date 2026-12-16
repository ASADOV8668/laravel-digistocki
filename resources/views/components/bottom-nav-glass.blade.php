@props(['unreadChats' => 0])
@php($canPostListings = auth()->check() && app(\App\Services\ListingRules::class)->canCreate(auth()->user()))
@php($unreadChatLabel = \App\Support\PersianNumber::digits($unreadChats > 99 ? '+99' : $unreadChats))

<nav id="public-bottom-navigation" class="public-bottom-navigation public-bottom-navigation--glass fixed inset-x-3 bottom-[max(0.625rem,env(safe-area-inset-bottom))] z-30 mx-auto h-[4.5rem] max-w-md overflow-hidden rounded-[2rem] border border-white/60 bg-white/[0.82] pb-[max(0.5rem,env(safe-area-inset-bottom))] pt-1 shadow-[0_12px_35px_rgb(15_23_42/0.14),inset_0_1px_0_rgb(255_255_255/0.8)] backdrop-blur-md backdrop-saturate-150 transition-[height,border-radius] duration-200 dark:border-white/15 dark:bg-slate-950/80 dark:shadow-[0_12px_35px_rgb(0_0_0/0.35),inset_0_1px_0_rgb(255_255_255/0.18)]"
    aria-label="ناوبری پایین">
    <div class="mx-auto grid h-full min-w-0 max-w-lg grid-cols-5 font-medium">
        <a href="{{ route('home') }}" aria-label="خانه" @class(['public-bottom-navigation-link group inline-flex min-h-11 min-w-0 flex-col items-center justify-center rounded-xl px-1 text-xs transition focus:ring-4 focus:ring-primary/30 focus:ring-offset-2', 'text-primary' => request()->routeIs('home'), 'text-neutral hover:text-primary dark:text-slate-100' => !request()->routeIs('home')]) @if (request()->routeIs('home')) aria-current="page" @endif>
            <x-heroicon-o-home class="mb-1 h-6 w-6" /><span class="public-bottom-navigation-label"><span>خانه</span></span>
        </a>
        <a href="{{ auth()->check() ? route('favorites.index') : route('login') }}" aria-label="موردعلاقه" @class(['public-bottom-navigation-link group inline-flex min-h-11 min-w-0 flex-col items-center justify-center rounded-xl px-1 text-xs transition focus:ring-4 focus:ring-primary/30 focus:ring-offset-2', 'text-primary' => request()->routeIs('favorites.index'), 'text-neutral hover:text-primary dark:text-slate-100' => !request()->routeIs('favorites.index')]) @if (request()->routeIs('favorites.index')) aria-current="page" @endif>
            <x-heroicon-o-heart class="mb-1 h-6 w-6" /><span class="public-bottom-navigation-label"><span>موردعلاقه</span></span>
        </a>
        <a href="{{ route('storefront.index') }}" aria-label="فروشگاه‌ها" @class(['public-bottom-navigation-link group inline-flex min-h-11 min-w-0 flex-col items-center justify-center rounded-xl px-1 text-xs transition focus:ring-4 focus:ring-primary/30 focus:ring-offset-2', 'text-primary' => request()->routeIs('storefront.index'), 'text-neutral hover:text-primary dark:text-slate-100' => !request()->routeIs('storefront.index')]) @if (request()->routeIs('storefront.index')) aria-current="page" @endif>
            <x-heroicon-o-building-storefront class="mb-1 h-6 w-6" /><span class="public-bottom-navigation-label"><span>فروشگاه‌ها</span></span>
        </a>
        <a href="{{ auth()->check() ? route('chats.index') : route('login') }}" aria-label="چت" @class(['public-bottom-navigation-link group relative inline-flex min-h-11 min-w-0 flex-col items-center justify-center rounded-xl px-1 text-xs transition focus:ring-4 focus:ring-primary/30 focus:ring-offset-2', 'text-primary' => request()->routeIs('chats.*'), 'text-neutral hover:text-primary dark:text-slate-100' => !request()->routeIs('chats.*')]) @if (request()->routeIs('chats.*')) aria-current="page" @endif>
            <span class="relative"><x-heroicon-o-chat-bubble-left-right class="mb-1 h-6 w-6" />@if ($unreadChats > 0)<span class="absolute -right-3 -top-3 min-w-5 rounded-full bg-error px-1.5 py-0.5 text-center text-[9px] font-black leading-4 text-white" aria-label="{{ $unreadChatLabel }} پیام خوانده‌نشده">{{ $unreadChatLabel }}</span>@endif</span>
            <span class="public-bottom-navigation-label"><span>چت</span></span>
        </a>
        <a href="{{ auth()->check() ? route('profile.edit') : route('login') }}" aria-label="پروفایل" @class(['public-bottom-navigation-link group inline-flex min-h-11 min-w-0 flex-col items-center justify-center rounded-xl px-1 text-xs transition focus:ring-4 focus:ring-primary/30 focus:ring-offset-2', 'text-primary' => request()->routeIs('profile.*'), 'text-neutral hover:text-primary dark:text-slate-100' => !request()->routeIs('profile.*')]) @if (request()->routeIs('profile.*')) aria-current="page" @endif>
            <x-heroicon-o-user class="mb-1 h-6 w-6" /><span class="public-bottom-navigation-label"><span>پروفایل</span></span>
        </a>
    </div>
</nav>
