<x-guest-layout title="فراموشی رمز عبور">
    <div class="mb-6 text-center"><h1 class="text-xl font-black text-slate-900">فراموشی رمز عبور</h1><p class="mt-2 text-xs text-slate-500">شماره تماس خود را وارد کنید تا کد تأیید ارسال شود.</p></div>
    <x-auth-session-status class="mb-4" :status="session('status')" />
    @if (($step ?? 'mobile') === 'mobile')
        <form method="POST" action="{{ route('password.mobile.otp') }}" class="space-y-5">@csrf<div><x-input-label for="mobile" value="شماره تماس" /><x-text-input id="mobile" class="mt-2 block w-full" type="tel" name="mobile" required autofocus autocomplete="tel" inputmode="tel" dir="ltr" placeholder="09120000000" /><x-input-error :messages="$errors->get('mobile')" class="mt-2" /></div><x-primary-button class="w-full">ارسال کد تأیید</x-primary-button></form>
    @elseif (! session('password_reset_verified'))
        <form method="POST" action="{{ route('password.mobile.otp.verify') }}" class="space-y-5">@csrf<div><x-input-label for="otp" value="کد تأیید پیامکی" /><x-text-input id="otp" class="mt-2 block w-full text-center tracking-[0.5em]" type="text" name="otp" required autofocus autocomplete="one-time-code" inputmode="numeric" maxlength="6" dir="ltr" /><x-input-error :messages="$errors->get('otp')" class="mt-2" /></div><x-primary-button class="w-full">تأیید کد</x-primary-button></form>
    @else
        <form method="POST" action="{{ route('password.reset.mobile.update') }}" class="space-y-5">@csrf<div><x-input-label for="password" value="رمز عبور جدید" /><x-text-input id="password" class="mt-2 block w-full" type="password" name="password" required autocomplete="new-password" dir="ltr" /><x-input-error :messages="$errors->get('password')" class="mt-2" /></div><div><x-input-label for="password_confirmation" value="تکرار رمز عبور" /><x-text-input id="password_confirmation" class="mt-2 block w-full" type="password" name="password_confirmation" required autocomplete="new-password" dir="ltr" /></div><x-primary-button class="w-full">ذخیره رمز عبور جدید</x-primary-button></form>
    @endif
    <div class="mt-6 text-center text-xs"><a href="{{ route('login') }}" class="font-bold text-primary">بازگشت به ورود</a></div>
</x-guest-layout>
