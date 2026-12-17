@php($systemOptions = app(\App\Services\SystemOptions::class))
@php($unreadNotifications = auth()->user()->unreadNotifications()->count())
<!DOCTYPE html>
<html lang="fa" dir="rtl" x-data="adminLayout()" :class="darkMode ? 'dark' : ''">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="max-image-upload-mb" content="{{ $systemOptions->maxImageUploadMb() }}">
    <title>{{ $systemOptions->pageTitle($title ?? 'پنل مدیریت') }}</title>
    <meta name="theme-color" content="#111827">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" sizes="192x192" href="{{ asset('images/logo-192.png') }}">
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>

<body :class="darkMode ? 'bg-gray-900' : 'bg-gray-50'" class="font-sans antialiased">
    <div x-data="adminToast()" x-cloak x-show="visible" x-transition.opacity
        x-on:admin-notification.window="show($event.detail)" role="status" aria-live="polite"
        class="fixed inset-x-4 top-5 z-[10000] mx-auto flex max-w-md items-start gap-3 rounded-2xl border border-success/20 bg-white p-4 text-sm font-bold text-slate-700 shadow-2xl dark:border-gray-700 dark:bg-gray-800 dark:text-white">
        <span
            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-success/10 text-success"><x-heroicon-o-check-circle
                class="h-5 w-5" /></span>
        <span class="min-w-0"><strong class="block text-slate-900 dark:text-white" x-text="title"></strong><span
                class="mt-1 block text-xs font-medium text-slate-500 dark:text-slate-300"
                x-text="message"></span></span>
    </div>
    <div class="tailadmin-shell" data-admin-ui="tailadmin-v2">
        {{-- Keep the mobile backdrop inside the shell stacking context so it stays behind the sidebar. --}}
        <div x-cloak x-show="sidebarOpen" x-transition.opacity
            class="fixed inset-0 z-[40] bg-gray-900/50 lg:hidden"
            @click="sidebarOpen = false" aria-hidden="true"></div>
        <div class="flex min-h-[100dvh] flex-row overflow-visible lg:h-screen lg:overflow-hidden">
            <aside id="admin-sidebar" role="navigation"
                :data-open="sidebarOpen.toString()" aria-label="منوی مدیریت"
                :class="[sidebarOpen ? 'translate-x-0' : 'translate-x-full lg:translate-x-0', sidebarCollapsed ? 'lg:w-[90px]' :
                    'lg:w-[290px]'
                ]"
                class="admin-glass-sidebar fixed inset-y-0 right-0 left-auto z-[9999] flex w-[290px] flex-col overflow-hidden border-l border-gray-200 bg-white px-5 shadow-xl transition-transform duration-300 ease-out dark:border-gray-800 dark:bg-gray-900 lg:static lg:left-auto lg:shadow-none">
                <div
                    class="flex h-20 shrink-0 items-center justify-between border-b border-gray-100 dark:border-gray-800">
                    <a href="{{ route('admin.dashboard') }}" class="flex min-w-0 items-center gap-3"
                        title="داشبورد مدیریت">
                        <img src="{{ asset('images/logo.png') }}" alt="{{ $systemOptions->get('site_title') }}"
                            class="h-10 w-10 shrink-0">
                        <span x-show="!sidebarCollapsed" x-transition class="min-w-0">
                            <span
                                class="block truncate text-base font-black text-gray-900 dark:text-white">{{ $systemOptions->get('site_title') }}</span>
                            <span class="block truncate text-[10px] font-medium text-gray-400">پنل مدیریت سامانه</span>
                        </span>
                    </a>
                    <button type="button" x-ref="sidebarClose" @click="closeSidebar()"
                        class="rounded-lg p-2 text-gray-500 hover:bg-gray-100 hover:text-gray-900 dark:hover:bg-white/5 dark:hover:text-white lg:hidden"
                        aria-label="بستن منو">
                        <x-heroicon-o-x-mark class="h-5 w-5" />
                    </button>
                </div>

                <nav class="min-h-0 flex-1 overflow-y-auto overscroll-contain py-6" aria-label="ناوبری مدیریت">
                    @if (false)
                    <p x-show="!sidebarCollapsed"
                        class="mb-3 px-3 text-[10px] font-bold uppercase tracking-[0.16em] text-gray-400">نمای کلی</p>
                    <a href="{{ route('admin.dashboard') }}" title="داشبورد"
                        class="menu-item group {{ request()->routeIs('admin.dashboard') ? 'menu-item-active' : 'menu-item-inactive' }}"
                        :class="sidebarCollapsed ? 'justify-center' : ''">
                        <x-heroicon-o-squares-2x2
                            class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.dashboard') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                        <span x-show="!sidebarCollapsed">داشبورد</span>
                    </a>
                    <div x-data="{ financeOpen: {{ request()->routeIs('admin.finance.*') ? 'true' : 'false' }} }" class="mt-1">
                        <div class="flex items-center gap-1">
                            <a href="{{ route('admin.finance.index') }}" title="مدیریت مالی"
                                class="menu-item group flex-1 {{ request()->routeIs('admin.finance.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                                :class="sidebarCollapsed ? 'justify-center' : ''">
                                <x-heroicon-o-banknotes
                                    class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.finance.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                                <span x-show="!sidebarCollapsed">مدیریت مالی</span>
                            </a>
                        <button type="button" x-show="!sidebarCollapsed" @click.prevent.stop="const nav = $el.closest('nav'); const scrollTop = nav?.scrollTop ?? 0; financeOpen = !financeOpen; $nextTick(() => { if (nav) { nav.scrollTop = scrollTop; requestAnimationFrame(() => { nav.scrollTop = scrollTop; setTimeout(() => nav.scrollTop = scrollTop, 260); }) } })"
                                class="rounded-lg p-2 text-gray-400 transition hover:bg-gray-100 hover:text-primary dark:hover:bg-gray-800"
                                :aria-expanded="financeOpen" aria-controls="admin-finance-submenu" aria-label="نمایش زیرمنوی مدیریت مالی">
                                <x-heroicon-o-chevron-down class="h-4 w-4 transition-transform" x-bind:class="financeOpen ? 'rotate-180' : ''" />
                            </button>
                        </div>
                        <div id="admin-finance-submenu" x-show="financeOpen && !sidebarCollapsed" x-collapse x-cloak
                            class="mr-5 mt-1 space-y-1 border-r border-gray-200 pr-3 dark:border-gray-700">
                            @foreach (['سفارش‌ها', 'پرداخت‌ها', 'فاکتورها', 'بازپرداخت‌ها', 'مغایرت‌های مالی'] as $financeItem)
                                <span class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-xs font-bold text-gray-400 dark:text-gray-500"
                                    aria-disabled="true">
                                    <span>{{ $financeItem }}</span>
                                    <span class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-black text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">در حال توسعه</span>
                                </span>
                            @endforeach
                        </div>
                    </div>
                    <div x-data="{ packageOpen: {{ request()->routeIs('admin.listing-packages.*') ? 'true' : 'false' }} }" class="mt-1">
                        <div class="flex items-center gap-1">
                            <a href="{{ route('admin.listing-packages.index') }}" title="بسته‌ها و سهمیه آگهی"
                                class="menu-item group flex-1 {{ request()->routeIs('admin.listing-packages.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                                :class="sidebarCollapsed ? 'justify-center' : ''">
                                <x-heroicon-o-archive-box
                                    class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.listing-packages.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                                <span x-show="!sidebarCollapsed">بسته‌های آگهی</span>
                            </a>
                        <button type="button" x-show="!sidebarCollapsed" @click.prevent.stop="const nav = $el.closest('nav'); const scrollTop = nav?.scrollTop ?? 0; packageOpen = !packageOpen; $nextTick(() => { if (nav) { nav.scrollTop = scrollTop; requestAnimationFrame(() => { nav.scrollTop = scrollTop; setTimeout(() => nav.scrollTop = scrollTop, 260); }) } })"
                                class="rounded-lg p-2 text-gray-400 transition hover:bg-gray-100 hover:text-primary dark:hover:bg-gray-800"
                                :aria-expanded="packageOpen" aria-controls="admin-listing-packages-submenu" aria-label="نمایش زیرمنوی بسته‌ها و سهمیه آگهی">
                                <x-heroicon-o-chevron-down class="h-4 w-4 transition-transform" x-bind:class="packageOpen ? 'rotate-180' : ''" />
                            </button>
                        </div>
                        <div id="admin-listing-packages-submenu" x-show="packageOpen && !sidebarCollapsed" x-collapse x-cloak
                            class="mr-5 mt-1 space-y-1 border-r border-gray-200 pr-3 dark:border-gray-700">
                            @foreach (['تعریف بسته', 'تخصیص بسته', 'تمدید', 'انقضا', 'مصرف سهمیه', 'سقف آگهی فعال'] as $packageItem)
                                <span class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-xs font-bold text-gray-400 dark:text-gray-500"
                                    aria-disabled="true">
                                    <span>{{ $packageItem }}</span>
                                    <span class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-black text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">در حال توسعه</span>
                                </span>
                            @endforeach
                        </div>
                    </div>
                    @php($developmentAdminMenus = [
                        ['key' => 'wallet', 'title' => 'مدیریت مالی', 'items' => ['کیف پول و دفتر مالی', 'شارژ دستی', 'برداشت', 'اصلاح تراکنش']],
                        ['key' => 'financial-reports', 'title' => 'گزارش‌ها و تحلیل داده', 'items' => ['گزارش‌های مالی', 'درآمد', 'فروش بسته', 'تخفیف', 'بازپرداخت', 'تراکنش‌ها', 'خروجی Excel']],
                        ['key' => 'advertising', 'title' => 'تخفیف و تبلیغات', 'items' => ['آگهی ویژه', 'نردبان', 'جایگاه اول', 'بنر', 'فروشگاه منتخب', 'سفارش تبلیغات']],
                        ['key' => 'discounts', 'title' => 'تخفیف و تبلیغات', 'items' => ['کد تخفیف', 'کمپین زمان‌دار', 'محدودیت مصرف', 'فروشگاه‌های مشمول', 'گزارش استفاده']],
                        ['key' => 'reputation', 'title' => 'رتبه‌بندی فروشگاه‌ها', 'items' => ['داشبورد اعتبار فروشگاه', 'نظرات و امتیازها', 'درجات و نشان‌ها', 'رتبه‌بندی طبیعی', 'سوابق و گزارش‌های اعتبار']],
                        ['key' => 'reviews', 'title' => 'مدیریت راهنما و پشتیبانی', 'items' => ['نظرات در انتظار بررسی', 'گزارش تخلف', 'نظرات مشکوک', 'رد یا تأیید نظر']],
                        ['key' => 'security-records', 'title' => 'دسترسی و سوابق', 'items' => ['لاگ ورود', 'تغییر قیمت', 'تغییر سهمیه', 'عملیات مالی', 'تغییر نقش', 'عملیات مدیریتی']],
                        ['key' => 'notifications', 'title' => 'مرکز اعلان‌ها', 'items' => ['اعلان‌های مدیریت', 'انقضای بسته', 'نزدیک‌شدن به سقف سهمیه', 'کاهش امتیاز', 'نظر جدید', 'تخلف جدید', 'تاریخچه ارسال']],
                        ['key' => 'rules', 'title' => 'قوانین و سیاست‌ها', 'items' => ['قوانین سهمیه', 'انقضا', 'رتبه‌بندی', 'درجات و نشان‌ها', 'محدودیت تخفیف']],
                        ['key' => 'performance', 'title' => 'گزارش‌ها و تحلیل داده', 'items' => ['عملکرد فروشگاه‌ها و آگهی‌ها', 'میانگین پاسخ‌گویی', 'رشد فروش', 'روند امتیاز', 'روند آگهی‌ها']],
                    ])
                    @foreach ($developmentAdminMenus as $developmentMenu)
                        <div x-data="{ menuOpen: false }" class="mt-1">
                            <button type="button" @click.prevent.stop="const nav = $el.closest('nav'); const scrollTop = nav?.scrollTop ?? 0; menuOpen = !menuOpen; $nextTick(() => { if (nav) { nav.scrollTop = scrollTop; requestAnimationFrame(() => { nav.scrollTop = scrollTop; setTimeout(() => nav.scrollTop = scrollTop, 260); }) } })" class="menu-item group w-full {{ 'menu-item-inactive' }}"
                                :class="sidebarCollapsed ? 'justify-center' : ''" :aria-expanded="menuOpen"
                                aria-controls="admin-{{ $developmentMenu['key'] }}-submenu">
                                <x-heroicon-o-rectangle-stack class="menu-item-icon-inactive h-5 w-5 shrink-0" />
                                <span x-show="!sidebarCollapsed" class="min-w-0 flex-1 truncate text-right">{{ $developmentMenu['title'] }}</span>
                                <x-heroicon-o-chevron-down x-show="!sidebarCollapsed" class="h-4 w-4 shrink-0 text-gray-400 transition-transform" x-bind:class="menuOpen ? 'rotate-180' : ''" />
                            </button>
                            <div id="admin-{{ $developmentMenu['key'] }}-submenu" x-show="menuOpen && !sidebarCollapsed" x-collapse x-cloak
                                class="mr-5 mt-1 space-y-1 border-r border-gray-200 pr-3 dark:border-gray-700">
                                @foreach ($developmentMenu['items'] as $developmentItem)
                                    <span class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-xs font-bold text-gray-400 dark:text-gray-500" aria-disabled="true">
                                        <span>{{ $developmentItem }}</span>
                                        <span class="shrink-0 text-[9px] font-black text-amber-600 dark:text-amber-300">در حال توسعه</span>
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                    <p x-show="!sidebarCollapsed"
                        class="mb-3 mt-7 px-3 text-[10px] font-bold uppercase tracking-[0.16em] text-gray-400">مدیریت
                        آگهی‌ها</p>
                    <a href="{{ route('admin.listings.index') }}" title="آگهی‌ها"
                        class="menu-item group {{ request()->routeIs('admin.listings.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                        :class="sidebarCollapsed ? 'justify-center' : ''">
                        <x-heroicon-o-rectangle-stack
                            class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.listings.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                        <span x-show="!sidebarCollapsed">مدیریت آگهی‌ها</span>
                    </a>
                    <a href="{{ route('admin.media.index') }}" title="رسانه‌ها"
                        class="menu-item group {{ request()->routeIs('admin.media.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                        :class="sidebarCollapsed ? 'justify-center' : ''">
                        <x-heroicon-o-photo
                            class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.media.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                        <span x-show="!sidebarCollapsed">رسانه‌ها</span>
                    </a>
                    <a href="{{ route('admin.listing-imports.index') }}" title="ایمپورت آگهی"
                        class="menu-item group {{ request()->routeIs('admin.listing-imports.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                        :class="sidebarCollapsed ? 'justify-center' : ''">
                        <x-heroicon-o-arrow-down-tray
                            class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.listing-imports.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                        <span x-show="!sidebarCollapsed">ایمپورت آگهی</span>
                    </a>
                    <a href="{{ route('admin.listing-imports.terms.index') }}" title="اصطلاحات ایمپورت"
                        class="menu-item group mr-5 border-r border-gray-200 pr-3 text-sm {{ request()->routeIs('admin.listing-imports.terms.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                        :class="sidebarCollapsed ? 'justify-center' : ''">
                        <x-heroicon-o-language
                            class="h-4 w-4 shrink-0 {{ request()->routeIs('admin.listing-imports.terms.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                        <span x-show="!sidebarCollapsed">اصطلاحات ایمپورت</span>
                    </a>
                    @if (auth()->user()->canAccessAdminArea('listing-imports'))
                        <a href="{{ route('admin.listing-imports.test.create') }}" title="تست ایمپورت آگهی"
                            class="menu-item group mr-5 border-r border-gray-200 pr-3 text-sm {{ request()->routeIs('admin.listing-imports.test.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                            :class="sidebarCollapsed ? 'justify-center' : ''">
                            <x-heroicon-o-beaker
                                class="h-4 w-4 shrink-0 {{ request()->routeIs('admin.listing-imports.test.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                            <span x-show="!sidebarCollapsed">تست ایمپورت آگهی</span>
                        </a>
                    @endif
                    <a href="{{ route('admin.priority-modules.edit') }}" title="کنترل اولویت‌ها"
                        class="menu-item group mr-5 border-r border-gray-200 pr-3 text-sm {{ request()->routeIs('admin.priority-modules.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                        :class="sidebarCollapsed ? 'justify-center' : ''">
                        <x-heroicon-o-adjustments-horizontal
                            class="h-4 w-4 shrink-0 {{ request()->routeIs('admin.priority-modules.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                        <span x-show="!sidebarCollapsed">کنترل اولویت‌ها</span>
                    </a>
                    <a href="{{ route('admin.users.index') }}" title="کاربران"
                        class="menu-item group {{ request()->routeIs('admin.users.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                        :class="sidebarCollapsed ? 'justify-center' : ''">
                        <x-heroicon-o-users
                            class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.users.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                        <span x-show="!sidebarCollapsed">مدیریت کاربران</span>
                    </a>
                    @if (auth()->user()->isSeniorAdmin())
                        <a href="{{ route('admin.roles.index') }}" title="کنترل دسترسی"
                            class="menu-item group {{ request()->routeIs('admin.roles.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                            :class="sidebarCollapsed ? 'justify-center' : ''"
                            aria-label="کنترل دسترسی مدیران">
                            <x-heroicon-o-lock-closed
                                class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.roles.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                            <span x-show="!sidebarCollapsed">کنترل دسترسی</span>
                        </a>
                    @endif
                    <a href="{{ route('admin.storefronts.index') }}" title="فروشگاه‌ها"
                        class="menu-item group {{ request()->routeIs('admin.storefronts.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                        :class="sidebarCollapsed ? 'justify-center' : ''">
                        <x-heroicon-o-building-storefront
                            class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.storefronts.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                        <span x-show="!sidebarCollapsed">مدیریت فروشگاه‌ها</span>
                    </a>
                    <a href="{{ route('admin.locations.index') }}" title="استان‌ها و شهرها"
                        class="menu-item group {{ request()->routeIs('admin.locations.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                        :class="sidebarCollapsed ? 'justify-center' : ''"
                        @if (request()->routeIs('admin.locations.*')) aria-current="page" @endif>
                        <x-heroicon-o-map-pin
                            class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.locations.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                        <span x-show="!sidebarCollapsed">استان‌ها و شهرها</span>
                    </a>
                    <a href="{{ route('admin.reports.index') }}" title="گزارش‌ها"
                        class="menu-item group {{ request()->routeIs('admin.reports.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                        :class="sidebarCollapsed ? 'justify-center' : ''">
                        <x-heroicon-o-flag
                            class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.reports.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                        <span x-show="!sidebarCollapsed">گزارش‌های تخلف</span>
                    </a>

                    <p x-show="!sidebarCollapsed"
                        class="mb-3 mt-7 px-3 text-[10px] font-bold uppercase tracking-[0.16em] text-gray-400">کاتالوگ
                    </p>
                    @foreach (\App\Models\PhoneModel::DEVICE_TYPES as $type => $label)
                        @php($catalogActive = request()->routeIs('admin.brands.*', 'admin.phone-series.*', 'admin.phone-models.*') && ($deviceType ?? $brand->device_type ?? 'mobile') === $type)
                        <a href="{{ route('admin.brands.index', ['device_type' => $type]) }}" title="کاتالوگ {{ $label }}"
                            class="menu-item group {{ $catalogActive ? 'menu-item-active' : 'menu-item-inactive' }}"
                            :class="sidebarCollapsed ? 'justify-center' : ''">
                            <x-heroicon-o-rectangle-stack
                                class="h-5 w-5 shrink-0 {{ $catalogActive ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                            <span x-show="!sidebarCollapsed">کاتالوگ {{ $label }}</span>
                        </a>
                    @endforeach
                    <a href="{{ route('admin.attributes.index') }}" title="ویژگی‌های محصول"
                        class="menu-item group {{ request()->routeIs('admin.attributes.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                        :class="sidebarCollapsed ? 'justify-center' : ''">
                        <x-heroicon-o-adjustments-horizontal
                            class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.attributes.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                        <span x-show="!sidebarCollapsed">ویژگی‌های محصول</span>
                    </a>
                    <div x-data="{ vocabularyOpen: false }" class="mt-1">
                        <button type="button" @click="vocabularyOpen = !vocabularyOpen" class="menu-item group w-full menu-item-inactive"
                            :class="sidebarCollapsed ? 'justify-center' : ''" :aria-expanded="vocabularyOpen" aria-controls="catalog-vocabulary-menu" title="فرهنگ واژگان">
                            <x-heroicon-o-language class="menu-item-icon-inactive h-5 w-5 shrink-0" />
                            <span x-show="!sidebarCollapsed" class="min-w-0 flex-1 text-right">فرهنگ واژگان</span>
                            <span x-show="!sidebarCollapsed" class="shrink-0 text-[9px] font-black text-amber-600 dark:text-amber-300">در حال توسعه</span>
                        </button>
                        <div id="catalog-vocabulary-menu" x-show="vocabularyOpen && !sidebarCollapsed" x-cloak class="mr-5 mt-1 space-y-1 border-r border-gray-200 pr-3 dark:border-gray-700">
                            @foreach (['فهرست واژگان', 'دسته‌بندی واژگان', 'ترجمه‌ها و مترادف‌ها', 'پیشنهادهای خودکار'] as $vocabularyItem)
                                <span class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-xs font-bold text-gray-400 dark:text-gray-500" aria-disabled="true">
                                    <span>{{ $vocabularyItem }}</span>
                                    <span class="shrink-0 text-[9px] font-black text-amber-600 dark:text-amber-300">در حال توسعه</span>
                                </span>
                            @endforeach
                        </div>
                    </div>
                    @if (auth()->user()->canAccessAdminArea('search'))
                        <a href="{{ route('admin.search.index') }}" title="مدیریت جستجو"
                            class="menu-item group {{ request()->routeIs('admin.search.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                            :class="sidebarCollapsed ? 'justify-center' : ''">
                            <x-heroicon-o-magnifying-glass
                                class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.search.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                        <span x-show="!sidebarCollapsed">مدیریت جستجو و هوش مصنوعی</span>
                        </a>
                        <a href="{{ route('admin.search-analytics.index') }}" title="تحلیل و مانیتورینگ جستجو"
                            class="menu-item group {{ request()->routeIs('admin.search-analytics.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                            :class="sidebarCollapsed ? 'justify-center' : ''">
                            <x-heroicon-o-chart-bar
                                class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.search-analytics.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                                <span x-show="!sidebarCollapsed">تحلیل و مانیتورینگ جستجو</span>
                        </a>
                    @endif

                    <p x-show="!sidebarCollapsed"
                        class="mb-3 mt-7 px-3 text-[10px] font-bold uppercase tracking-[0.16em] text-gray-400">سیستم
                    </p>
                    <a href="{{ route('admin.settings.edit') }}" title="تنظیمات"
                        class="menu-item group {{ request()->routeIs('admin.settings.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                        :class="sidebarCollapsed ? 'justify-center' : ''">
                        <x-heroicon-o-cog-6-tooth
                            class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.settings.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                        <span x-show="!sidebarCollapsed">تنظیمات عمومی</span>
                    </a>
                    <a href="{{ route('home') }}" title="مشاهده سایت" class="menu-item group menu-item-inactive"
                        :class="sidebarCollapsed ? 'justify-center' : ''">
                        <x-heroicon-o-arrow-top-right-on-square class="menu-item-icon-inactive h-5 w-5 shrink-0" />
                        <span x-show="!sidebarCollapsed">مشاهده سایت</span>
                    </a>
                    @include('admin.support.menu')
                    @endif
                    @include('admin.partials.navigation-v3')
                </nav>

                <div class="border-t border-gray-100 py-4 dark:border-gray-800">
                    <div class="flex items-center gap-3 rounded-xl bg-gray-50 p-3 dark:bg-white/5"
                        :class="sidebarCollapsed ? 'justify-center' : ''">
                        <div
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-black text-white">
                            {{ mb_substr(auth()->user()->name, 0, 1) }}</div>
                        <div x-show="!sidebarCollapsed" class="min-w-0">
                            <p class="truncate text-sm font-bold text-gray-800 dark:text-white">
                                {{ auth()->user()->name }}</p>
                            <p class="truncate text-xs text-gray-400">{{ auth()->user()->administrationRoleLabel() }}</p>
                        </div>
                        <form x-show="!sidebarCollapsed" method="POST" action="{{ route('logout') }}"
                            class="mr-auto">
                            @csrf
                            <button
                                class="rounded-lg p-2 text-gray-400 transition hover:bg-white hover:text-primary dark:hover:bg-white/10"
                                aria-label="خروج"><x-heroicon-o-arrow-left-start-on-rectangle
                                    class="h-5 w-5" /></button>
                        </form>
                    </div>
                    <button type="button" @click="desktopCollapsed = !desktopCollapsed"
                        class="mt-3 hidden w-full items-center justify-center gap-2 rounded-lg px-3 py-2 text-xs font-bold text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-white/5 dark:hover:text-white lg:flex"
                        :title="sidebarCollapsed ? 'باز کردن منو' : 'جمع کردن منو'">
                        <x-heroicon-o-chevron-double-left class="h-4 w-4 transition-transform"
                            x-bind:class="sidebarCollapsed ? 'rotate-180' : ''" />
                        <span x-show="!sidebarCollapsed">جمع کردن منو</span>
                    </button>
                </div>
            </aside>

            <div class="relative flex min-h-0 min-w-0 flex-1 flex-col overflow-x-hidden overflow-y-auto">
                <header
                    class="admin-glass-header sticky top-0 z-40 flex h-20 w-full shrink-0 items-center border-b border-gray-200 bg-white/90 px-4 backdrop-blur dark:border-gray-800 dark:bg-gray-900/90 sm:px-6 lg:px-8">
                    <div class="flex min-w-0 flex-1 items-center gap-4">
                        <button type="button" x-ref="sidebarToggle" @click="toggleSidebar()" :aria-expanded="sidebarOpen.toString()"
                            aria-controls="admin-sidebar"
                            class="rounded-lg border border-gray-200 p-2 text-gray-500 transition hover:bg-gray-50 hover:text-gray-900 dark:border-gray-700 dark:hover:bg-white/5 dark:hover:text-white lg:hidden"
                            aria-label="باز کردن منو"><x-heroicon-o-bars-3 class="h-5 w-5" /></button>
                        <div class="hidden min-w-0 md:block">
                            <p class="text-xs font-medium text-gray-400">خوش آمدید، {{ auth()->user()->name }}</p>
                            <h1 class="mt-1 truncate text-lg font-black text-gray-900 dark:text-white">
                                {{ $title ?? 'پنل مدیریت' }}</h1>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 sm:gap-3">
                        <button type="button" @click="darkMode = !darkMode"
                            class="flex h-10 w-10 items-center justify-center rounded-lg border border-gray-200 text-gray-500 transition hover:bg-gray-50 hover:text-gray-900 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5"
                            :aria-label="darkMode ? 'حالت روشن' : 'حالت تاریک'">
                            <x-heroicon-o-sun x-show="darkMode" class="h-5 w-5" />
                            <x-heroicon-o-moon x-show="!darkMode" class="h-5 w-5" />
                        </button>
                        <a href="{{ route('admin.notifications.index') }}"
                            class="relative flex h-10 w-10 items-center justify-center rounded-lg border border-gray-200 text-gray-500 transition hover:bg-gray-50 hover:text-gray-900 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5"
                            aria-label="اعلان‌ها" data-admin-notifications-link>
                            <x-heroicon-o-bell class="h-5 w-5" />
                            @if ($unreadNotifications)
                                <span data-admin-unread-notifications-badge
                                    class="absolute -right-1 -top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1 text-[10px] font-black text-white ring-2 ring-white dark:ring-gray-900"
                                    aria-label="{{ $unreadNotifications }} اعلان خوانده‌نشده">
                                    {{ \App\Support\PersianNumber::digits($unreadNotifications > 99 ? '99+' : $unreadNotifications) }}
                                </span>
                            @endif
                        </a>
                        <div x-data="{ open: false }" class="relative">
                            <button type="button" @click="open = !open"
                                class="flex items-center gap-2 rounded-lg p-1.5 transition hover:bg-gray-50 dark:hover:bg-white/5"
                                aria-label="منوی کاربر">
                                <span
                                    class="flex h-9 w-9 items-center justify-center rounded-full bg-primary text-sm font-black text-white">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
                                <x-heroicon-o-chevron-down class="hidden h-4 w-4 text-gray-400 sm:block" />
                            </button>
                            <div x-cloak x-show="open" x-transition @click.outside="open = false"
                                class="absolute left-0 top-12 z-50 w-56 rounded-xl border border-gray-200 bg-white p-2 shadow-xl dark:border-gray-700 dark:bg-gray-800">
                                <div class="border-b border-gray-100 px-3 py-2 dark:border-gray-700">
                                    <p class="truncate text-sm font-bold text-gray-800 dark:text-white">
                                        {{ auth()->user()->name }}</p>
                                    <p class="truncate text-xs text-gray-400">{{ auth()->user()->mobile }}</p>
                                </div>
                                <a href="{{ route('home') }}"
                                    class="mt-1 flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-gray-600 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-white/5"><x-heroicon-o-arrow-top-right-on-square
                                        class="h-4 w-4" /> مشاهده سایت</a>
                                <form method="POST" action="{{ route('logout') }}">@csrf<button
                                        class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm text-red-500 hover:bg-red-50 dark:hover:bg-red-500/10"><x-heroicon-o-arrow-left-start-on-rectangle
                                            class="h-4 w-4" /> خروج</button></form>
                            </div>
                        </div>
                    </div>
                </header>

                @if (session('status'))
                    <div
                        class="mx-4 mt-5 rounded-xl border border-secondary/20 bg-secondary/10 p-4 text-sm font-bold text-success sm:mx-6 lg:mx-8">
                        {{ session('status') }}</div>
                @endif
                @if (session('error'))
                    <div
                        class="mx-4 mt-5 rounded-xl border border-error/20 bg-error/10 p-4 text-sm font-bold text-error sm:mx-6 lg:mx-8"
                        role="alert">
                        {{ session('error') }}
                    </div>
                @endif

                @isset($header)
                    <div class="px-4 pt-6 sm:px-6 lg:px-8">{{ $header }}</div>
                @endisset

                <main id="main-content" tabindex="-1" aria-label="محتوای اصلی پنل مدیریت"
                    class="tailadmin-main mx-auto w-full max-w-[1600px] p-4 pb-20 sm:p-6 md:pb-6 lg:p-8">
                    {{ $slot }}
                </main>
            </div>
        </div>
    </div>
    @stack('scripts')
</body>

</html>
