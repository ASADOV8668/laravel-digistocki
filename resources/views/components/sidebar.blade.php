@props(['unreadNotifications' => 0, 'unreadChats' => 0])
@php($siteTitle = app(\App\Services\SystemOptions::class)->get('site_title'))

<aside id="public-sidebar" data-drawer-backdrop="true" data-drawer-placement="right" role="dialog" aria-modal="true"
    class="public-sidebar fixed top-0 z-50 h-screen w-80 max-w-[85vw] translate-x-full overflow-y-auto bg-white p-5 shadow-2xl transition-transform focus:outline-none dark:bg-slate-900"
    tabindex="-1" aria-labelledby="public-sidebar-title" style="visibility: hidden">
    <div class="mb-7 flex items-center justify-between">
        <h2 id="public-sidebar-title" class="sr-only">منوی اصلی</h2>
        <x-logo />
        <button type="button" data-drawer-hide="public-sidebar" data-tooltip-target="public-sidebar-close-tooltip"
            aria-controls="public-sidebar" aria-label="بستن منو"
            class="rounded-lg p-2 text-slate-500 hover:bg-slate-100 focus:outline-none focus:ring-4 focus:ring-primary/20 dark:text-slate-400 dark:hover:bg-slate-800"><x-heroicon-o-x-mark
                class="h-6 w-6" /></button>
        <div id="public-sidebar-close-tooltip" role="tooltip"
            class="invisible absolute z-10 rounded-lg bg-slate-900 px-3 py-2 text-xs font-medium text-white opacity-0 shadow-sm">
            بستن منو<div class="tooltip-arrow" data-popper-arrow></div>
        </div>
    </div>

    @auth
        <div class="mb-4 rounded-lg bg-neutral p-3 text-white dark:bg-slate-800">
            <div class="mb-1 flex items-center gap-2">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary text-base font-black">
                    {{ mb_substr(auth()->user()->personalDisplayName(), 0, 1) }}</div>
                <div class="min-w-0">
                    <x-user-name :user="auth()->user()" class="text-sm font-bold" />
                    <p class="truncate text-xs text-white/60">{{ auth()->user()->mobile ?? auth()->user()->email }}</p>
                </div>
            </div>
        </div>
    @else
        <div class="mb-6 rounded-lg bg-primary-50 p-4">
            <p class="font-bold text-neutral dark:text-slate-100">به {{ $siteTitle }} خوش آمدید</p><a href="{{ route('login') }}"
                class="mt-2 inline-flex text-sm font-bold text-primary">ورود به حساب</a>
        </div>
    @endauth

    <nav class="space-y-1" aria-label="ناوبری اصلی">
        @auth
            <a href="{{ route('profile.edit') }}"
                @if (request()->routeIs('profile.*')) aria-current="page" @endif
                class="flex items-center gap-3 rounded-lg px-3 py-3 text-sm font-semibold text-neutral hover:bg-primary-50 hover:text-primary focus:outline-none focus:ring-4 focus:ring-primary/20 dark:text-slate-100 dark:hover:bg-primary/10"><x-heroicon-o-user-circle
                    class="h-5 w-5" /> <span class="sidebar-label">پروفایل</span></a>
            @if (auth()->user()->storefront?->isPubliclyEnabled())
                <a href="{{ url('/dashboard') }}"
                    @if (request()->routeIs('dashboard')) aria-current="page" @endif
                    class="flex items-center gap-3 rounded-lg px-3 py-3 text-sm font-semibold text-neutral hover:bg-primary-50 hover:text-primary focus:outline-none focus:ring-4 focus:ring-primary/20 dark:text-slate-100 dark:hover:bg-primary/10"><x-heroicon-o-rectangle-stack
                        class="h-5 w-5" /> <span class="sidebar-label">آگهی‌های من</span></a>
            @endif
            @if (auth()->user()->canImportListings())
                <a href="{{ route('listings.import.create') }}"
                    @if (request()->routeIs('listings.import.*')) aria-current="page" @endif
                    class="flex items-center gap-3 rounded-lg px-3 py-3 text-sm font-semibold text-neutral hover:bg-primary-50 hover:text-primary focus:outline-none focus:ring-4 focus:ring-primary/20 dark:text-slate-100 dark:hover:bg-primary/10"><x-heroicon-o-arrow-down-tray
                        class="h-5 w-5" /> <span class="sidebar-label">ایمپورت آگهی</span></a>
            @endif
            <a href="{{ route('reports.index') }}"
                @if (request()->routeIs('reports.index')) aria-current="page" @endif
                class="flex items-center gap-3 rounded-lg px-3 py-3 text-sm font-semibold text-neutral hover:bg-primary-50 hover:text-primary focus:outline-none focus:ring-4 focus:ring-primary/20 dark:text-slate-100 dark:hover:bg-primary/10"><x-heroicon-o-flag
                    class="h-5 w-5" /> <span class="sidebar-label">گزارش‌های من</span></a>
            @if (! auth()->user()->storefront?->isApproved())
                <a href="{{ route('storefront.edit') }}"
                    @if (request()->routeIs('storefront.edit')) aria-current="page" @endif
                    class="flex items-center gap-3 rounded-lg px-3 py-3 text-sm font-semibold text-neutral hover:bg-primary-50 hover:text-primary focus:outline-none focus:ring-4 focus:ring-primary/20 dark:text-slate-100 dark:hover:bg-primary/10"><x-heroicon-o-building-storefront
                        class="h-5 w-5" /> <span class="sidebar-label">درخواست پنل فروشگاهی</span></a>
            @endif
        @endauth
        <a href="{{ route('support.index') }}"
            @if (request()->routeIs('support.*')) aria-current="page" @endif
            class="flex items-center gap-3 rounded-lg px-3 py-3 text-sm font-semibold text-neutral hover:bg-primary-50 hover:text-primary focus:outline-none focus:ring-4 focus:ring-primary/20 dark:text-slate-100 dark:hover:bg-primary/10"><x-heroicon-o-chat-bubble-left-right
                class="h-5 w-5" /> <span class="sidebar-label">راهنما و پشتیبانی</span></a>
        @if (auth()->user()?->support_operator && !auth()->user()->isAdmin() && auth()->user()->can('workQueue', \App\Models\Support\Ticket::class))
            <a href="{{ route('admin.support.tickets.index') }}"
                class="flex items-center gap-3 rounded-lg px-3 py-3 text-sm font-semibold text-neutral hover:bg-primary-50 hover:text-primary dark:text-slate-100">
                <x-heroicon-o-lifebuoy class="h-5 w-5" /> <span class="sidebar-label">تیکت‌های واگذارشده</span>
            </a>
        @endif

        @auth
            @if (auth()->user()->canAccessAdminArea('dashboard'))
                <div class="my-3 border-t border-slate-100"></div>
                <a href="{{ route('admin.dashboard') }}"
                    @if (request()->routeIs('admin.dashboard')) aria-current="page" @endif
                    data-sidebar-active-tone="admin"
                    class="flex items-center gap-3 rounded-lg px-3 py-3 text-sm font-bold text-neutral hover:bg-accent/10 focus:outline-none focus:ring-4 focus:ring-accent/20 dark:text-slate-100"><x-heroicon-o-shield-check
                        class="h-5 w-5" /> <span class="sidebar-label">پنل مدیریت</span></a>
                <a href="{{ route('admin.listings.index') }}"
                    @if (request()->routeIs('admin.listings.*')) aria-current="page" @endif
                    class="flex items-center gap-3 rounded-lg px-3 py-3 text-sm font-semibold text-neutral hover:bg-accent/10 hover:text-accent focus:outline-none focus:ring-4 focus:ring-accent/20"><x-heroicon-o-rectangle-stack
                        class="h-5 w-5" /> <span class="sidebar-label">مدیریت آگهی‌ها</span></a>
            @endif
            <form method="POST" action="{{ route('logout') }}" class="mt-2">
                @csrf
                <button
                    class="flex w-full items-center gap-3 rounded-lg px-3 py-3 text-sm font-semibold text-error hover:bg-red-50 focus:outline-none focus:ring-4 focus:ring-error/20"><x-heroicon-o-arrow-left-start-on-rectangle
                        class="h-5 w-5" /> <span class="sidebar-label">خروج</span></button>
            </form>
        @endauth
    </nav>
</aside>
