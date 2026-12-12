<x-guest-layout title="ایجاد حساب کاربری">
    @php($step = $step ?? 'mobile')
    <div class="mb-6 text-center"><h1 class="text-xl font-black text-slate-900">ایجاد حساب کاربری</h1><p class="mt-2 text-xs text-slate-500">با چند قدم ساده در دیجی استوکی ثبت‌نام کنید.</p></div>
    <x-auth-session-status class="mb-4" :status="session('status')" />
    @if ($step === 'mobile')
        <form method="POST" action="{{ route('register') }}" class="space-y-5">@csrf<div><x-input-label for="mobile" value="شماره تماس" /><x-text-input id="mobile" class="mt-2 block w-full" type="tel" name="mobile" :value="old('mobile')" required autofocus autocomplete="tel" inputmode="tel" dir="ltr" placeholder="09120000000" /><x-input-error :messages="$errors->get('mobile')" class="mt-2" /></div><x-primary-button class="w-full">ارسال کد تأیید</x-primary-button></form>
    @elseif ($step === 'otp')
        <form method="POST" action="{{ route('register.otp.verify') }}" class="space-y-5">@csrf<input type="hidden" name="mobile" value="{{ $mobile }}"><div><x-input-label for="otp" value="کد تأیید شماره تماس" /><x-text-input id="otp" class="mt-2 block w-full text-center tracking-[0.5em]" type="text" name="otp" required autofocus autocomplete="one-time-code" inputmode="numeric" maxlength="6" dir="ltr" /><x-input-error :messages="$errors->get('otp')" class="mt-2" /></div><x-primary-button class="w-full">تأیید شماره موبایل</x-primary-button></form>
    @else
        <form method="POST" action="{{ route('register') }}" class="space-y-4">@csrf<input type="hidden" name="mobile" value="{{ $mobile }}">
            <div><x-input-label for="name" value="نام کامل" /><x-text-input id="name" class="mt-2 block w-full" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" /><x-input-error :messages="$errors->get('name')" class="mt-2" /></div>
            <div><x-input-label for="username" value="نام کاربری (یکتا)" /><x-text-input id="username" class="mt-2 block w-full" type="text" name="username" :value="old('username')" required autocomplete="username" dir="ltr" /><x-input-error :messages="$errors->get('username')" class="mt-2" /></div>
            <div><x-input-label for="mobile_display" value="شماره موبایل تأییدشده" /><x-text-input id="mobile_display" class="mt-2 block w-full bg-slate-50" type="tel" value="{{ $mobile }}" readonly autocomplete="tel" dir="ltr" /></div>
            <div><x-input-label for="invite_code" value="کد دعوت (اختیاری)" /><x-text-input id="invite_code" class="mt-2 block w-full" type="text" name="invite_code" :value="old('invite_code')" dir="ltr" /><x-input-error :messages="$errors->get('invite_code')" class="mt-2" /></div>
            <div><x-input-label for="password" value="رمز قوی" /><x-text-input id="password" class="mt-2 block w-full" type="password" name="password" required autocomplete="new-password" dir="ltr" /><x-input-error :messages="$errors->get('password')" class="mt-2" /></div>
            <x-primary-button class="w-full">ایجاد حساب جدید</x-primary-button>
        </form>
    @endif
    <div class="mt-6 border-t border-slate-100 pt-5 text-center text-xs text-slate-500">قبلاً ثبت‌نام کرده‌اید؟ <a href="{{ route('login') }}" class="font-black text-primary">وارد شوید</a></div>
</x-guest-layout>
