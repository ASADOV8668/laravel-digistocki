<section>
    <header>
        <div class="flex items-center gap-2"><x-heroicon-o-identification class="h-5 w-5 text-primary" />
            <h2 class="text-lg font-black text-neutral">اطلاعات شخصی</h2>
        </div>
        <p class="mt-1 text-xs leading-6 text-slate-500">نام، شماره موبایل و ایمیل خود را مدیریت کنید.</p>
    </header>
    <form id="send-verification" method="post" action="{{ route('verification.send') }}">@csrf</form>
    <form method="post" action="{{ route('profile.update') }}" class="mt-5 space-y-4">@csrf @method('patch')
        <div><x-input-label for="first_name" value="نام" /><x-text-input id="first_name" name="first_name"
                type="text" class="mt-2 block w-full" :value="old('first_name', $user->first_name)"
                autocomplete="given-name" /><x-input-error class="mt-2" :messages="$errors->get('first_name')" /></div>
        <div><x-input-label for="last_name" value="نام خانوادگی" /><x-text-input id="last_name" name="last_name"
                type="text" class="mt-2 block w-full" :value="old('last_name', $user->last_name ?? ($user->first_name === null ? $user->name : ''))"
                required autocomplete="family-name" /><x-input-error class="mt-2" :messages="$errors->get('last_name')" /></div>
        <x-input-error class="mt-2" :messages="$errors->get('name')" />
        <div><x-input-label for="mobile" value="شماره موبایل" /><x-text-input id="mobile" name="mobile"
                type="tel" class="mt-2 block w-full" :value="old('mobile', $user->mobile)" autocomplete="tel"
                placeholder="09120000000" /><x-input-error class="mt-2" :messages="$errors->get('mobile')" /></div>
        <div><x-input-label for="email" value="ایمیل (اختیاری)" /><x-text-input id="email" name="email"
                type="email" class="mt-2 block w-full" :value="old('email', $user->email)" autocomplete="username" /><x-input-error
                class="mt-2" :messages="$errors->get('email')" /></div>
        <div class="flex items-center gap-3"><button
                class="rounded-lg bg-primary px-4 py-2.5 text-sm font-black text-white transition hover:bg-primary-600">ذخیره
                اطلاعات</button>
            @if (session('status') === 'profile-updated')
                <span class="text-xs font-bold text-success">ذخیره شد.</span>
            @endif
        </div>
    </form>
</section>
