<x-admin-layout title="کیف پول فروشگاه‌ها">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-xl font-black">کیف پول و دفتر تراکنش</h1>
            <a href="{{ route('admin.finance.orders.index') }}" class="rounded-xl bg-primary px-4 py-2 text-sm font-bold text-white">سفارش‌های بسته</a>
        </div>
    </x-slot>

    <div class="grid gap-4 md:grid-cols-4">
        @foreach ([['کیف پول‌ها', $summary['wallets']], ['موجودی کل', number_format($summary['balance']).' تومان'], ['جمع افزایش‌ها', number_format($summary['credits']).' تومان'], ['جمع برداشت‌ها', number_format($summary['debits']).' تومان']] as [$label, $value])
            <section class="admin-card p-5"><p class="text-sm text-slate-500">{{ $label }}</p><p class="mt-2 text-2xl font-black">{{ $value }}</p></section>
        @endforeach
    </div>

    <section class="admin-card mt-5 p-5">
        <form method="GET" class="mb-4 flex gap-2">
            <input name="search" value="{{ $search }}" class="public-input flex-1" placeholder="جست‌وجوی فروشگاه">
            <button class="rounded-xl bg-slate-900 px-4 py-2 font-bold text-white">جست‌وجو</button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-right text-sm">
                <thead><tr class="border-b"><th class="p-3">فروشگاه</th><th class="p-3">موجودی</th><th class="p-3">آخرین بروزرسانی</th><th class="p-3">عملیات</th></tr></thead>
                <tbody>
                    @forelse ($wallets as $wallet)
                        <tr class="border-b last:border-0"><td class="p-3 font-bold">{{ $wallet->store_name }}</td><td class="p-3">{{ number_format($wallet->balance_toman) }} تومان</td><td class="p-3">{{ $wallet->updated_at }}</td><td class="p-3"><a class="text-primary underline" href="{{ route('admin.finance.wallets.transactions', $wallet->id) }}">دفتر تراکنش</a></td></tr>
                    @empty
                        <tr><td colspan="4" class="p-6 text-center text-slate-500">هنوز کیف پولی ثبت نشده است.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $wallets->links() }}</div>
    </section>
</x-admin-layout>
