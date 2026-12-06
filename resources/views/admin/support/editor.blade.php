<div x-data="{
    insert(template) {
        const editor = $refs.body;
        const start = editor.selectionStart;
        const end = editor.selectionEnd;
        editor.setRangeText(template.replace('TEXT', () => editor.value.slice(start, end) || 'متن'), start, end, 'end');
        editor.focus();
    }
}" class="space-y-2">
    <label for="support-article-body" class="text-sm font-bold">محتوای مقاله</label>
    <div class="flex flex-wrap gap-2 text-sm">
        @foreach ([
            'تیتر' => "\n## TEXT\n",
            'پررنگ' => '**TEXT**',
            'لینک' => '[TEXT](https://example.com)',
            'تصویر با نشانی' => '![TEXT](https://example.com/image.jpg)',
            'تصویر بارگذاری‌شده' => '![TEXT](support-inline-image)',
            'جدول' => "\n| ستون اول | ستون دوم |\n| --- | --- |\n| TEXT | مقدار |\n",
            'ویدئو' => '[تماشای ویدئو](support-video)',
            'پیوست' => '[دریافت فایل](support-attachment)',
        ] as $label => $template)
            <button type="button" class="rounded-lg border px-3 py-1" @click="insert(@js($template))">{{ $label }}</button>
        @endforeach
    </div>
    <textarea id="support-article-body" x-ref="body" name="body" required maxlength="50000" rows="12"
        class="w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-800">{{ old('body', $item->body) }}</textarea>
    <p class="text-sm text-slate-500">محتوا با Markdown نوشته می‌شود. برای بررسی نتیجه، مقاله را ذخیره و پیش‌نمایش را باز کنید.</p>
</div>
