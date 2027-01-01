@php($systemOptions = app(\App\Services\SystemOptions::class))
@php($unreadNotifications = auth()->check() ? auth()->user()->unreadNotifications()->count() : 0)
@php($unreadChats = auth()->check() ? \App\Models\ChatMessage::unreadCountForUser(auth()->id()) : 0)
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="drawer-pending">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="max-image-upload-mb" content="{{ $systemOptions->maxImageUploadMb() }}">

    @php($seoTitle = $systemOptions->pageTitle($title ?? null))
    @php($seoDescription = $metaDescription ?? $systemOptions->siteDescription())
    @php($seoImage = $metaImage ?? asset('images/logo-192.png'))
    <title>{{ $seoTitle }}</title>
    <meta name="description" content="{{ $seoDescription }}">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:type" content="{{ $metaType }}">
    <meta property="og:title" content="{{ $seoTitle }}">
    <meta property="og:description" content="{{ $seoDescription }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:site_name" content="{{ $systemOptions->get('site_title') }}">
    <meta property="og:locale" content="fa_IR">
    <meta property="og:image" content="{{ $seoImage }}">
    <meta property="og:image:alt" content="{{ $seoTitle }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seoTitle }}">
    <meta name="twitter:description" content="{{ $seoDescription }}">
    <meta name="twitter:image" content="{{ $seoImage }}">
    <meta name="theme-color" content="#eb073f">
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" sizes="192x192" href="{{ asset('images/logo-192.png') }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <script>
        (() => {
            const theme = document.cookie.match(/(?:^|;\s*)public_theme=([^;]+)/)?.[1];
            document.documentElement.classList.toggle('dark', theme === 'dark');
            document.documentElement.dataset.theme = theme === 'dark' ? 'dark' : 'light';
        })();
    </script>
    @stack('head')

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body @class([
    'public-viewport font-sans text-brandtext antialiased',
    'chat-room-page' => request()->routeIs('chats.show'),
])>
    <div @class([
        'public-shell mobile-shell relative pb-24 dark:bg-slate-950',
    ])>
        <div x-data="networkStatus(@js(route('connectivity.check')))" x-init="init()" x-cloak x-show="!online" x-transition
            class="fixed inset-x-4 top-3 z-[60] mx-auto flex max-w-md items-center gap-3 rounded-lg border border-warning/30 bg-warning-50 px-4 py-3 text-sm font-bold text-amber-900 shadow-lg"
            role="status" aria-live="polite">
            <x-heroicon-o-signal-slash class="h-5 w-5 shrink-0" />
            <span>اتصال به سایت برقرار نیست؛ بعضی اطلاعات ممکن است به‌روز نباشند.</span>
        </div>
        <div id="public-toast" x-data="toastNotifications()" @show-notification.window="show($event.detail)"
            @if (session('status') === 'password-updated') x-init="show({ title: 'رمز عبور تغییر کرد', message: 'رمز عبور شما با موفقیت ذخیره شد.', tone: 'success' })" @endif
            x-cloak
            x-show="visible" x-transition
            :class="tone === 'success' ? 'border-success bg-success text-white' : tone === 'error' ? 'border-error/20 bg-white text-slate-500 dark:bg-slate-900 dark:text-slate-300' : 'border-slate-200 bg-white text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300'"
            class="fixed inset-x-4 top-20 z-[70] mx-auto flex max-w-md items-center rounded-lg border p-4 shadow-lg"
            role="status" aria-live="polite">
            <div class="relative flex w-full items-start gap-3 pl-8"><span
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg"
                    :class="tone === 'success' ? 'bg-white/20 text-white' : tone === 'error' ?
                        'bg-error/10 text-error' : 'bg-info/10 text-info'"><x-heroicon-o-check-circle
                        x-show="tone === 'success'" class="h-5 w-5" /><x-heroicon-o-exclamation-triangle
                        x-show="tone === 'error'" class="h-5 w-5" /><x-heroicon-o-information-circle
                        x-show="tone === 'info'" class="h-5 w-5" /></span>
                <div class="min-w-0">
                    <p class="font-black" :class="tone === 'success' ? 'text-white' : 'text-neutral'" x-text="title"></p>
                    <p x-show="message" x-text="message" class="mt-1 text-xs leading-6"
                        :class="tone === 'success' ? 'text-white/90' : 'text-slate-500'"></p>
                </div><button type="button" data-dismiss-target="#public-toast" @click="visible = false"
                    aria-label="بستن اعلان"
                    class="absolute left-0 top-0 inline-flex h-8 w-8 items-center justify-center rounded-lg bg-transparent text-current/80 hover:bg-white/15 focus:outline-none focus:ring-4 focus:ring-white/30"><x-heroicon-o-x-mark
                        class="h-4 w-4" /></button>
            </div>
        </div>
        <x-sidebar :unread-notifications="$unreadNotifications" :unread-chats="$unreadChats" />
        <x-top-bar :unread-notifications="$unreadNotifications"
            :show-back="!request()->routeIs('home', 'chats.*', 'favorites.*', 'storefront.*')" />
        <div x-data="pwaInstallPrompt()" x-init="init()" x-cloak
            x-show="isIos && !installed && !dismissed"
            class="fixed inset-x-4 top-20 z-50 mx-auto max-w-md rounded-lg border border-primary/20 bg-primary-50 p-4 shadow-sm">
            <div class="flex items-start gap-3">
                <img src="{{ asset('images/logo-192.png') }}" alt="" class="h-12 w-12 rounded-lg">
                <div class="min-w-0 flex-1">
                    <p class="font-black text-neutral">{{ $systemOptions->get('site_title') }} را به صفحه اصلی اضافه کن
                    </p>
                    <p x-show="!isIos" class="mt-1 text-xs leading-6 text-slate-600">برای دسترسی سریع‌تر و تجربه‌ای شبیه
                        اپلیکیشن.</p>
                    <p x-show="isIos" class="mt-1 text-xs leading-6 text-slate-600">در Safari روی دکمه اشتراک‌گذاری بزنید و گزینه «افزودن به صفحه اصلی» را انتخاب کنید.</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button x-show="!isIos" type="button" @click="install()"
                            class="mobile-button bg-primary text-white">
                            افزودن به صفحه اصلی
                        </button>
                        <button x-show="isIos" type="button" @click="dismiss()"
                            class="mobile-button bg-primary text-white">
                            متوجه شدم
                        </button>
                        <button type="button" @click="dismiss()"
                            class="mobile-button bg-white text-slate-600 border border-slate-200">
                            بعداً
                        </button>
                    </div>
                </div>
            </div>
        </div>
        @isset($header)
            <div class="px-4 pt-5">{{ $header }}</div>
        @endisset
        <main id="main-content" tabindex="-1" aria-label="محتوای اصلی">{{ $slot }}</main>
        <x-bottom-nav :unread-chats="$unreadChats" />
    </div>
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('{{ asset('sw.js') }}')
                    .then((registration) => registration.update())
                    .catch(() => {});
            });
        }
    </script>
    @stack('scripts')
</body>

</html>
