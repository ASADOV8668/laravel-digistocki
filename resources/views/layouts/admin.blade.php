@php($systemOptions = app(\App\Services\SystemOptions::class))
@php($unreadNotifications = auth()->user()->unreadNotifications()->count())
<!DOCTYPE html>
<html lang="fa" dir="rtl" x-data="{ loaded: true, darkMode: false, sidebarOpen: false, sidebarCollapsed: false }" x-init="const storedTheme = localStorage.getItem('admin-dark-mode');
const storedSidebar = localStorage.getItem('admin-sidebar-collapsed');
darkMode = storedTheme ? JSON.parse(storedTheme) : false;
sidebarCollapsed = storedSidebar ? JSON.parse(storedSidebar) : false;
$watch('darkMode', value => localStorage.setItem('admin-dark-mode', JSON.stringify(value)));
$watch('sidebarCollapsed', value => localStorage.setItem('admin-sidebar-collapsed', JSON.stringify(value)))" :class="darkMode ? 'dark' : ''">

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
    <div x-cloak x-show="sidebarOpen" x-transition.opacity class="fixed inset-0 z-[9998] bg-gray-900/50 lg:hidden"
        @click="sidebarOpen = false" aria-hidden="true"></div>

    <div class="tailadmin-shell" data-admin-ui="tailadmin-v2" x-data="adminLayout()">
        <div class="flex h-screen overflow-hidden">
            <aside id="admin-sidebar" role="navigation" aria-label="منوی مدیریت"
                :class="[sidebarOpen ? 'translate-x-0' : 'translate-x-full lg:translate-x-0', sidebarCollapsed ? 'lg:w-[90px]' :
                    'lg:w-[290px]'
                ]"
                class="fixed inset-y-0 right-0 z-[9999] flex w-[290px] flex-col overflow-y-auto border-l border-gray-200 bg-white px-5 shadow-xl transition-all duration-300 dark:border-gray-800 dark:bg-gray-900 lg:static lg:shadow-none">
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
                    <button type="button" @click="sidebarOpen = false"
                        class="rounded-lg p-2 text-gray-500 hover:bg-gray-100 hover:text-gray-900 dark:hover:bg-white/5 dark:hover:text-white lg:hidden"
                        aria-label="بستن منو">
                        <x-heroicon-o-x-mark class="h-5 w-5" />
                    </button>
                </div>

                <nav class="admin-sidebar-nav min-h-0 flex-1 space-y-1 overflow-y-auto overscroll-contain py-4 lg:py-6" aria-label="ناوبری مدیریت">
                    @foreach (config('admin-menu') as [$label, $icon, $destination])
                        @if (is_string($destination))
                            <a href="{{ route($destination) }}" title="{{ $label }}"
                                class="menu-item {{ request()->routeIs($destination) ? 'menu-item-active' : 'menu-item-inactive' }}"
                                :class="sidebarCollapsed ? 'justify-center' : ''">
                                <x-dynamic-component :component="'heroicon-o-'.$icon" class="h-5 w-5 shrink-0" />
                                <span x-show="!sidebarCollapsed">{{ $label }}</span>
                            </a>
                        @else
                            <?php
                                $currentDevice = $deviceType ?? $brand->device_type ?? 'mobile';
                                $children = collect($destination)->filter(function ($item) {
                                    $route = $item[1] ?? null;
                                    $user = auth()->user();
                                    $module = explode('.', $route ?? '')[1] ?? null;
                                    $priorities = app(\App\Services\AdminPriorityModules::class);
                                    if ($module === 'priority-modules') {
                                        return $user && $priorities->isSenior($user);
                                    }
                                    if (isset(\App\Services\AdminPriorityModules::LABELS[$module]) && (! $user || ! $priorities->allows($user, $module))) {
                                        return false;
                                    }
                                    if ($route === 'admin.roles.index') {
                                        return !Route::has($route) || ($user && method_exists($user, 'isSeniorAdmin') && $user->isSeniorAdmin());
                                    }
                                    $area = match (explode('.', $route ?? '')[1] ?? null) {
                                        'brands', 'attributes' => 'catalog',
                                        'listing-packages' => 'listings',
                                        'users', 'storefronts', 'listings', 'listing-imports', 'media',
                                        'locations', 'reports', 'settings' => explode('.', $route)[1],
                                        default => null,
                                    };

                                    return $area === null || !$user || !method_exists($user, 'canAccessAdminArea') || $user->canAccessAdminArea($area);
                                })->map(function ($item) use ($currentDevice) {
                                    $parameters = $item[3] ?? [];
                                    $active = isset($item[1]) && request()->routeIs(...(array) ($item[2] ?? $item[1]))
                                        && (! isset($parameters['device_type']) || $parameters['device_type'] === $currentDevice);

                                    return [$item[0], $item[1] ?? null, $parameters, $active];
                                });
                                $activeGroup = $children->contains(fn ($item) => $item[3]);
                            ?>
                            @continue($children->isEmpty())
                            <div x-data="{ expanded: @js($activeGroup) }">
                                <button type="button" title="{{ $label }}" aria-controls="admin-menu-{{ $loop->index }}"
                                    :aria-expanded="(!sidebarCollapsed && expanded).toString()"
                                    @click="if (sidebarCollapsed) { sidebarCollapsed = false; expanded = true } else { expanded = !expanded }"
                                    class="menu-item w-full {{ $activeGroup ? 'menu-item-active' : 'menu-item-inactive' }}"
                                    :class="sidebarCollapsed ? 'justify-center' : ''">
                                    <x-dynamic-component :component="'heroicon-o-'.$icon" class="h-5 w-5 shrink-0" />
                                    <span x-show="!sidebarCollapsed" class="flex-1 text-start">{{ $label }}</span>
                                    <x-heroicon-o-chevron-down x-show="!sidebarCollapsed" ::class="expanded ? 'rotate-180' : ''" class="h-4 w-4 shrink-0" />
                                </button>
                                <ul id="admin-menu-{{ $loop->index }}" x-show="expanded && !sidebarCollapsed" x-cloak class="space-y-1 py-1 ps-4">
                                    @foreach ($children as [$childLabel, $childRoute, $parameters, $active])
                                        <li>
                                            @if ($childRoute && \Illuminate\Support\Facades\Route::has($childRoute))
                                                <a href="{{ route($childRoute, $parameters) }}" @if ($active) aria-current="page" @endif
                                                    class="menu-item {{ $active ? 'menu-item-active' : 'menu-item-inactive' }}">{{ $childLabel }}</a>
                                            @else
                                                <div class="flex flex-wrap items-center gap-x-2 px-3 py-2 text-xs text-gray-500 dark:text-gray-400">
                                                    <span>{{ $childLabel }}</span><span>در حال توسعه</span>
                                                </div>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    @endforeach
                    <a href="{{ route('admin.attributes.index') }}" title="ویژگی‌های محصول"
                        class="menu-item group {{ request()->routeIs('admin.attributes.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                        :class="sidebarCollapsed ? 'justify-center' : ''">
                        <x-heroicon-o-adjustments-horizontal
                            class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.attributes.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                        <span x-show="!sidebarCollapsed">ویژگی‌های محصول</span>
                    </a>

                    <p x-show="!sidebarCollapsed"
                        class="mb-3 mt-7 px-3 text-[10px] font-bold uppercase tracking-[0.16em] text-gray-400">سیستم
                    </p>
                    <a href="{{ route('admin.settings.edit') }}" title="تنظیمات"
                        class="menu-item group {{ request()->routeIs('admin.settings.*') ? 'menu-item-active' : 'menu-item-inactive' }}"
                        :class="sidebarCollapsed ? 'justify-center' : ''">
                        <x-heroicon-o-cog-6-tooth
                            class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.settings.*') ? 'menu-item-icon-active' : 'menu-item-icon-inactive' }}" />
                        <span x-show="!sidebarCollapsed">تنظیمات</span>
                    </a>
                    <a href="{{ route('home') }}" title="مشاهده سایت" class="menu-item group menu-item-inactive"
                        :class="sidebarCollapsed ? 'justify-center' : ''">
                        <x-heroicon-o-arrow-top-right-on-square class="menu-item-icon-inactive h-5 w-5 shrink-0" />
                        <span x-show="!sidebarCollapsed">مشاهده سایت</span>
                    </a>
                    @include('admin.support.menu')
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
                    <button type="button" @click="sidebarCollapsed = !sidebarCollapsed"
                        class="mt-3 hidden w-full items-center justify-center gap-2 rounded-lg px-3 py-2 text-xs font-bold text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-white/5 dark:hover:text-white lg:flex"
                        :title="sidebarCollapsed ? 'باز کردن منو' : 'جمع کردن منو'">
                        <x-heroicon-o-chevron-double-left class="h-4 w-4 transition-transform"
                            x-bind:class="sidebarCollapsed ? 'rotate-180' : ''" />
                        <span x-show="!sidebarCollapsed">جمع کردن منو</span>
                    </button>
                </div>
            </aside>

            <div class="relative flex min-w-0 flex-1 flex-col overflow-x-hidden overflow-y-auto">
                <header
                    class="sticky top-0 z-40 flex h-20 w-full shrink-0 items-center border-b border-gray-200 bg-white/90 px-4 backdrop-blur dark:border-gray-800 dark:bg-gray-900/90 sm:px-6 lg:px-8">
                    <div class="flex min-w-0 flex-1 items-center gap-4">
                        <button type="button" @click="sidebarOpen = true" :aria-expanded="sidebarOpen.toString()"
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
                    @if (request()->routeIs('admin.bale.mini', 'admin.bale.mini.*'))
                        @include('admin.partials.bale-mini-navigation')
                    @endif
                    {{ $slot }}
                </main>
            </div>
        </div>
    </div>
</body>

</html>
