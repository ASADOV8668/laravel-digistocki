<x-admin-layout title="تنظیمات راهنما و پشتیبانی">
    <section class="max-w-2xl space-y-4">
        <h1 class="text-xl font-black">تنظیمات راهنما و پشتیبانی</h1>
        @include('support.feedback')
        <form method="POST" action="{{ route('admin.support.settings.update') }}" class="space-y-4 rounded-lg border bg-white p-5 dark:border-slate-700 dark:bg-slate-900">
            @csrf
            @method('PATCH')
            <x-support-select name="support_tickets_enabled" label="ثبت تیکت جدید" :options="[1 => 'فعال', 0 => 'غیرفعال']" :value="old('support_tickets_enabled', (int) $ticketsEnabled)" />
            <button class="rounded-lg bg-primary px-4 py-2 font-bold text-white">ذخیره تنظیمات</button>
        </form>
        <a class="inline-block font-bold text-primary" href="{{ route('admin.settings.edit') }}#support-contact-settings">ویرایش راه‌های ارتباطی پشتیبانی</a>
        <section class="space-y-4 rounded-lg border bg-white p-5 dark:border-slate-700 dark:bg-slate-900">
            <h2 class="font-black">دسترسی اپراتورهای پشتیبانی</h2>
            <form method="GET" class="flex flex-wrap items-end gap-2">
                <x-support-input type="search" name="operator_q" label="جست‌وجوی حساب با نام یا شماره موبایل" :value="$query" maxlength="100" />
                <button class="rounded-lg border px-4 py-2">جست‌وجو</button>
            </form>
            <ul class="divide-y dark:divide-slate-700">
                @forelse ($accounts as $account)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <span>{{ $account->name }} <bdi class="text-sm text-slate-500">{{ $account->mobile }}</bdi></span>
                        @if (($account->is_active && !$account->isSeller()) || $account->support_operator)
                            <form method="POST" action="{{ route('admin.support.settings.operators.update', $account) }}">
                                @csrf
                                @method('PATCH')
                                <button name="enabled" value="{{ $account->support_operator ? 0 : 1 }}" class="rounded-lg border px-3 py-2 text-sm font-bold">
                                    {{ $account->support_operator ? 'لغو دسترسی اپراتور' : 'اعطای دسترسی اپراتور' }}
                                </button>
                            </form>
                        @else
                            <span class="text-sm text-slate-500">{{ $account->isSeller() ? 'حساب فروشنده' : 'حساب غیرفعال' }}</span>
                        @endif
                    </li>
                @empty
                    <li class="py-3 text-sm text-slate-500">{{ $query === '' ? 'اپراتوری تعریف نشده است.' : 'حسابی پیدا نشد.' }}</li>
                @endforelse
            </ul>
            {{ $accounts->links() }}
        </section>
    </section>
</x-admin-layout>
