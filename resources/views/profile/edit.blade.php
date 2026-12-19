<x-app-layout title="پروفایل">
    <x-slot name="header">
        <div class="flex items-center gap-3"><span
                class="flex h-12 w-12 items-center justify-center rounded-lg bg-primary-50 text-primary"><x-heroicon-o-user
                    class="h-6 w-6" /></span>
            <div>
                <p class="text-xs font-bold text-primary">حساب کاربری</p>
                <h1 class="mt-1 text-xl font-black text-neutral">پروفایل من</h1>
            </div>
        </div>
    </x-slot>
    <section class="space-y-5 px-4 py-6">
        <div class="flex items-center gap-3 rounded-lg bg-slate-900 p-5 text-white"><span
                class="flex h-14 w-14 items-center justify-center rounded-full bg-primary text-xl font-black">{{ mb_substr($user->personalDisplayName(), 0, 1) }}</span>
            <div>
                <x-user-name :user="$user" class="font-black" />
                <p class="mt-1 text-xs text-white/60">
                    {{ auth()->user()->mobile ?: $user->email ?: 'اطلاعات تماس ثبت نشده' }}</p>
            </div>
        </div><a href="{{ route('storefront.edit') }}"
            class="flex items-center justify-between rounded-lg bg-primary p-5 text-white shadow-sm"><span><strong
                    class="block font-black">{{ auth()->user()->storefront?->isApproved() ? 'فروشگاه من' : 'درخواست پنل فروشگاهی' }}</strong><small class="mt-1 block text-xs text-white/75">اطلاعات
                    فروشگاه و آگهی‌هایتان را مدیریت کنید.</small></span><x-heroicon-o-building-storefront
                class="h-7 w-7" /></a>
        <details class="group overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 px-5 py-4 focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary">
                <span class="min-w-0">
                    <span class="flex items-center gap-2 font-black text-neutral"><x-heroicon-o-identification class="h-5 w-5 shrink-0 text-primary" />اطلاعات شخصی</span>
                    <span class="mt-1 block text-xs text-slate-500">نام، شماره موبایل و ایمیل خود را مدیریت کنید.</span>
                </span>
                <x-heroicon-o-chevron-down class="h-5 w-5 shrink-0 text-slate-500 transition-transform group-open:rotate-180" />
            </summary>
            <div class="border-t border-slate-100 p-5">@include('profile.partials.update-profile-information-form')</div>
        </details>
        <details class="group overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 px-5 py-4 focus-visible:outline focus-visible:outline-2 focus-visible:outline-info">
                <span class="min-w-0">
                    <span class="flex items-center gap-2 font-black text-neutral"><x-heroicon-o-lock-closed class="h-5 w-5 shrink-0 text-info" />امنیت حساب</span>
                    <span class="mt-1 block text-xs text-slate-500">مدیریت و تغییر رمز عبور حساب.</span>
                </span>
                <x-heroicon-o-chevron-down class="h-5 w-5 shrink-0 text-slate-500 transition-transform group-open:rotate-180" />
            </summary>
            <div class="border-t border-slate-100 p-5">@include('profile.partials.update-password-form')</div>
        </details>
    </section>
</x-app-layout>
