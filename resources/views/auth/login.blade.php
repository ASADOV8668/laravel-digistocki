<x-guest-layout title="ورود به حساب کاربری" :showIntro="false">
    <div class="-mt-4">
    @php($step = $step ?? 'credentials')
    @php($identifierMode = $identifierMode ?? 'mobile')
    <div class="mb-4 text-center">
        <h1 class="text-xl font-black text-slate-900">ورود به حساب کاربری</h1>
        <p class="mt-1 text-xs text-slate-500">برای ادامه وارد حساب کاربری دیجی استوکی شوید.</p>
    </div>

    <nav class="mb-5 grid grid-cols-2 gap-1 rounded-2xl bg-slate-100 p-1 text-center text-sm font-bold" aria-label="انتخاب ورود یا ثبت‌نام">
        <a href="{{ route('register') }}" class="rounded-xl px-4 py-3 text-slate-500 transition hover:bg-white hover:text-primary">ثبت‌نام</a>
        <a href="{{ route('login') }}" aria-current="page" class="rounded-xl bg-white px-4 py-3 text-primary shadow-sm">ورود</a>
    </nav>

    @if ($step === 'otp')
        <div class="mb-4 rounded-xl bg-slate-50 p-4 text-center text-sm text-slate-600">
            کد ورود برای شماره <span class="font-bold" dir="ltr">{{ $mobile }}</span> ارسال شد.
        </div>
        <form method="POST" action="{{ route('login.otp.verify') }}" class="space-y-4 [&>div]:mx-auto [&>div]:w-full [&>div]:max-w-[250px]">
            @csrf
            <input type="hidden" name="mobile" value="{{ $mobile }}">
            <div>
                <x-input-label class="!mb-0" for="otp" value="کد تأیید پیامکی" />
                <x-text-input id="otp" data-otp-autofill class="mt-[5px] block h-[38px] w-full py-0 text-center tracking-[0.5em]" type="tel" name="otp" required autofocus autocomplete="one-time-code" inputmode="numeric" pattern="[0-9۰-۹٠-٩]{5}" maxlength="5" dir="ltr" placeholder="کد ۵ رقمی" oninput="this.value=this.value.replace(/[^0-9۰-۹٠-٩]/g,'').slice(0,5)" aria-describedby="otp-expiry otp-error" />
                <p id="otp-expiry" role="timer" aria-live="polite" aria-atomic="true" class="mt-2 text-center text-xs text-slate-500">کد تا {{ max(1, (int) ceil((($otpExpiresAt ?? time()) - time()) / 60)) }} دقیقه معتبر است.</p>
                <div id="otp-error"><x-input-error :messages="$errors->get('otp')" class="mt-2" /></div>
            </div>
            <x-primary-button class="w-full">تأیید کد و ورود</x-primary-button>
        </form>
        <form id="otp-resend-form" method="POST" action="{{ route('login.otp.request') }}" class="mt-3 text-center">
            @csrf
            <input type="hidden" name="mobile" value="{{ $mobile }}">
            <button type="submit" data-otp-resend data-resend-seconds="60" class="text-sm font-bold text-primary disabled:cursor-not-allowed disabled:opacity-50">ارسال مجدد کد <span data-resend-countdown></span></button>
        </form>
        <a href="{{ route('login', ['change' => 1]) }}" class="mt-4 block text-center text-xs font-bold text-slate-500">تغییر شماره موبایل</a>
    @elseif ($step === 'mobile_legacy')
        <form method="POST" action="{{ route('login') }}" class="space-y-5 [&>div]:mx-auto [&>div]:w-full [&>div]:max-w-[250px]">
            @csrf
            <div>
                <x-input-label class="!mb-0" for="mobile" value="شماره تماس" />
                <x-text-input id="mobile" class="mt-[5px] block h-[38px] w-full py-0 text-[18px] leading-[20px]" type="tel" name="mobile" required autofocus autocomplete="tel" inputmode="numeric" pattern="09[0-9۰-۹٠-٩]{9}" minlength="11" maxlength="11" dir="ltr" placeholder="09120000000" oninput="this.value=this.value.replace(/[^0-9۰-۹٠-٩]/g,'').slice(0,11)" aria-describedby="mobile-help mobile-error" />
                <p id="mobile-help" class="mt-1 text-xs text-slate-500">شماره موبایل را با ۰۹ و دقیقاً ۱۱ رقم وارد کنید.</p>
                <div id="mobile-error"><x-input-error :messages="$errors->get('mobile')" class="mt-2" /></div>
            </div>
            <x-primary-button class="w-full">ادامه</x-primary-button>
        </form>
    @elseif ($step === 'legacy_password')
        <div class="mb-4 rounded-xl bg-slate-50 p-4 text-center text-sm font-bold text-slate-700" dir="ltr">
            {{ $mobile }}
            <a href="{{ route('login', ['change' => 1]) }}" class="mt-2 block text-xs text-primary">تغییر شماره موبایل</a>
        </div>
        <form method="POST" action="{{ route('login') }}" class="space-y-5">
            @csrf
            <input type="hidden" name="mobile" value="{{ $mobile }}">
            <div>
                <x-input-label class="!mb-0" for="password" value="رمز عبور" />
                <div x-data="passwordVisibility()" class="relative mt-[5px]">
                    <x-text-input id="password" x-ref="passwordInput" class="public-input block h-[38px] w-full py-0 ps-2.5 pe-12" x-bind:type="visible ? 'text' : 'password'" type="password" name="password" required autofocus autocomplete="current-password" dir="ltr" aria-describedby="password-error" />
                    <button type="button" @pointerdown.prevent @mousedown.prevent @click="toggle()" class="absolute inset-y-0 start-2 z-10 flex w-9 items-center justify-center rounded-lg bg-transparent text-slate-500 transition hover:bg-slate-100 hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary" aria-label="نمایش رمز عبور" :aria-pressed="visible"><x-heroicon-o-eye class="h-5 w-5" x-show="!visible" /><x-heroicon-o-eye-slash class="h-5 w-5" x-show="visible" /></button>
                </div>
                <div id="password-error"><x-input-error :messages="$errors->get('password')" class="mt-2" /></div>
                <a href="{{ route('password.request') }}" class="mt-2 block text-center text-xs font-bold text-primary">رمز عبور را فراموش کرده‌اید؟</a>
            </div>
            <x-primary-button class="w-full">ورود با رمز عبور</x-primary-button>
        </form>
        <form method="POST" action="{{ route('login.otp.request') }}" class="mt-3 text-center">
            @csrf
            <input type="hidden" name="mobile" value="{{ $mobile }}">
            <button type="submit" class="text-sm font-bold text-primary">ارسال رمز یکبار مصرف با پیامک</button>
        </form>
    @elseif ($identifierMode === 'username')
        <form method="POST" action="{{ route('login') }}" class="space-y-5 [&>div]:mx-auto [&>div]:w-full [&>div]:max-w-[250px]">
            @csrf
            <div>
                <x-input-label class="!mb-0" for="username" value="نام کاربری" />
                <x-text-input id="username" class="mt-[5px] block h-[38px] w-full py-0" type="text" name="username" :value="old('username')" required autofocus autocomplete="username" dir="ltr" aria-describedby="username-error" />
                <div id="username-error"><x-input-error :messages="$errors->get('username')" class="mt-2" /></div>
            </div>
            <div>
                <x-input-label class="!mb-0" for="password" value="رمز عبور" />
                <div x-data="passwordVisibility()" class="relative mt-[5px]">
                    <x-text-input id="password" x-ref="passwordInput" class="public-input block h-[38px] w-full py-0 ps-2.5 pe-12" x-bind:type="visible ? 'text' : 'password'" type="password" name="password" required autocomplete="current-password" dir="ltr" aria-describedby="password-error" />
                    <button type="button" @pointerdown.prevent @mousedown.prevent @click="toggle()" class="absolute inset-y-0 start-2 z-10 flex w-9 items-center justify-center rounded-lg bg-transparent text-slate-500 transition hover:bg-slate-100 hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary" aria-label="نمایش رمز عبور" :aria-pressed="visible"><x-heroicon-o-eye class="h-5 w-5" x-show="!visible" /><x-heroicon-o-eye-slash class="h-5 w-5" x-show="visible" /></button>
                </div>
                <div id="password-error"><x-input-error :messages="$errors->get('password')" class="mt-2" /></div>
                <a href="{{ route('password.request') }}" class="mt-2 block text-center text-xs font-bold text-primary">رمز عبور را فراموش کرده‌اید؟</a>
            </div>
            <x-primary-button class="w-full">ورود به حساب کاربری</x-primary-button>
        </form>
        <a href="{{ route('login') }}" class="mt-4 block text-center text-xs font-bold text-primary">ورود با شماره تماس</a>
    @else
        <form method="POST" action="{{ route('login') }}" class="space-y-5 [&>div]:mx-auto [&>div]:w-full [&>div]:max-w-[250px]">
            @csrf
            <div class="space-y-2">
            <div>
                <div class="flex items-center justify-between">
                    <x-input-label class="!mb-0" for="mobile" value="شماره تماس" />
                    <span class="text-[11px] text-slate-400">۱۱ رقم</span>
                </div>
                <x-text-input id="mobile" class="mt-[5px] block h-[38px] w-full py-0 text-[18px] leading-[20px]" type="tel" name="mobile" :value="old('mobile')" required autofocus autocomplete="tel" inputmode="numeric" pattern="09[0-9۰-۹٠-٩]{9}" minlength="11" maxlength="11" dir="ltr" placeholder="09120000000" oninput="this.value=this.value.replace(/[^0-9۰-۹٠-٩]/g,'').slice(0,11)" aria-describedby="mobile-help mobile-error" />
                <p id="mobile-help" class="mt-1 text-xs text-slate-500">شماره موبایل را با ۰۹ و دقیقاً ۱۱ رقم وارد کنید.</p>
                <div id="mobile-error"><x-input-error :messages="$errors->get('mobile')" class="mt-2" /></div>
            </div>
            <x-primary-button class="w-full">ادامه</x-primary-button>
        </form>
        <p class="mt-3 text-center text-xs text-slate-500">پس از بررسی ثبت‌نام، مرحله وارد کردن رمز عبور نمایش داده می‌شود.</p>
        <a href="{{ route('password.request') }}" class="mt-2 block text-center text-xs font-bold text-primary">رمز عبور را فراموش کرده‌اید؟</a>
        <a href="{{ route('login', ['identifier' => 'username']) }}" class="mt-4 block text-center text-xs font-bold text-slate-500">ورود با نام کاربری</a>
    @endif
    </div>
</x-guest-layout>
