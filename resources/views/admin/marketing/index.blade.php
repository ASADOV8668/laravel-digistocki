<x-admin-layout title="تخفیف و تبلیغات">
    <x-slot name="header">
        <h1 class="text-xl font-black">تخفیف و تبلیغات</h1>
    </x-slot>

    <section class="admin-card space-y-4 p-5" aria-labelledby="marketing-status">
        <h2 id="marketing-status" class="font-bold">وضعیت تخفیف و تبلیغات</h2>
        <p class="text-sm leading-7 text-slate-600 dark:text-slate-300">
            کد تخفیف و کمپین‌های زمان‌دار از پنل قابل تعریف و غیرفعال‌سازی هستند. چرخه تبلیغات پولی در مرحله بعد به سفارش متصل می‌شود.
        </p>
        <a href="{{ route('admin.marketing.campaigns.index') }}" class="font-bold text-primary underline">مدیریت کدهای تخفیف و کمپین‌ها</a>
    </section>
</x-admin-layout>
