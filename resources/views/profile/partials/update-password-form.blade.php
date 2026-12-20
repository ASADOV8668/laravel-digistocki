<section>
    @php($needsPasswordSetup = session('password_setup_available') === true || ! $user->hasSetPassword())
    <p class="mb-5 text-xs leading-6 text-slate-500">رمز عبور باید حداقل ۸ کاراکتر و شامل ترکیبی از حروف بزرگ و کوچک انگلیسی و اعداد باشد.</p>
    <form method="post" action="{{ route('password.update') }}" class="mt-5 space-y-4">@csrf @method('put')
        @if ($needsPasswordSetup)
            <div class="rounded-lg border border-info/20 bg-info/5 px-4 py-3 text-sm leading-7 text-info">
                شما هنوز رمز عبوری انتخاب نکرده‌اید؛ رمز عبور جدید خود را وارد کنید.
            </div>
        @else
            <div>
                <x-input-label for="update_password_current_password" value="رمز عبور فعلی" />
                <x-text-input id="update_password_current_password" name="current_password" type="password"
                    class="mt-2 block w-full profile-glass-field" autocomplete="off" data-manual-current-password
                    data-lpignore="true" data-1p-ignore="true" />
                <x-input-error :messages="$errors->updatePassword->get('current_password')" class="mt-2" />
            </div>
        @endif
        <div>
            <x-input-label for="update_password_password" value="رمز عبور جدید" />
            <x-text-input id="update_password_password" name="password" type="password" class="mt-2 block w-full profile-glass-field"
                autocomplete="new-password" />
            <x-input-error :messages="$errors->updatePassword->get('password')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="update_password_password_confirmation" value="تکرار رمز عبور" />
            <x-text-input id="update_password_password_confirmation" name="password_confirmation" type="password"
                class="mt-2 block w-full profile-glass-field" autocomplete="new-password" />
            <x-input-error :messages="$errors->updatePassword->get('password_confirmation')" class="mt-2" />
        </div>
        <div class="flex items-center gap-3">
            <button class="rounded-lg bg-info px-4 py-2.5 text-sm font-black text-white transition hover:bg-info/80">
                تغییر رمز عبور
            </button>
        </div>
    </form>
</section>
