<x-admin-layout title="اتصال ربات بله">
    <section class="admin-card max-w-lg space-y-4 p-5">
        <h2 class="text-lg font-bold">حساب بله</h2>

        @if (session('status'))
            <p role="status">{{ session('status') }}</p>
        @endif

        @if ($connected)
            @if ($verified)
                <p>حساب بله به حساب مدیریت شما متصل و تأیید شده است.</p>
            @else
                <p role="alert" class="text-amber-700">اتصال قدیمی است و نیاز به تأیید دوباره دارد. ابتدا اتصال را قطع کنید و سپس دوباره متصل شوید.</p>
            @endif
            <form method="POST" action="{{ route('admin.bale.destroy') }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="rounded-lg bg-red-700 px-4 py-2 font-bold text-white">قطع اتصال</button>
            </form>
        @else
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
                <input id="bale-mobile" name="mobile" dir="ltr" required maxlength="30" autocomplete="tel"
                       value="{{ old('mobile') }}" class="block w-full rounded-lg border-slate-300">
                @error('mobile')
                    <p role="alert" class="text-red-700">{{ $message }}</p>
                @enderror
                <label for="bale-password" class="block font-bold">رمز عبور پنل</label>
                <input id="bale-password" name="password" type="password" required maxlength="4096" autocomplete="current-password"
                       class="block w-full rounded-lg border-slate-300">
                @error('password')
                    <p role="alert" class="text-red-700">{{ $message }}</p>
                @enderror
                <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 font-bold text-white">اتصال حساب</button>
            </form>
        @endif
    </section>
    @if ($canEditRoles)
        <section class="admin-card mt-5 max-w-lg space-y-4 p-5">
            <h2 class="text-lg font-bold">سمت‌های صندوق مشترک مدیران</h2>
            <p class="text-sm text-slate-600">مدیر فنی را از میان مدیران فعال سایت انتخاب کنید.</p>
            <form method="POST" action="{{ route('admin.bale.management-role.update') }}" class="space-y-3">
                @csrf
                @method('PATCH')
                <label for="bale-technical-admin" class="block font-bold">مدیر فنی</label>
                <select id="bale-technical-admin" name="technical_admin_id" class="block w-full rounded-lg border-slate-300">
                    <option value="">بدون مدیر فنی</option>
                    @foreach ($eligibleAdmins as $admin)
                        <option value="{{ $admin->id }}" @selected((string) old('technical_admin_id', $technicalId) === (string) $admin->id)>{{ $admin->name }} (#{{ $admin->id }})</option>
                    @endforeach
                </select>
                @error('technical_admin_id')
                    <p role="alert" class="text-red-700">{{ $message }}</p>
                @enderror
                <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 font-bold text-white">ذخیره سمت</button>
            </form>
        </section>
    @endif
</x-admin-layout>
