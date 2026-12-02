<x-admin-layout title="مدیریت مالی">
    <x-slot name="header">
        <h1 class="text-xl font-black">مدیریت مالی</h1>
    </x-slot>

    <section class="admin-card space-y-4 p-5" aria-labelledby="finance-status">
        <h2 id="finance-status" class="font-bold">وضعیت بخش مالی</h2>
        <p class="text-sm leading-7 text-slate-600 dark:text-slate-300">
            سفارش بسته و کیف پول فروشگاه‌ها در این بخش قابل پیگیری هستند. پرداخت، فاکتور و بازپرداخت در مراحل بعدی همین جریان تکمیل می‌شوند.
        </p>
        <div class="flex flex-wrap gap-4"><a href="{{ route('admin.finance.orders.index') }}" class="font-bold text-primary underline">پیش‌نویس سفارش بسته</a><a href="{{ route('admin.finance.wallets.index') }}" class="font-bold text-primary underline">کیف پول فروشگاه‌ها</a></div>
    </section>
</x-admin-layout>
