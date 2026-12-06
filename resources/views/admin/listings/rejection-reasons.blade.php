<x-admin-layout title="دلایل آماده رد آگهی">
    <section class="max-w-4xl space-y-4">
        <a class="font-bold text-primary" href="{{ route('admin.listings.index') }}">بازگشت به مدیریت آگهی‌ها</a>
        <h1 class="text-xl font-black">دلایل آماده رد آگهی</h1>
        @if ($errors->any())
            <p role="alert" class="rounded-lg bg-error/10 p-3 text-sm text-error">{{ $errors->first() }}</p>
        @endif
        <form method="POST" action="{{ route('admin.listings.rejection-reasons.store') }}" class="flex flex-wrap items-end gap-3 rounded-lg border p-4">
            @csrf
            <x-support-input name="title" label="عنوان دلیل جدید" required maxlength="255" />
            <x-support-input name="position" label="ترتیب نمایش" type="number" min="0" max="1000000" :value="100" required />
            <x-support-select name="active" label="وضعیت" :options="[1 => 'فعال', 0 => 'غیرفعال']" :value="1" />
            <button class="rounded-lg bg-primary px-3 py-2 font-bold text-white">افزودن دلیل</button>
        </form>
        @foreach ($reasons as $reason)
            <div class="space-y-2 rounded-lg border p-4">
                <form method="POST" action="{{ route('admin.listings.rejection-reasons.update', $reason) }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    @method('PATCH')
                    <label class="block space-y-1">
                        <span class="block text-sm font-bold">عنوان دلیل</span>
                        <input name="title" value="{{ $reason->title }}" class="w-full rounded-lg border-slate-300" maxlength="255" required>
                    </label>
                    <label class="block space-y-1">
                        <span class="block text-sm font-bold">ترتیب نمایش</span>
                        <input name="position" type="number" min="0" max="1000000" value="{{ $reason->position }}" class="w-28 rounded-lg border-slate-300" required>
                    </label>
                    <x-support-select name="active" label="وضعیت" :options="[1 => 'فعال', 0 => 'غیرفعال']" :value="(int) $reason->active" />
                    <button class="rounded-lg border px-3 py-2 font-bold">ذخیره</button>
                </form>
                @if (!$reason->decisions_count)
                    <form method="POST" action="{{ route('admin.listings.rejection-reasons.destroy', $reason) }}" onsubmit="return confirm('این دلیل حذف شود؟')">
                        @csrf
                        @method('DELETE')
                        <button class="text-sm font-bold text-error">حذف</button>
                    </form>
                @else
                    <p class="text-sm text-slate-500">استفاده‌شده در {{ $reason->decisions_count }} تصمیم</p>
                @endif
            </div>
        @endforeach
        {{ $reasons->links() }}
    </section>
</x-admin-layout>
