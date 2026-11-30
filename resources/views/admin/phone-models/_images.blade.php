<details x-ref="modelImages" @if (session('image_model') === $model->id) open @endif class="mt-3 rounded-lg border border-slate-200">
    <summary class="cursor-pointer px-3 py-2 text-sm font-bold text-slate-700">تصاویر پیش‌فرض</summary>
    <div class="space-y-3 border-t border-slate-200 p-3">
        <p class="text-xs text-slate-600">تصاویر هنگام آپلود به WebP با ابعاد ۶۴۰ × ۶۴۰ و سقف ۶۰ کیلوبایت تبدیل می‌شوند.</p>
        <div class="flex flex-wrap gap-2" role="group" aria-label="انتخاب رنگ تصویر">
            @foreach ($images as $color => $url)
                <button type="button" data-color="{{ $color }}" @click="imageColor = $el.dataset.color"
                    :aria-pressed="imageColor === $el.dataset.color"
                    :class="imageColor === $el.dataset.color ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700'"
                    class="rounded-lg px-3 py-1.5 text-xs font-bold">
                    {{ $color ?: 'تصویر عمومی مدل' }}
                </button>
            @endforeach
        </div>
        @foreach ($images as $color => $url)
            @php($label = $color ?: 'تصویر عمومی مدل')
            <div data-color="{{ $color }}" x-show="imageColor === $el.dataset.color" x-cloak
                class="flex flex-wrap items-center gap-3 rounded-lg border border-slate-200 p-2">
                @if ($url)
                    <button type="button" aria-label="بزرگ‌نمایی {{ $label }}" data-image="{{ $url }}"
                        @click="preview = $el.dataset.image; $refs.imageDialog.showModal()"
                        class="h-12 w-12 shrink-0 rounded bg-white">
                        <img src="{{ $url }}" alt="" class="h-full w-full object-contain" loading="lazy">
                    </button>
                @endif
                <span class="min-w-24 text-xs font-bold text-slate-700">{{ $label }}</span>
                <form method="POST" enctype="multipart/form-data" action="{{ route('admin.phone-models.images.update', $model) }}"
                    class="flex flex-wrap items-center gap-2">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="color" value="{{ $color }}">
                    <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required
                        aria-label="{{ $label }}" class="w-44 max-w-full text-xs">
                    <button class="rounded bg-slate-900 px-3 py-1.5 text-xs font-bold text-white">{{ $url ? 'جایگزینی' : 'ذخیره' }}</button>
                </form>
                @if ($url)
                    <form method="POST" action="{{ route('admin.phone-models.images.destroy', $model) }}"
                        @submit="if (!confirm('تصویر پیش‌فرض حذف شود؟')) $event.preventDefault()">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="color" value="{{ $color }}">
                        <button class="rounded px-2 py-1.5 text-xs font-bold text-red-700">حذف</button>
                    </form>
                @endif
            </div>
        @endforeach
        @if ($model->slug === 'iphone-x')
            <a href="{{ asset('images/device-gallery/credits.html') }}" class="text-xs text-primary underline">منبع تصاویر اولیه</a>
        @endif
    </div>
</details>
@if ($thumbnail)
    <dialog x-ref="imageDialog" class="m-auto max-h-[90vh] w-[min(90vw,40rem)] rounded-lg bg-white p-3 backdrop:bg-black/60">
        <form method="dialog" class="mb-2">
            <button class="rounded bg-slate-100 px-3 py-1.5 text-sm text-slate-800">بستن</button>
        </form>
        <img :src="preview || null" alt="پیش‌نمایش تصویر {{ $model->name_fa ?: $model->name }}"
            class="mx-auto max-h-[75vh] w-full object-contain">
    </dialog>
@endif
