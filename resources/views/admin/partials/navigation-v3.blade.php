@php
    $navLink = fn (string $label, string $route, string|array $active, array $params = []): array => [
        'label' => $label,
        'href' => route($route, $params),
        'active' => request()->routeIs(...(array) $active),
    ];

    $navDev = fn (string $label): array => ['label' => $label, 'dev' => true];
    $catalogNavLink = fn (string $label, string $type): array => [
        'label' => 'کاتالوگ '.$label,
        'href' => route('admin.brands.index', ['device_type' => $type]),
        'active' => request()->routeIs('admin.brands.*', 'admin.phone-series.*', 'admin.phone-models.*')
            && request()->query('device_type', 'mobile') === $type,
    ];

    $adminGroups = [
        ['key' => 'users', 'title' => 'مدیریت کاربران', 'items' => [$navLink('همه کاربران', 'admin.users.index', 'admin.users.*')]],
        ['key' => 'stores', 'title' => 'مدیریت فروشگاه‌ها', 'items' => [
            $navLink('همه فروشگاه‌ها', 'admin.storefronts.index', ['admin.storefronts.index', 'admin.storefronts.edit', 'admin.storefronts.show']),
            $navLink('شرایط و قوانین فروشگاه‌ها', 'admin.storefronts.terms.index', 'admin.storefronts.terms.*'),
            $navDev('پرونده و احراز هویت'), $navDev('شعب و کارکنان'),
        ]],
        ['key' => 'listings', 'title' => 'مدیریت آگهی‌ها', 'items' => [
            $navLink('مدیریت آگهی‌ها', 'admin.listings.index', ['admin.listings.index', 'admin.listings.create', 'admin.listings.edit']),
            $navLink('رسانه‌ها', 'admin.media.index', 'admin.media.*'),
            $navLink('ایمپورت آگهی', 'admin.listing-imports.index', 'admin.listing-imports.index'),
            $navLink('اصطلاحات ایمپورت', 'admin.listing-imports.terms.index', 'admin.listing-imports.terms.*'),
            auth()->user()->canAccessAdminArea('listing-imports') ? $navLink('تست ایمپورت آگهی', 'admin.listing-imports.test.create', 'admin.listing-imports.test.*') : null,
            auth()->user()->canAccessAdminArea('listing-imports') ? $navLink('ایمپورت خودکار آگهی', 'admin.listing-imports.automatic.index', 'admin.listing-imports.automatic.*') : null,
            auth()->user()->canAccessAdminArea('listing-imports') && config('price_lists.enabled', true) ? $navLink('مدیریت لیست قیمت', 'admin.price-lists.index', 'admin.price-lists.index') : null,
            auth()->user()->canAccessAdminArea('listing-imports') && config('price_lists.enabled', true) ? $navLink('تست انتشار لیست قیمت', 'admin.price-lists.test.create', 'admin.price-lists.test.*') : null,
            auth()->user()->isSeniorAdmin() ? $navLink('کنترل اولویت‌ها', 'admin.priority-modules.edit', 'admin.priority-modules.*') : null,
            $navDev('قوانین انتشار و سهمیه فروشگاه‌ها'),
            $navLink('گزارش‌های تخلف', 'admin.reports.index', 'admin.reports.*'),
            $navLink('بایگانی آگهی‌ها', 'admin.listings.archive', 'admin.listings.archive'),
        ]],
        ['key' => 'catalog', 'title' => 'کاتالوگ محصولات', 'items' => collect(\App\Models\PhoneModel::DEVICE_TYPES)
            ->map(fn ($label, $type) => $catalogNavLink($label, $type))
            ->push($navLink('ویژگی‌های محصول', 'admin.attributes.index', 'admin.attributes.*'))
            ->push($navLink('همگام‌سازی کاتالوگ', 'admin.catalog.sync.index', 'admin.catalog.sync.*'))
            ->push(['label' => 'فرهنگ واژگان', 'children' => array_map($navDev, ['فهرست واژگان', 'دسته‌بندی واژگان', 'ترجمه‌ها و مترادف‌ها', 'پیشنهادهای خودکار'])])
            ->values()->all()],
        ['key' => 'packages', 'title' => 'بسته‌های آگهی', 'items' => [$navLink('بسته‌ها و سهمیه آگهی', 'admin.listing-packages.index', 'admin.listing-packages.*'), $navDev('تمدید و انقضا')]],
        ['key' => 'finance', 'title' => 'مدیریت مالی', 'items' => [$navLink('داشبورد مالی', 'admin.finance.index', 'admin.finance.index'), $navLink('پیش‌نویس سفارش بسته', 'admin.finance.orders.index', 'admin.finance.orders.*'), $navDev('پرداخت‌ها'), $navDev('کیف پول و دفتر مالی'), $navDev('فاکتورها'), $navDev('بازپرداخت و مغایرت'), $navDev('گزارش‌های درآمد')]],
        ['key' => 'marketing', 'title' => 'تخفیف و تبلیغات', 'items' => [$navLink('داشبورد تخفیف و تبلیغات', 'admin.marketing.index', 'admin.marketing.*'), $navDev('کدهای تخفیف و کمپین‌ها'), $navDev('آگهی ویژه و نردبان'), $navDev('بنر و جایگاه نمایش'), $navDev('فروشگاه‌های منتخب'), $navDev('تعرفه‌ها و گزارش عملکرد')]],
        ['key' => 'reputation', 'title' => 'رتبه‌بندی فروشگاه‌ها', 'items' => [$navLink('داشبورد اعتبار فروشگاه', 'admin.reputation.index', 'admin.reputation.*'), $navDev('نظرات و امتیازها'), $navDev('درجات و نشان‌ها'), $navDev('رتبه‌بندی طبیعی'), $navDev('سوابق و گزارش‌های اعتبار')]],
        ['key' => 'search', 'title' => 'مدیریت جستجو و هوش مصنوعی', 'items' => [auth()->user()->canAccessAdminArea('search') ? $navLink('مدیریت جستجو', 'admin.search.index', 'admin.search.*') : null, auth()->user()->canAccessAdminArea('search') ? $navLink('تحلیل و مانیتورینگ جستجو', 'admin.search-analytics.index', 'admin.search-analytics.*') : null, $navDev('ثبت آگهی صوتی'), $navDev('پیشنهاد و جستجوی هوشمند')]],
        ['key' => 'content', 'title' => 'مدیریت محتوا', 'items' => [$navDev('صفحات و بنرهای محتوایی'), $navDev('راهنما و سئو')]],
        ['key' => 'support', 'title' => 'مدیریت راهنما و پشتیبانی', 'items' => [$navLink('مقالات راهنما', 'admin.support.content.index', 'admin.support.*', ['section' => 'articles']), $navLink('پرسش‌های متداول', 'admin.support.content.index', 'admin.support.*', ['section' => 'faqs']), $navLink('اطلاعیه‌ها و راهنمای کاربران', 'admin.support.content.index', 'admin.support.*', ['section' => 'announcements']), $navDev('تیکت‌ها و شکایات')]],
        ['key' => 'notifications', 'title' => 'مرکز اعلان‌ها', 'items' => [$navLink('داشبورد اعلان‌ها', 'admin.notification-center.index', 'admin.notification-center.*'), $navLink('اعلان‌های مدیریت', 'admin.notifications.index', 'admin.notifications.*'), $navDev('قالب‌های پیام و کانال‌های ارسال'), $navDev('هشدارهای انقضا و تمدید بسته'), $navDev('اعلان‌های اعتبار فروشگاه'), $navDev('تاریخچه ارسال')]],
        ['key' => 'reports', 'title' => 'گزارش‌ها و تحلیل داده', 'items' => [$navDev('گزارش‌های مالی'), $navDev('عملکرد فروشگاه‌ها و آگهی‌ها')]],
        ['key' => 'access', 'title' => 'دسترسی و سوابق', 'items' => [auth()->user()->isSeniorAdmin() ? $navLink('داشبورد دسترسی و سوابق', 'admin.access-records.index', 'admin.access-records.*') : null, auth()->user()->isSeniorAdmin() ? $navLink('نقش‌ها و مجوزها', 'admin.roles.index', 'admin.roles.*') : null, $navDev('سوابق فعالیت کاربران'), $navDev('سوابق اقدامات مدیران'), $navDev('نشست‌ها و رویدادهای امنیتی')]],
        ['key' => 'policies', 'title' => 'قوانین و سیاست‌ها', 'items' => [$navDev('قوانین سهمیه'), $navDev('قوانین انقضا'), $navDev('قوانین رتبه‌بندی'), $navDev('قوانین درجات و نشان‌ها'), $navDev('محدودیت‌های تخفیف')]],
        ['key' => 'system', 'title' => 'تنظیمات و زیرساخت', 'items' => [$navLink('تنظیمات عمومی', 'admin.settings.edit', 'admin.settings.*'), $navLink('استان‌ها و شهرها', 'admin.locations.index', 'admin.locations.*'), $navDev('سرویس‌ها و وضعیت سامانه')]],
    ];

    $adminGroups = collect($adminGroups)->map(fn ($group) => [
        ...$group,
        'items' => collect($group['items'])->filter()->values()->all(),
    ])->filter(fn ($group) => $group['items'] !== [])->values();
@endphp

<a href="{{ route('admin.dashboard') }}" class="menu-item {{ request()->routeIs('admin.dashboard') ? 'menu-item-active' : 'menu-item-inactive' }}">
    <x-heroicon-o-squares-2x2 class="h-5 w-5 shrink-0" /><span x-show="!sidebarCollapsed">داشبورد</span>
</a>

@php($groupIcons = [
    'users' => 'heroicon-o-users', 'stores' => 'heroicon-o-building-storefront',
    'listings' => 'heroicon-o-megaphone', 'catalog' => 'heroicon-o-cube',
    'packages' => 'heroicon-o-archive-box', 'finance' => 'heroicon-o-wallet',
    'marketing' => 'heroicon-o-receipt-percent', 'reputation' => 'heroicon-o-trophy',
    'search' => 'heroicon-o-magnifying-glass', 'content' => 'heroicon-o-document-text',
      'support' => 'heroicon-o-lifebuoy', 'notifications' => 'heroicon-o-bell',
    'reports' => 'heroicon-o-chart-bar', 'access' => 'heroicon-o-shield-check',
    'policies' => 'heroicon-o-scale', 'system' => 'heroicon-o-cog-6-tooth',
])
  @php($groupIconTones = [
      'users' => 'is-blue', 'stores' => 'is-pink', 'listings' => 'is-red',
      'catalog' => 'is-cyan', 'packages' => 'is-green', 'finance' => 'is-orange',
      'marketing' => 'is-pink', 'reputation' => 'is-yellow', 'search' => 'is-violet',
      'content' => 'is-blue', 'support' => 'is-cyan', 'notifications' => 'is-red',
      'reports' => 'is-violet', 'access' => 'is-green', 'policies' => 'is-yellow',
      'system' => 'is-slate',
  ])

@foreach ($adminGroups as $group)
    @php($groupActive = collect($group['items'])->contains(fn ($item) => ($item['active'] ?? false)))
    <div x-data="{ open: {{ $groupActive ? 'true' : 'false' }} }" class="mt-1">
        <button type="button" @click.prevent.stop="const nav = $el.closest('nav'); const scrollTop = nav?.scrollTop ?? 0; open = !open; $nextTick(() => { if (nav) { nav.scrollTop = scrollTop; requestAnimationFrame(() => { nav.scrollTop = scrollTop; setTimeout(() => nav.scrollTop = scrollTop, 260); }) } })" class="admin-nav-group menu-item w-full menu-item-inactive"
            :class="sidebarCollapsed ? 'justify-center' : ''" :aria-expanded="open" aria-controls="admin-nav-{{ $group['key'] }}">
                <span class="admin-nav-group-icon {{ $groupIconTones[$group['key']] ?? 'is-slate' }}" aria-hidden="true">
                    <x-dynamic-component :component="$groupIcons[$group['key']] ?? 'heroicon-o-rectangle-stack'" class="h-5 w-5" />
                </span>
            <span x-show="!sidebarCollapsed" class="min-w-0 flex-1 truncate text-right">{{ $group['title'] }}</span>
            <x-heroicon-o-chevron-down x-show="!sidebarCollapsed" class="h-4 w-4 shrink-0 transition-transform" x-bind:class="open ? 'rotate-180' : ''" />
        </button>
        <div id="admin-nav-{{ $group['key'] }}" x-show="open && !sidebarCollapsed" x-collapse x-cloak class="mr-5 mt-1 space-y-1 border-r border-gray-200 pr-3 dark:border-gray-700">
            @foreach ($group['items'] as $item)
                @if (isset($item['children']))
                    <div x-data="{ expanded: false }">
                        <button type="button" @click="expanded = !expanded" :aria-expanded="expanded" class="menu-item menu-item-inactive w-full justify-between text-sm">
                            <span>{{ $item['label'] }}</span>
                            <span class="flex items-center gap-1">
                                <span class="text-[9px] font-black text-amber-600 dark:text-amber-300">در حال توسعه</span>
                                <x-heroicon-o-chevron-down class="h-4 w-4" x-bind:class="expanded ? 'rotate-180' : ''" />
                            </span>
                        </button>
                        <div x-show="expanded" x-cloak class="mr-4 space-y-1 border-r border-gray-200 pr-2 dark:border-gray-700">
                            @foreach ($item['children'] as $child)
                                <span class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-xs font-bold text-gray-400 dark:text-gray-500" aria-disabled="true">
                                    <span>{{ $child['label'] }}</span><span class="shrink-0 text-[9px] text-amber-600 dark:text-amber-300">در حال توسعه</span>
                                </span>
                            @endforeach
                        </div>
                    </div>
                @elseif ($item['dev'] ?? false)
                    <span class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-xs font-bold text-gray-400 dark:text-gray-500" aria-disabled="true">
                        <span>{{ $item['label'] }}</span><span class="shrink-0 text-[9px] font-black text-amber-600 dark:text-amber-300">در حال توسعه</span>
                    </span>
                @else
                    <a href="{{ $item['href'] }}" class="menu-item text-sm {{ $item['active'] ? 'menu-item-active' : 'menu-item-inactive' }}">{{ $item['label'] }}</a>
                @endif
            @endforeach
        </div>
    </div>
@endforeach

<a href="{{ route('home') }}" title="مشاهده سایت" class="menu-item mt-3 menu-item-inactive">
    <x-heroicon-o-arrow-top-right-on-square class="h-5 w-5 shrink-0" /><span x-show="!sidebarCollapsed">مشاهده سایت</span>
</a>
