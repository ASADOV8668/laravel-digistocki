@php($step = ($step ?? 'mobile') === 'otp' ? (session('password_reset_verified') ? 'password' : 'otp') : 'mobile')
<x-guest-layout :title="$step === 'password' ? 'ویرایش رمز عبور' : 'بازیابی رمز عبور'" :showIntro="false" :backUrl="route('login')">
    <div class="mb-6 text-center">
        <h1 class="text-xl font-black text-slate-900">{{ $step === 'password' ? 'ویرایش رمز عبور' : 'بازیابی رمز عبور' }}</h1>
        <p class="mt-2 text-xs text-slate-500">
            @if ($step === 'mobile') شماره تماس خود را وارد کنید تا کد تأیید ارسال شود.
            @elseif ($step === 'otp') کد پیامکی را وارد کنید تا بتوانید رمز عبور تازه تعیین کنید.
            @else رمز عبور تازه را وارد و ذخیره کنید.
            @endif
        </p>
    </div>
    <x-auth-session-status class="mb-4" :status="session('status')" />
    @if ($step === 'mobile')
        <form method="POST" action="{{ route('password.mobile.otp') }}" class="space-y-5">
            @csrf
            <div>
                <x-input-label for="mobile" value="شماره تماس" />
                <x-text-input id="mobile" class="mt-2 block w-full" type="tel" name="mobile" :value="old('mobile')" required autofocus autocomplete="tel" inputmode="numeric" pattern="09[0-9۰-۹٠-٩]{9}" minlength="11" maxlength="11" dir="ltr" placeholder="09120000000" oninput="this.value=this.value.replace(/[^0-9۰-۹٠-٩]/g,'').slice(0,11)" />
                <x-input-error :messages="$errors->get('mobile')" class="mt-2" />
            </div>
            <x-primary-button class="w-full">ارسال کد تأیید</x-primary-button>
        </form>
    @elseif ($step === 'otp')
        <form method="POST" action="{{ route('password.mobile.otp.verify') }}" class="space-y-5">
            @csrf
            <input type="hidden" name="username" value="{{ session('password_reset_mobile') }}" autocomplete="username">
            <div>
                <x-input-label for="otp" value="کد تأیید پیامکی" />
                <x-text-input id="otp" class="mt-2 block w-full text-center tracking-[0.5em]" type="tel" name="otp" required autofocus autocomplete="one-time-code" inputmode="numeric" pattern="[0-9۰-۹٠-٩]{5,6}" maxlength="6" dir="ltr" oninput="this.value=this.value.replace(/[^0-9۰-۹٠-٩]/g,'').slice(0,6)" />
                <x-input-error :messages="$errors->get('otp')" class="mt-2" />
            </div>
            <x-primary-button class="w-full">تأیید کد</x-primary-button>
        </form>
        <form method="POST" action="{{ route('password.mobile.change') }}" class="mt-4 text-center">
            @csrf
            <button type="submit" class="text-xs font-bold text-primary">ویرایش شماره تماس</button>
        </form>
    @else
        <form method="POST" action="{{ route('password.reset.mobile.update') }}" class="space-y-5">
            @csrf
            <input type="hidden" name="username" value="{{ session('password_reset_mobile') }}" autocomplete="username">
            <div>
                <x-input-label for="password" value="رمز عبور جدید" />
                <x-text-input id="password" class="mt-2 block w-full" type="password" name="password" required autofocus autocomplete="new-password" dir="ltr" />
                <x-input-error :messages="$errors->get('password')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="password_confirmation" value="تکرار رمز عبور جدید" />
                <x-text-input id="password_confirmation" class="mt-2 block w-full" type="password" name="password_confirmation" required autocomplete="new-password" dir="ltr" />
                <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
            </div>
            <x-primary-button class="w-full">ذخیره رمز عبور جدید</x-primary-button>
        </form>
    @endif
    <div class="mt-6 text-center text-xs"><a href="{{ route('login') }}" class="font-bold text-primary">بازگشت به ورود</a></div>
</x-guest-layout>
