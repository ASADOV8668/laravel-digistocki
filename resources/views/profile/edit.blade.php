<x-app-layout title="پروفایل">
    <x-slot name="header">
        <div class="profile-glass-surface flex items-center justify-between gap-3 rounded-xl px-4 py-3">
            <div class="flex min-w-0 items-center gap-3">
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-primary-50 text-primary">
                    <x-heroicon-o-user class="h-6 w-6" />
                </span>
                <div class="min-w-0">
                    <p class="text-xs font-bold text-primary">حساب کاربری</p>
                    <h1 class="mt-1 text-xl font-black text-neutral">پروفایل من</h1>
                </div>
            </div>
            <a href="{{ route('storefront.edit') }}"
                class="profile-glass-action flex shrink-0 items-center gap-2 rounded-lg px-3 py-2.5 text-sm font-bold transition hover:brightness-105 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                <x-heroicon-o-building-storefront class="h-5 w-5" />
                <span>{{ $user->storefront ? 'فروشگاه من' : 'ثبت فروشگاه' }}</span>
            </a>
        </div>
    </x-slot>
    <section class="space-y-5 px-4 py-6">
        <div class="profile-glass-surface flex items-center gap-3 rounded-lg p-3"><span
                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary text-base font-black text-white">{{ mb_substr($user->personalDisplayName(), 0, 1) }}</span>
            <div class="min-w-0">
                <x-user-name :user="$user" class="text-sm font-bold" />
                <p class="profile-glass-muted mt-0.5 text-[11px]">
                    {{ auth()->user()->mobile ?: $user->email ?: 'اطلاعات تماس ثبت نشده' }}</p>
            </div>
        </div>
        <details class="profile-glass-surface group overflow-hidden rounded-xl">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 px-5 py-3 focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary">
                <span class="min-w-0">
                    <span class="flex items-center gap-2 font-black text-neutral"><x-heroicon-o-identification class="h-5 w-5 shrink-0 text-primary" />اطلاعات شخصی</span>
                    <span class="profile-glass-muted mt-1 block text-xs">نام و ایمیل خود را مدیریت کنید؛ شماره تماس قابل ویرایش نیست.</span>
                </span>
                <x-heroicon-o-chevron-down class="h-5 w-5 shrink-0 text-slate-500 transition-transform group-open:rotate-180" />
            </summary>
            <div class="profile-glass-divider border-t p-5">@include('profile.partials.update-profile-information-form')</div>
        </details>
        <details class="profile-glass-surface group overflow-hidden rounded-xl">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 px-5 py-3 focus-visible:outline focus-visible:outline-2 focus-visible:outline-info">
                <span class="min-w-0">
                    <span class="flex items-center gap-2 font-black text-neutral"><x-heroicon-o-lock-closed class="h-5 w-5 shrink-0 text-info" />امنیت حساب</span>
                    <span class="profile-glass-muted mt-1 block text-xs">مدیریت و تغییر رمز عبور حساب.</span>
                </span>
                <x-heroicon-o-chevron-down class="h-5 w-5 shrink-0 text-slate-500 transition-transform group-open:rotate-180" />
            </summary>
            <div class="profile-glass-divider border-t p-5">@include('profile.partials.update-password-form')</div>
        </details>
        <details class="profile-glass-surface group overflow-hidden rounded-xl">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 px-5 py-3 focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary">
                <span class="min-w-0">
                    <span class="flex items-center gap-2 font-black text-neutral"><x-heroicon-o-chat-bubble-left-right class="h-5 w-5 shrink-0 text-primary" />راهنما و پشتیبانی</span>
                    <span class="profile-glass-muted mt-1 block text-xs">ثبت و پیگیری درخواست‌های پشتیبانی.</span>
                </span>
                <x-heroicon-o-chevron-down class="h-5 w-5 shrink-0 text-slate-500 transition-transform group-open:rotate-180" />
            </summary>
            <nav aria-label="راهنما و پشتیبانی" class="profile-glass-divider space-y-2 border-t p-3">
                <a href="{{ route('support.tickets.create') }}" class="profile-glass-item flex items-center gap-3 rounded-lg px-3 py-3 text-sm font-semibold text-neutral hover:text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary dark:text-slate-100">
                    <x-heroicon-o-pencil-square class="h-5 w-5 shrink-0 text-primary" />
                    <span>ثبت تیکت پشتیبانی</span>
                </a>
                <a href="{{ route('support.tickets.index') }}" class="profile-glass-item flex items-center gap-3 rounded-lg px-3 py-3 text-sm font-semibold text-neutral hover:text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary dark:text-slate-100">
                    <x-heroicon-o-clipboard-document-list class="h-5 w-5 shrink-0 text-primary" />
                    <span>درخواست‌های پشتیبانی من</span>
                </a>
            </nav>
        </details>
    </section>
</x-app-layout>
