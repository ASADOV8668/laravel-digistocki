<x-admin-layout title="تست انتشار لیست قیمت">
    <x-slot name="header"><h1 class="text-xl font-black">تست انتشار لیست قیمت</h1></x-slot>
    <main class="space-y-4 p-4 sm:p-6">
        <div class="rounded-2xl border border-sky-200 bg-sky-50 p-4 text-sm leading-7 text-sky-950 dark:border-sky-900 dark:bg-sky-950/30 dark:text-sky-100">
            این صفحه متن را با قالب ایمپورت و تنظیم واحد قیمت همان فروشگاه تحلیل می‌کند و نتیجه را برای بررسی نشان می‌دهد. اجرای تست چیزی در سایت منتشر یا در دیتابیس ذخیره نمی‌کند.
        </div>

        <form method="POST" action="{{ route('admin.price-lists.test.analyze') }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900 sm:p-6">
            @csrf
            <label class="block text-sm font-bold">فروشگاه
                <select name="store_id" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-800">
                    <option value="">انتخاب فروشگاه</option>
                    @foreach ($stores as $candidate)
                        <option value="{{ $candidate->id }}" @selected((int) old('store_id', $selectedStoreId) === $candidate->id)>{{ $candidate->name }} · {{ $candidate->user?->name ?? 'فروشنده نامشخص' }} · {{ $candidate->listingImportParser?->title ?? 'بدون قالب' }}</option>
                    @endforeach
                </select>
            </label>
            @error('store_id')<p class="text-sm font-bold text-rose-600">{{ $message }}</p>@enderror
            <label class="block text-sm font-bold">عنوان اختیاری
                <input name="title" value="{{ old('title', $sourceTitle ?? '') }}" maxlength="160" class="mt-1 block w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-800">
            </label>
            <label class="block text-sm font-bold">متن لیست قیمت
                <textarea name="text" rows="12" required maxlength="{{ config('price_lists.max_text_length', 40000) }}" dir="auto" class="mt-1 block w-full rounded-xl border-slate-300 text-sm leading-7 dark:border-slate-700 dark:bg-slate-800">{{ old('text', $sourceText ?? '') }}</textarea>
            </label>
            @error('text')<p class="text-sm font-bold text-rose-600">{{ $message }}</p>@enderror
            <button class="rounded-xl bg-primary px-5 py-3 text-sm font-black text-white">تحلیل و نمایش نتیجهٔ آزمایشی</button>
        </form>

        @if (is_array($result))
            <section class="space-y-3 rounded-2xl border border-emerald-200 bg-emerald-50/60 p-4 dark:border-emerald-900 dark:bg-emerald-950/20 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div><h2 class="font-black">نتیجهٔ تحلیل</h2><p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $store->name }} · {{ $result['title'] }}</p></div>
                    <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-black text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200">{{ count($result['items']) }} ردیف تشخیص داده شد · آزمایشی و ذخیره‌نشده</span>
                </div>
                <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
                    <table class="min-w-full text-right text-sm">
                        <thead class="bg-slate-100 text-xs dark:bg-slate-800"><tr><th class="p-3">ردیف</th><th class="p-3">مدل تشخیص‌داده‌شده</th><th class="p-3">قیمت خام/تومان</th><th class="p-3">واحد نیازمند بررسی</th><th class="p-3">متن ردیف</th></tr></thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($result['items'] as $index => $item)
                                <tr>
                                    <td class="p-3">{{ $index + 1 }}</td>
                                    <td class="p-3 font-bold">{{ trim(($item['brand_name'] ?? '').' '.($item['model_name'] ?? '')) ?: 'مدل تشخیص داده نشد' }}</td>
                                    <td class="p-3">{{ isset($item['price_toman']) ? number_format((int) $item['price_toman']) : '—' }}</td>
                                    <td class="p-3">{{ ($item['price_confirmation_required'] ?? false) ? 'بله' : 'خیر' }}</td>
                                    <td class="max-w-lg whitespace-pre-wrap p-3" dir="auto">{{ $item['raw'] ?? '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </main>
</x-admin-layout>
