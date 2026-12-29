<x-admin-layout title="نام‌های مستعار مدل برای ایمپورت">
    <x-slot name="header"><h1 class="text-xl font-black text-neutral">نام‌های مستعار مدل در ایمپورت</h1></x-slot>
    <main class="space-y-5 p-4">
        @if (session('status'))<p role="status" class="rounded-lg bg-emerald-50 p-3 text-sm font-bold text-emerald-800">{{ session('status') }}</p>@endif
        @if ($errors->any())<p role="alert" class="rounded-lg bg-red-50 p-3 text-sm font-bold text-red-800">{{ $errors->first() }}</p>@endif
        <form method="POST" action="{{ route('admin.listing-imports.model-aliases.store') }}" class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900 sm:grid-cols-[1fr_2fr_auto]">
            @csrf
            <label class="text-sm font-bold">نام یا مخفف تأییدشده
                <input name="alias" required minlength="2" maxlength="80" value="{{ old('alias') }}" placeholder="نمونه: 13PM" class="mt-1 block w-full rounded-lg border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-800">
            </label>
            <label class="text-sm font-bold">مدل مرجع
                <select name="phone_model_id" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-800">
                    <option value="">انتخاب مدل</option>
                    @foreach ($models as $model)
                        <option value="{{ $model->id }}" @selected((string) old('phone_model_id') === (string) $model->id)>{{ $model->brand?->name }} · {{ $model->name_en ?: $model->name }}</option>
                    @endforeach
                </select>
            </label>
            <button class="self-end rounded-lg bg-primary px-4 py-2.5 text-sm font-bold text-white">افزودن و تأیید</button>
        </form>
        <p class="text-xs leading-6 text-slate-500">نام مستعار فقط پس از ثبت مدیر در همین فهرست در تشخیص استفاده می‌شود. از ثبت عبارت مبهم مثل «۱۳» خودداری کنید و برای هر مخفف، مدل دقیق را انتخاب کنید.</p>
        <section class="space-y-3 rounded-xl border border-amber-200 bg-amber-50/70 p-4 dark:border-amber-800 dark:bg-amber-950/20">
            <h2 class="font-black text-amber-950 dark:text-amber-100">پیشنهادهای فروشندگان برای بررسی مدیر</h2>
            @forelse ($feedback as $item)
                <article class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-white p-3 dark:border-amber-800 dark:bg-slate-900">
                    <div class="min-w-0"><p class="break-words font-bold">«{{ $item->source_phrase }}» ← {{ $item->phoneModel?->brand?->name }} {{ $item->phoneModel?->name_en ?: $item->phoneModel?->name }}</p><p class="mt-1 text-xs text-slate-500">فروشگاه: {{ $item->seller?->name ?? 'حساب حذف‌شده' }} · این پیشنهاد تا تأیید شما در تشخیص فعال نیست.</p></div>
                    <div class="flex gap-2">
                        <form method="POST" action="{{ route('admin.listing-imports.model-aliases.feedback.approve', $item) }}">@csrf<button class="rounded-lg bg-emerald-600 px-3 py-2 text-sm font-bold text-white">تأیید به‌عنوان Alias</button></form>
                        <form method="POST" action="{{ route('admin.listing-imports.model-aliases.feedback.reject', $item) }}">@csrf<button class="rounded-lg border border-red-200 px-3 py-2 text-sm font-bold text-red-700">رد پیشنهاد</button></form>
                    </div>
                </article>
            @empty
                <p class="text-sm text-slate-600 dark:text-slate-300">پیشنهاد در انتظار بررسی وجود ندارد.</p>
            @endforelse
        </section>
        <div class="space-y-3">
            @forelse ($aliases as $alias)
                <article class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                    <div><p class="font-bold">{{ $alias->alias }} ← {{ $alias->phoneModel?->brand?->name }} {{ $alias->phoneModel?->name_en ?: $alias->phoneModel?->name }}</p><p class="mt-1 text-xs text-slate-500">{{ $alias->is_active ? 'فعال و تأییدشده' : 'غیرفعال' }}</p></div>
                    <div class="flex gap-2">
                        <form method="POST" action="{{ route('admin.listing-imports.model-aliases.update', $alias) }}">@csrf @method('PATCH')<input type="hidden" name="is_active" value="{{ $alias->is_active ? 0 : 1 }}"><button class="rounded-lg border px-3 py-2 text-sm font-bold">{{ $alias->is_active ? 'غیرفعال‌کردن' : 'فعال‌کردن' }}</button></form>
                        <form method="POST" action="{{ route('admin.listing-imports.model-aliases.destroy', $alias) }}" onsubmit="return confirm('این نام مستعار حذف شود؟')">@csrf @method('DELETE')<button class="rounded-lg border border-red-200 px-3 py-2 text-sm font-bold text-red-700">حذف</button></form>
                    </div>
                </article>
            @empty
                <p class="rounded-xl border border-dashed p-6 text-center text-sm text-slate-500">هنوز نام مستعاری ثبت نشده است.</p>
            @endforelse
            {{ $aliases->links() }}
        </div>
    </main>
</x-admin-layout>
