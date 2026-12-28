<x-admin-layout title="سابقهٔ ایمپورت آگهی">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-xl font-black text-neutral">سابقهٔ ایمپورت آگهی</h1>
            <a href="{{ route('admin.listing-imports.automatic.index') }}" class="rounded-lg bg-primary px-4 py-2 text-sm font-bold text-white">بازگشت به ایمپورت خودکار</a>
        </div>
    </x-slot>
    <main class="space-y-4 p-4">
        <form method="GET" class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 p-4 dark:border-slate-700">
            <label class="text-sm font-bold">وضعیت
                <select name="status" class="mt-1 block rounded-lg border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900">
                    <option value="">همه</option>
                    @foreach (['previewed' => 'پیش‌نمایش‌شده', 'completed' => 'تکمیل‌شده', 'rolled_back' => 'بازگردانده‌شده', 'failed' => 'ناموفق'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm font-bold">شناسه فروشنده
                <input type="number" min="1" name="seller" value="{{ request('seller') }}" class="mt-1 block w-36 rounded-lg border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900">
            </label>
            <button class="rounded-lg bg-primary px-4 py-2 text-sm font-bold text-white">فیلتر</button>
        </form>
        @forelse ($runs as $run)
            <article class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="font-bold">#{{ $run->id }} · {{ $run->seller?->name ?? 'فروشندهٔ حذف‌شده' }} · {{ $run->parser?->title ?? 'قالب حذف‌شده' }}</div>
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold dark:bg-slate-800">{{ ['previewed' => 'پیش‌نمایش‌شده', 'completed' => 'تکمیل‌شده', 'rolled_back' => 'بازگردانده‌شده', 'failed' => 'ناموفق'][$run->status] ?? $run->status }}</span>
                </div>
                <p class="mt-2 text-xs text-slate-500">{{ $run->created_at?->format('Y-m-d H:i:s') }} · اجراکننده: {{ $run->actor?->name ?? 'کاربر حذف‌شده' }} · منبع: {{ $run->source }} · تشخیص: {{ $run->detected_count }} · ثبت جدید: {{ $run->created_count }} · به‌روزرسانی: {{ $run->updated_count }}</p>
                @if ($run->listing_ids)
                    <p class="mt-1 text-xs text-slate-500">شناسه آگهی‌ها: {{ implode('، ', $run->listing_ids) }}</p>
                @endif
                <details class="mt-3 rounded-lg bg-slate-50 p-3 dark:bg-slate-800">
                    <summary class="cursor-pointer text-sm font-bold">نمایش متن ورودی و گزارش نتیجه</summary>
                    <pre class="mt-3 max-h-72 overflow-auto whitespace-pre-wrap rounded-lg bg-white p-3 text-xs dark:bg-slate-950" dir="auto">{{ $run->original_text }}</pre>
                    @if ($run->result_rows)
                        <pre class="mt-2 max-h-60 overflow-auto whitespace-pre-wrap rounded-lg bg-white p-3 text-xs dark:bg-slate-950" dir="auto">{{ json_encode($run->result_rows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
                    @endif
                    @if ($run->changed_listing_snapshots)
                        <p class="mt-2 text-xs font-bold">مقادیر قیمت قبل و بعد برای بررسی بازگشت کنترل‌شده</p>
                        <pre class="mt-1 max-h-48 overflow-auto whitespace-pre-wrap rounded-lg bg-white p-3 text-xs dark:bg-slate-950" dir="ltr">{{ json_encode($run->changed_listing_snapshots, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
                    @endif
                </details>
                @if ($run->status === 'completed' && (($run->created_count ?? 0) > 0 || ($run->updated_count ?? 0) > 0))
                    <form method="POST" action="{{ route('admin.listing-imports.history.rollback', $run) }}" class="mt-3" onsubmit="return confirm('فقط اگر آگهی‌ها پس از ایمپورت تغییر نکرده باشند، این عملیات بازگردانی می‌شود. ادامه می‌دهید؟')">
                        @csrf
                        <button class="rounded-lg border border-amber-300 px-4 py-2 text-sm font-bold text-amber-800">بازگردانی کنترل‌شده</button>
                    </form>
                @endif
            </article>
        @empty
            <p class="rounded-xl border border-dashed p-8 text-center text-sm text-slate-500">هنوز سابقه‌ای برای ایمپورت ثبت نشده است.</p>
        @endforelse
        {{ $runs->links() }}
    </main>
</x-admin-layout>
