<x-guest-layout title="ورود به حساب کاربری">
    <style>
        form > div.relative > div:first-child button[aria-label^="نمایش"] { position:absolute; inset-inline-end:.5rem; top:2.65rem; z-index:10; }
        form > div.relative input#password { padding-inline-end:3rem; }
    </style>
    @php($step = $step ?? 'credentials')
    <div class="mb-6 text-center"><h1 class="text-xl font-black text-slate-900">ورود به حساب کاربری</h1><p class="mt-2 text-xs text-slate-500">برای ادامه وارد حساب کاربری دیجی استوکی شوید.</p></div>
    <x-auth-session-status class="mb-4" :status="session('status')" />
    <nav class="mb-5 grid grid-cols-2 gap-1 rounded-2xl bg-slate-100 p-1 text-center text-sm font-bold" aria-label="انتخاب ورود یا ثبت‌نام">
        <a href="{{ route('register') }}" class="rounded-xl px-4 py-3 text-slate-500 transition hover:bg-white hover:text-primary">ثبت‌نام</a>
        <a href="{{ route('login') }}" aria-current="page" class="rounded-xl bg-white px-4 py-3 text-primary shadow-sm">ورود</a>
    </nav>
    @if ($step === 'mobile_legacy')
        <form method="POST" action="{{ route('login') }}" class="space-y-5">@csrf<div><x-input-label for="mobile" value="شماره موبایل" /><x-text-input id="mobile" class="mt-2 block w-full" type="tel" name="mobile" required autofocus autocomplete="tel" inputmode="tel" dir="ltr" placeholder="09120000000" /><p class="mt-1 text-[11px] text-slate-400">شماره موبایل خود را وارد کنید تا حساب شما را پیدا کنیم.</p><x-input-error :messages="$errors->get('mobile')" class="mt-2" /></div><x-primary-button class="w-full">ادامه</x-primary-button></form>
    @elseif ($step === 'legacy_password')
        <form method="POST" action="{{ route('login') }}" class="space-y-5">@csrf<input type="hidden" name="mobile" value="{{ $mobile }}"><div class="rounded-lg bg-slate-50 px-4 py-3 text-center text-sm font-bold text-slate-700" dir="ltr">{{ $mobile }}<a href="{{ route('login', ['change' => 1]) }}" class="mt-2 block text-xs text-primary">تغییر شماره موبایل</a></div><div><x-input-label for="password" value="رمز عبور" /><x-text-input id="password" class="mt-2 block w-full" type="password" name="password" required autocomplete="current-password" dir="ltr" /><x-input-error :messages="$errors->get('password')" class="mt-2" /></div><x-primary-button class="w-full">ورود با رمز عبور</x-primary-button></form>
    @else
        <form method="POST" action="{{ route('login') }}" class="space-y-5">@csrf
            <div x-data="{ help: false }" class="relative"><div class="flex items-center justify-between"><x-input-label for="username" value="شماره تماس" /><button type="button" @click="help = !help" class="flex h-5 w-5 items-center justify-center rounded-full border border-slate-300 text-xs font-bold text-slate-500" aria-label="راهنمای شماره تماس">؟</button></div><div x-show="help" x-cloak class="absolute right-0 z-10 mt-1 rounded-lg bg-slate-800 px-3 py-2 text-xs text-white shadow-lg">لطفا شماره تماس یا نام کاربری که موقع ثبت نام وارد کردید را وارد کنید</div><x-text-input id="username" class="mt-2 block w-full" type="text" name="username" :value="old('username')" required autofocus autocomplete="username" dir="ltr" placeholder="09120000000" /><x-input-error :messages="$errors->get('username')" class="mt-2" /></div>
            <div x-data="{ help: false, visible: false }" class="relative"><div class="flex items-center justify-between"><x-input-label for="password" value="رمز عبور" /><div class="flex items-center gap-1"><button type="button" @click="help = !help" class="flex h-5 w-5 items-center justify-center rounded-full border border-slate-300 text-xs font-bold text-slate-500" aria-label="راهنمای رمز عبور">؟</button><button type="button" @click="visible = !visible" class="rounded-lg p-1 text-slate-500" aria-label="نمایش رمز عبور" :aria-pressed="visible"><x-heroicon-o-eye class="h-5 w-5" x-show="!visible" /><x-heroicon-o-eye-slash class="h-5 w-5" x-show="visible" /></button></div></div><div x-show="help" x-cloak class="absolute right-0 z-10 mt-1 rounded-lg bg-slate-800 px-3 py-2 text-xs text-white shadow-lg">رمز عبوری که موقع ثبت نام وارد کردید را وارد کنید</div><x-text-input id="password" class="mt-2 block w-full" x-bind:type="visible ? 'text' : 'password'" type="password" name="password" required autocomplete="current-password" dir="ltr" /><x-input-error :messages="$errors->get('password')" class="mt-2" /><a href="{{ route('password.request') }}" class="mt-2 block text-center text-xs font-bold text-primary">رمز عبور خود را فراموش کرده‌اید؟</a></div>
            <div class="flex items-center text-xs"><label class="flex items-center gap-2 font-bold text-slate-500"><input type="checkbox" class="public-check" name="remember">مرا به خاطر بسپار</label></div>
            <x-primary-button class="w-full">ورود به حساب کاربری</x-primary-button>
        </form>
    @endif
</x-guest-layout>
