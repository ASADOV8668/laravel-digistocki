<x-admin-layout title="اتصال ربات بله">
    <section class="admin-card max-w-lg space-y-4 p-5">
        <h2 class="text-lg font-bold">حساب بله</h2>

        @if (session('status'))
            <p role="status">{{ session('status') }}</p>
        @endif

        @if ($connected)
            <p>{{ $verified ? 'حساب بله به حساب مدیریت شما متصل است.' : 'این اتصال فعال نیست. برای اتصال دوباره، ابتدا آن را قطع کنید.' }}</p>
            @if ($verified)
                <a href="{{ route('admin.bale.mini') }}" class="inline-block font-bold underline">باز کردن پنل موبایلی ربات</a>
            @endif
            <form method="POST" action="{{ route('admin.bale.destroy') }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="rounded-lg bg-red-700 px-4 py-2 font-bold text-white">قطع اتصال</button>
            </form>
        @elseif ($eligible)
            <p>در گفت‌وگوی خصوصی با ربات دیجی استوکی، دستور <bdi dir="ltr">/start</bdi> را بفرستید و کد دریافتی را وارد کنید.</p>
            <form method="POST" action="{{ route('admin.bale.store') }}" class="space-y-3">
                @csrf
                <label for="bale-code" class="block font-bold">کد اتصال</label>
                <input id="bale-code" name="code" dir="ltr" required maxlength="32" autocomplete="off"
                       spellcheck="false" class="block w-full rounded-lg border-slate-300">
                @error('code')
                    <p role="alert" class="text-red-700">{{ $message }}</p>
                @enderror
                <label for="bale-mobile" class="block font-bold">شماره موبایل پنل</label>
                <input id="bale-mobile" name="mobile" type="tel" dir="ltr" required maxlength="30" autocomplete="username"
                       value="{{ old('mobile') }}" class="block w-full rounded-lg border-slate-300">
                @error('mobile')
                    <p role="alert" class="text-red-700">{{ $message }}</p>
                @enderror
                <label for="bale-password" class="block font-bold">رمز عبور پنل</label>
                <input id="bale-password" name="password" type="password" dir="ltr" required autocomplete="current-password"
                       class="block w-full rounded-lg border-slate-300">
                @error('password')
                    <p role="alert" class="text-red-700">{{ $message }}</p>
                @enderror
                <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 font-bold text-white">اتصال حساب</button>
            </form>
        @else
            <p>اتصال ربات برای شماره اصلی مدیر در دسترس است.</p>
        @endif
    </section>
</x-admin-layout>
