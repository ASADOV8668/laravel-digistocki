<x-admin-layout title="ویرایش کاربر">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3"><a href="{{ route('admin.users.index') }}"
                    class="rounded-xl bg-slate-100 p-2 text-slate-500 transition hover:bg-info/10 hover:text-info"><x-heroicon-o-arrow-right
                        class="h-5 w-5" /></a>
                <div>
                    <p class="text-xs font-bold text-info">مدیریت کاربران</p>
                    <h1 class="mt-1 text-xl font-black text-slate-900">ویرایش کاربر</h1>
                    <x-user-name :user="$user" class="mt-1 text-xs text-slate-600" />
                </div>
            </div><a href="{{ route('admin.storefronts.edit', $user) }}"
                class="inline-flex items-center gap-2 rounded-xl bg-primary/10 px-4 py-2.5 text-sm font-bold text-primary transition hover:bg-primary/20"><x-heroicon-o-building-storefront
                    class="h-5 w-5" />مدیریت فروشگاه</a>
        </div>
    </x-slot>
    <section class="mx-auto max-w-4xl space-y-6">
        @if ($errors->any())
            <div class="rounded-2xl border border-error/20 bg-error/10 p-4 text-sm font-bold text-error">
                <ul class="space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <form method="POST" action="{{ route('admin.users.update', $user) }}" autocomplete="off" class="admin-card space-y-6 p-6">@csrf
            @method('PUT')
            <div>
                <h2 class="text-base font-black text-slate-900">اطلاعات حساب</h2>
                <p class="mt-1 text-xs text-slate-400">شماره موبایل شناسه یکتای کاربر است. برای نگه‌داشتن رمز فعلی، فیلد
                    رمز را خالی بگذارید.</p>
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <div><label for="admin-user-first-name" class="mb-2 block text-sm font-bold text-slate-700">نام</label><input
                        id="admin-user-first-name" name="first_name" value="{{ old('first_name', $firstName) }}" autocomplete="given-name"
                        class="w-full rounded-xl border-slate-200 text-sm focus:border-info focus:ring-info"></div>
                <div><label for="admin-user-last-name" class="mb-2 block text-sm font-bold text-slate-700">نام خانوادگی</label><input
                        id="admin-user-last-name" name="last_name" value="{{ old('last_name', $lastName) }}" autocomplete="family-name" required
                        class="w-full rounded-xl border-slate-200 text-sm focus:border-info focus:ring-info"></div>
                <div><label class="mb-2 block text-sm font-bold text-slate-700">شماره موبایل</label><input
                        name="mobile" value="{{ old('mobile', $user->mobile) }}" type="tel" inputmode="numeric" dir="ltr"
                        pattern="[0-9۰-۹٠-٩]{11}" minlength="11" maxlength="11" oninput="this.value=this.value.replace(/[^0-9۰-۹٠-٩]/g,'').slice(0,11)" autocomplete="tel-national" required
                        class="w-full rounded-xl border-slate-200 text-sm focus:border-info focus:ring-info"></div>
                <div><label class="mb-2 block text-sm font-bold text-slate-700">کد ملی</label><input name="national_id"
                        value="{{ old('national_id', $user->national_id) }}" autocomplete="off" maxlength="10"
                        class="w-full rounded-xl border-slate-200 text-sm focus:border-info focus:ring-info"></div>
                <div><label class="mb-2 block text-sm font-bold text-slate-700">ایمیل</label><input type="email"
                        name="email" value="{{ old('email', $user->email) }}" autocomplete="off"
                        class="w-full rounded-xl border-slate-200 text-sm focus:border-info focus:ring-info"></div>
                <div x-data="adminPasswordGenerator(@js(old('password')), @js(old('password_confirmation')))" class="md:col-span-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label for="admin-user-password" class="mb-2 block text-sm font-bold text-slate-700">رمز عبور جدید</label>
                        <div class="mb-2 flex gap-2">
                            <button type="button" @click="generate()" class="inline-flex items-center gap-1 rounded-lg bg-info/10 px-3 py-2 text-xs font-bold text-info">
                                <x-heroicon-o-sparkles class="h-4 w-4" />ایجاد رمز سخت
                            </button>
                            <button type="button" @click="copy()" class="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-3 py-2 text-xs font-bold text-slate-600">
                                <x-heroicon-o-clipboard-document class="h-4 w-4" />کپی رمز
                            </button>
                        </div>
                    </div>
                    <div class="relative">
                        <input id="admin-user-password" dir="ltr" x-model="password" x-bind:type="visible ? 'text' : 'password'" name="password" autocomplete="off"
                            class="w-full rounded-xl border-slate-200 pl-11 text-sm focus:border-info focus:ring-info">
                        <button type="button" @click="visible = !visible" class="absolute left-2 top-1/2 -translate-y-1/2 rounded-lg p-2 text-slate-400 hover:bg-slate-100" aria-label="نمایش یا مخفی کردن رمز">
                            <x-heroicon-o-eye class="h-5 w-5" x-show="!visible" />
                            <x-heroicon-o-eye-slash class="h-5 w-5" x-show="visible" x-cloak />
                        </button>
                    </div>
                    <p class="mt-1 text-[11px] text-slate-400">برای نگه‌داشتن رمز فعلی، فیلد را خالی بگذارید. با ایجاد رمز جدید، هر دو فیلد پر می‌شوند.</p>
                    <label for="admin-user-password-confirmation" class="mt-4 mb-2 block text-sm font-bold text-slate-700">تکرار رمز عبور</label>
                    <input id="admin-user-password-confirmation" dir="ltr" x-model="confirmation" x-bind:type="visible ? 'text' : 'password'" name="password_confirmation" autocomplete="off"
                        class="w-full rounded-xl border-slate-200 text-sm focus:border-info focus:ring-info">
                </div>
            </div>
            <div class="border-t border-slate-100 pt-5">
                <h2 class="text-base font-black text-slate-900">دسترسی‌ها</h2>
                <div class="mt-4 grid gap-4 md:grid-cols-3">
                    <div><label class="mb-2 block text-sm font-bold text-slate-700">نقش</label>@if (! auth()->user()->isSeniorAdmin())
                            <input type="hidden" name="role" value="{{ $user->administrationRole() }}">
                        @endif
                        <select name="role" autocomplete="off" @disabled(! auth()->user()->isSeniorAdmin())
                            class="w-full rounded-xl border-slate-200 text-sm focus:border-info focus:ring-info">
                            @foreach (\App\Models\User::ADMINISTRABLE_ROLES as $value => $label)
                                <option value="{{ $value }}" @selected(old('role', $user->administrationRole()) === $value)>{{ $label }}</option>
                            @endforeach
                        </select></div><label
                        class="flex items-center gap-2 self-end rounded-xl bg-slate-50 p-3 text-sm font-bold text-slate-700"><input
                            type="checkbox" name="is_active" value="1" autocomplete="off" @checked(old('is_active', $user->is_active))
                            class="rounded border-slate-300 text-info focus:ring-info"> حساب فعال</label>
                        <label class="flex items-center gap-2 self-end rounded-xl bg-slate-50 p-3 text-sm font-bold text-slate-700"><input
                            type="checkbox" name="can_post_listings" value="1" autocomplete="off" @checked(old('can_post_listings', $user->can_post_listings))
                            class="rounded border-slate-300 text-info focus:ring-info"> اجازه ثبت آگهی</label>
                </div>
                @if (auth()->user()->isSuperAdmin())
                    <label class="mt-4 flex items-center gap-2 rounded-xl bg-slate-50 p-3 text-sm font-bold text-slate-700"><input type="checkbox" name="can_delete_attributes" value="1" @checked(old('can_delete_attributes', $user->can_delete_attributes)) class="rounded border-slate-300 text-info focus:ring-info"> اجازه حذف ویژگی‌ها برای مدیر فنی</label>
                @endif
                <div class="mt-4 max-w-xl">
                    <label class="mb-2 block text-sm font-bold text-slate-700">دسترسی به ایمپورت آگهی</label>
                    <select name="listing_import_parser_id" autocomplete="off" class="w-full rounded-xl border-slate-200 text-sm focus:border-info focus:ring-info">
                        <option value="">ایمپورت ندارد</option>
                        @foreach ($importParsers as $parser)
                            <option value="{{ $parser->id }}" @selected((string) old('listing_import_parser_id', $user->listing_import_parser_id) === (string) $parser->id)>{{ $parser->title }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-400">با انتخاب Parser، گزینهٔ «ایمپورت آگهی» برای کاربر فعال می‌شود.</p>
                </div>
            </div>
            <div class="flex flex-col-reverse gap-3 border-t border-slate-100 pt-5 sm:flex-row sm:justify-end"><a
                    href="{{ route('admin.users.index') }}"
                    class="rounded-xl bg-slate-100 px-5 py-3 text-center text-sm font-bold text-slate-600">انصراف</a><button
                    class="rounded-xl bg-info px-5 py-3 text-sm font-black text-white">ذخیره تغییرات</button></div>
        </form>
    </section>
</x-admin-layout>
