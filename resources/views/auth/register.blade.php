<x-guest-layout title="ایجاد حساب کاربری" :showIntro="false">
    <div class="-mt-4">
    @php($step = $step ?? 'profile')
    <div class="mb-4 text-center">
        <h1 class="text-xl font-black text-slate-900">ایجاد حساب کاربری</h1>
        <p class="mt-1 text-xs text-slate-500">با چند قدم ساده در دیجی استوکی ثبت‌نام کنید.</p>
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <nav class="mb-5 grid grid-cols-2 gap-1 rounded-2xl bg-slate-100 p-1 text-center text-sm font-bold" aria-label="انتخاب ورود یا ثبت‌نام">
        <a href="{{ route('register') }}" aria-current="page" class="rounded-xl bg-white px-4 py-3 text-primary shadow-sm">ثبت‌نام</a>
        <a href="{{ route('login') }}" class="rounded-xl px-4 py-3 text-slate-500 transition hover:bg-white hover:text-primary">ورود</a>
    </nav>

    @if ($step === 'otp')
        <div class="mb-4 rounded-xl bg-slate-50 p-4 text-center text-sm text-slate-600">
            کد تأیید برای شماره <span class="font-bold" dir="ltr">{{ $mobile }}</span> ارسال شد.
        </div>
        <form method="POST" action="{{ route('register.otp.verify') }}" class="space-y-4 [&>div]:mx-auto [&>div]:w-full [&>div]:max-w-[250px]">
            @csrf
            <input type="hidden" name="mobile" value="{{ $mobile }}">
            <div>
                <x-input-label class="!mb-0" for="otp" value="کد تأیید پیامکی" />
                <x-text-input id="otp" data-otp-autofill class="mt-[5px] block h-[38px] w-full py-0 text-center tracking-[0.5em]" type="tel" name="otp" required autofocus autocomplete="one-time-code" inputmode="numeric" pattern="[0-9۰-۹٠-٩]{5}" maxlength="5" dir="ltr" placeholder="کد ۵ رقمی" oninput="this.value=this.value.replace(/[^0-9۰-۹٠-٩]/g,'').slice(0,5)" aria-describedby="otp-expiry otp-error" />
                <p id="otp-expiry" role="timer" aria-live="polite" aria-atomic="true" class="mt-2 text-center text-xs text-slate-500">کد تا {{ max(1, (int) ceil((($otpExpiresAt ?? time()) - time()) / 60)) }} دقیقه معتبر است.</p>
                <div id="otp-error"><x-input-error :messages="$errors->get('otp')" class="mt-2" /></div>
            </div>
            <x-primary-button class="w-full">تأیید کد و ایجاد حساب</x-primary-button>
        </form>
        <form id="otp-resend-form" method="POST" action="{{ route('register.otp.resend') }}" class="mt-3 text-center">
            @csrf
            <button type="submit" data-otp-resend data-resend-seconds="60" class="text-sm font-bold text-primary disabled:cursor-not-allowed disabled:opacity-50">ارسال مجدد کد <span data-resend-countdown></span></button>
        </form>
        <form method="POST" action="{{ route('register.mobile.change') }}" class="mt-4 text-center">
            @csrf
            <button type="submit" class="text-xs font-bold text-primary">ویرایش شماره تماس</button>
        </form>
    @else
        @if ($step === 'profile' && session()->has('registration_mobile_verified'))
            <div class="mb-4 rounded-xl bg-slate-50 p-4 text-center text-sm text-slate-600">
                شماره تأییدشده: <span class="font-bold" dir="ltr">{{ $mobile }}</span>
            </div>
        @endif

        <form method="POST" action="{{ route('register') }}" data-registration-password @unless(session()->has('registration_mobile_verified')) data-registration-submit @endunless class="space-y-2 [&>div]:mx-auto [&>div]:w-full [&>div]:max-w-[250px]">
            @csrf
            <div data-registration-errors role="alert" class="rounded-lg bg-red-50 p-2 text-xs text-red-700" hidden></div>
            @if (session()->has('registration_mobile_verified'))
                <input type="hidden" name="mobile" value="{{ $mobile }}">
            @else
                <div>
                    <div class="flex items-center justify-between">
                        <x-input-label class="!mb-0" for="mobile" value="شماره تماس" />
                        <span class="text-[11px] text-slate-400">۱۱ رقم</span>
                    </div>
                    <x-text-input id="mobile" class="mt-[5px] block h-[38px] w-full py-0 text-[18px] leading-[20px]" type="tel" name="mobile" :value="old('mobile', $mobile)" required autocomplete="tel" inputmode="numeric" pattern="09[0-9۰-۹٠-٩]{9}" minlength="11" maxlength="11" dir="ltr" placeholder="09120000000" oninput="this.value=this.value.replace(/[^0-9۰-۹٠-٩]/g,'').slice(0,11)" aria-describedby="mobile-help mobile-error" />
                    <p id="mobile-help" class="mt-1 text-xs text-slate-500">شماره موبایل را با ۰۹ و دقیقاً ۱۱ رقم وارد کنید.</p>
                    <div id="mobile-error"><x-input-error :messages="$errors->get('mobile')" class="mt-2" /></div>
                </div>
            @endif

            <div>
                <x-input-label class="!mb-0" for="name" value="نام" />
                <x-text-input id="name" class="mt-[5px] block h-[38px] w-full py-0" type="text" name="name" :value="old('name')" required autocomplete="given-name" aria-describedby="name-error" />
                <div id="name-error"><x-input-error :messages="$errors->get('name')" class="mt-2" /></div>
            </div>

            <div>
                <x-input-label class="!mb-0" for="last_name" value="نام خانوادگی" />
                <x-text-input id="last_name" class="mt-[5px] block h-[38px] w-full py-0" type="text" name="last_name" :value="old('last_name')" required autocomplete="family-name" />
                <x-input-error :messages="$errors->get('last_name')" class="mt-2" />
            </div>

            <div>
                <x-input-label class="!mb-0" for="password" value="رمز عبور" />
                <div x-data="passwordVisibility()" class="relative mt-[5px]">
                    <input id="password" x-ref="passwordInput" class="public-input block h-[38px] w-full py-0 ps-2.5 pe-12" x-bind:type="visible ? 'text' : 'password'" type="password" name="password" aria-describedby="registration-password-hint registration-password-error" @required(! session()->has('registration_mobile_verified')) autocomplete="new-password" dir="ltr">
                    <button type="button" @pointerdown.prevent @mousedown.prevent @click="toggle()" class="absolute inset-y-0 start-2 z-10 flex w-9 items-center justify-center rounded-lg bg-transparent text-slate-500 transition hover:bg-slate-100 hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary" aria-label="نمایش رمز عبور" :aria-pressed="visible"><x-heroicon-o-eye class="h-5 w-5" x-show="!visible" /><x-heroicon-o-eye-slash class="h-5 w-5" x-show="visible" /></button>
                </div>
                <x-input-error :messages="$errors->get('password')" class="mt-2" />
                <p id="registration-password-error" class="mt-1 text-xs text-error" aria-live="polite" hidden></p>
            </div>

            <div>
                <x-input-label class="!mb-0" for="password_confirmation" value="تکرار رمز عبور" />
                <div x-data="passwordVisibility()" class="relative mt-[5px]">
                    <input id="password_confirmation" x-ref="passwordInput" class="public-input block h-[38px] w-full py-0 ps-2.5 pe-12" x-bind:type="visible ? 'text' : 'password'" type="password" name="password_confirmation" aria-describedby="registration-password-confirmation-error" @required(! session()->has('registration_mobile_verified')) autocomplete="new-password" dir="ltr">
                    <button type="button" @pointerdown.prevent @mousedown.prevent @click="toggle()" class="absolute inset-y-0 start-2 z-10 flex w-9 items-center justify-center rounded-lg bg-transparent text-slate-500 transition hover:bg-slate-100 hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary" aria-label="نمایش تکرار رمز عبور" :aria-pressed="visible"><x-heroicon-o-eye class="h-5 w-5" x-show="!visible" /><x-heroicon-o-eye-slash class="h-5 w-5" x-show="visible" /></button>
                </div>
                <p id="registration-password-hint" class="mt-1 text-xs text-slate-500">رمز عبور باید حداقل ۸ کاراکتر باشد.</p>
                <p id="registration-password-confirmation-error" class="mt-1 text-xs text-error" aria-live="polite" hidden></p>
            </div>

            <x-primary-button class="w-full">{{ session()->has('registration_mobile_verified') ? 'ایجاد حساب کاربری' : 'ایجاد حساب و ارسال کد تأیید' }}</x-primary-button>
        </form>
    @endif

    <div class="mt-6 border-t border-slate-100 pt-5 text-center text-xs text-slate-500">قبلاً ثبت‌نام کرده‌اید؟ <a href="{{ route('login') }}" class="font-black text-primary">وارد شوید</a></div>
    </div>
</x-guest-layout>
