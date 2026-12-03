@props(['unreadNotifications' => 0, 'showBack' => true])
@php($siteTitle = app(\App\Services\SystemOptions::class)->get('site_title'))

<header class="sticky top-0 z-30 border-b border-slate-100 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-950/95">
    <div class="flex h-16 items-center justify-between px-4">
        <button type="button" data-drawer-target="public-sidebar" data-drawer-show="public-sidebar"
            data-drawer-placement="right" aria-controls="public-sidebar" aria-label="باز کردن منو"
                    class="rounded-lg p-2 text-neutral transition-all duration-300 hover:bg-primary-50 hover:text-primary focus:outline-none focus:ring-4 focus:ring-primary/20 dark:text-slate-100 dark:hover:bg-primary/10">
            <x-heroicon-o-bars-3 class="h-6 w-6" />
        </button>

        <a href="{{ route('home') }}" aria-label="{{ $siteTitle }}"
            class="mx-auto inline-flex items-center justify-center rounded-lg p-1">
            <img src="{{ asset('images/logo.png') }}" alt="{{ $siteTitle }}" class="h-10 w-10 object-contain" />
        </a>

        <div class="flex items-center gap-1">
            @auth
                <a href="{{ route('profile.edit') }}" aria-label="پروفایل"
                    class="rounded-lg p-2 text-neutral transition-all duration-300 hover:bg-primary-50 hover:text-primary focus:outline-none focus:ring-4 focus:ring-primary/20 dark:text-slate-100 dark:hover:bg-primary/10">
                    <x-heroicon-o-user-circle class="h-5 w-5" />
                </a>
                <a href="{{ route('notifications.index') }}" aria-label="اعلان‌ها" data-notifications-button
                    class="relative rounded-lg p-2 text-neutral transition-all duration-300 hover:bg-primary-50 hover:text-primary focus:outline-none focus:ring-4 focus:ring-primary/20 dark:text-slate-100 dark:hover:bg-primary/10">
                    <x-heroicon-o-bell class="h-5 w-5" />
                    @if ($unreadNotifications)
                        <span data-unread-notifications-badge
                            class="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-primary px-1 text-[9px] font-black text-white"
                            aria-label="{{ \App\Support\PersianNumber::digits($unreadNotifications) }} اعلان خوانده‌نشده">{{ \App\Support\PersianNumber::digits($unreadNotifications > 99 ? '+99' : $unreadNotifications) }}</span>
                    @endif
                </a>
            @else
                <span class="sr-only">اعلان‌ها</span>
            @endauth
            <button type="button" data-theme-toggle aria-pressed="false" aria-label="تغییر حالت روز و شب"
                class="rounded-lg p-2 text-neutral transition-all duration-300 hover:bg-primary-50 hover:text-primary focus:outline-none focus:ring-4 focus:ring-primary/20 dark:text-slate-100 dark:hover:bg-primary/10">
                <x-heroicon-o-moon data-theme-icon-light class="h-5 w-5" />
                <x-heroicon-o-sun data-theme-icon-dark class="hidden h-5 w-5" />
            </button>
            @if ($showBack)
                <button type="button" onclick="history.back()" aria-label="بازگشت"
                    class="rounded-lg p-2 text-neutral transition-all duration-300 hover:bg-slate-100 focus:outline-none focus:ring-4 focus:ring-primary/20 dark:text-slate-100 dark:hover:bg-slate-800">
                    <x-heroicon-o-arrow-left class="h-6 w-6" />
                </button>
            @endif
        </div>
    </div>
</header>

<script>
    (() => {
        const initPublicSidebarFallback = () => {
            const sidebar = document.getElementById('public-sidebar');
            if (!sidebar || sidebar.dataset.inlineDrawerReady === 'true') return;

            let backdrop;
            const setOpen = (open) => {
                sidebar.style.transform = open ? 'translateX(0)' : 'translateX(100%)';
                sidebar.setAttribute('aria-hidden', String(!open));
                document.querySelectorAll('[data-drawer-target="public-sidebar"]').forEach((button) => {
                    button.setAttribute('aria-expanded', String(open));
                });
                if (open) {
                    if (!backdrop) {
                        backdrop = document.createElement('div');
                        backdrop.className = 'fixed inset-0 z-40 bg-slate-900/50';
                        backdrop.addEventListener('click', () => setOpen(false));
                    }
                    document.body.appendChild(backdrop);
                    document.body.classList.add('overflow-hidden');
                } else {
                    backdrop?.remove();
                    document.body.classList.remove('overflow-hidden');
                }
            };

            document.addEventListener('click', (event) => {
                const trigger = event.target.closest('[data-drawer-target="public-sidebar"]');
                const closer = event.target.closest('[data-drawer-hide="public-sidebar"]');
                if (trigger) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    setOpen(true);
                } else if (closer) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    setOpen(false);
                }
            }, true);
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && sidebar.getAttribute('aria-hidden') === 'false') setOpen(false);
            });
            setOpen(false);
            sidebar.dataset.inlineDrawerReady = 'true';
        };

        if (document.getElementById('public-sidebar')) initPublicSidebarFallback();
        else document.addEventListener('DOMContentLoaded', initPublicSidebarFallback, { once: true });
    })();
</script>
