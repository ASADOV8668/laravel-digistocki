<x-guest-layout title="ورود به حساب کاربری">
    @php($step = $step ?? 'credentials')
    <div class="mb-6 text-center"><h1 class="text-xl font-black text-slate-900">ورود به حساب کاربری</h1><p class="mt-2 text-xs text-slate-500">برای ادامه وارد حساب کاربری دیجی استوکی شوید.</p></div>
    <x-auth-session-status class="mb-4" :status="session('status')" />
    @if ($step === 'mobile_legacy')
        <form method="POST" action="{{ route('login') }}" class="space-y-5">@csrf<div><x-input-label for="mobile" value="شماره موبایل" /><x-text-input id="mobile" class="mt-2 block w-full" type="tel" name="mobile" required autofocus autocomplete="tel" inputmode="tel" dir="ltr" placeholder="09120000000" /><p class="mt-1 text-[11px] text-slate-400">شماره موبایل خود را وارد کنید تا حساب شما را پیدا کنیم.</p><x-input-error :messages="$errors->get('mobile')" class="mt-2" /></div><x-primary-button class="w-full">ادامه</x-primary-button></form>
    @elseif ($step === 'legacy_password')
        <form method="POST" action="{{ route('login') }}" class="space-y-5">@csrf<input type="hidden" name="mobile" value="{{ $mobile }}"><div class="rounded-lg bg-slate-50 px-4 py-3 text-center text-sm font-bold text-slate-700" dir="ltr">{{ $mobile }}<a href="{{ route('login', ['change' => 1]) }}" class="mt-2 block text-xs text-primary">تغییر شماره موبایل</a></div><div><x-input-label for="password" value="رمز عبور" /><x-text-input id="password" class="mt-2 block w-full" type="password" name="password" required autocomplete="current-password" dir="ltr" /><x-input-error :messages="$errors->get('password')" class="mt-2" /></div><x-primary-button class="w-full">ورود با رمز عبور</x-primary-button></form>
    @elseif ($step === 'otp')
        <form method="POST" action="{{ route('login.otp.verify') }}" class="space-y-5">@csrf<input type="hidden" name="mobile" value="{{ $mobile }}"><div><x-input-label for="otp" value="کد تأیید پیامکی" /><x-text-input id="otp" class="mt-2 block w-full text-center tracking-[0.5em]" type="text" name="otp" required autofocus autocomplete="one-time-code" inputmode="numeric" maxlength="6" dir="ltr" /><x-input-error :messages="$errors->get('otp')" class="mt-2" /></div><x-primary-button class="w-full">تأیید و ورود</x-primary-button></form>
    @else
        <form method="POST" action="{{ route('login') }}" class="space-y-5">@csrf
            <div><x-input-label for="username" value="نام کاربری" /><x-text-input id="username" class="mt-2 block w-full" type="text" name="username" :value="old('username')" required autofocus autocomplete="username" dir="ltr" /><x-input-error :messages="$errors->get('username')" class="mt-2" /></div>
            <div><x-input-label for="password" value="رمز عبور" /><x-text-input id="password" class="mt-2 block w-full" type="password" name="password" required autocomplete="current-password" dir="ltr" /><x-input-error :messages="$errors->get('password')" class="mt-2" /></div>
            <div class="flex items-center justify-between text-xs"><label class="flex items-center gap-2 font-bold text-slate-500"><input type="checkbox" class="public-check" name="remember">مرا به خاطر بسپار</label><a href="{{ route('password.request') }}" class="font-bold text-primary">رمز عبور را فراموش کرده‌اید؟</a></div>
            <x-primary-button class="w-full">ورود به حساب کاربری</x-primary-button>
        </form>
        <form method="POST" action="{{ route('login.otp.request') }}" class="mt-4">@csrf<div class="flex gap-2"><x-text-input class="w-full" type="tel" name="mobile" placeholder="ورود با شماره موبایل" autocomplete="tel" dir="ltr" required /><button class="mobile-button rounded-lg border border-primary/20 px-3 text-xs text-primary">ارسال کد</button></div></form>
    @endif
    <div class="mt-6 border-t border-slate-100 pt-5 text-center text-xs text-slate-500">حساب کاربری ندارید؟ <a href="{{ route('register') }}" class="font-black text-primary">ایجاد حساب کاربری</a></div>
</x-guest-layout>
