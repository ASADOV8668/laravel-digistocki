<x-app-layout title="ثبت درخواست پشتیبانی">
    <section class="space-y-4 px-4 py-6">
        <a class="font-bold text-primary" href="{{ route('support.tickets.index') }}">درخواست‌های من</a>
        <h1 class="text-xl font-black">ثبت درخواست پشتیبانی</h1>
        @include('support.feedback')
        @if ($categories->isEmpty())
            <p class="rounded-lg border p-4">هنوز دسته‌ای برای ثبت درخواست فعال نشده است.</p>
        @else
            <form method="POST" action="{{ route('support.tickets.store') }}" enctype="multipart/form-data"
                x-data="{ category: @js((string) old('category_id', '')), subject: @js((string) old('subject_id', '')) }"
                class="space-y-4 rounded-lg border bg-white p-5 dark:border-slate-700 dark:bg-slate-900">
                @csrf
                <x-support-select name="category_id" label="دسته‌بندی" :options="$categories->pluck('label', 'id')" empty="انتخاب دسته‌بندی"
                    :value="old('category_id')" x-model="category" x-on:change="subject = ''" required />
                <label class="block space-y-1">
                    <span class="block text-sm font-bold">موضوع درخواست</span>
                    <select name="subject_id" x-model="subject" class="w-full rounded-lg border-slate-300 bg-white dark:border-slate-600 dark:bg-slate-800">
                        <option value="">موضوع دلخواه</option>
                        @foreach ($categories as $category)
                            @if ($category->ancestors)
                                <option value="{{ $category->id }}" @selected((int) old('subject_id') === $category->id)
                                    x-bind:hidden="!@js(array_map('strval', $category->ancestors)).includes(category)"
                                    x-bind:disabled="!@js(array_map('strval', $category->ancestors)).includes(category)">{{ $category->label }}</option>
                            @endif
                        @endforeach
                    </select>
                </label>
                <div x-show="!subject">
                    <x-support-input name="subject" label="موضوع دلخواه" maxlength="255" x-bind:required="!subject" x-bind:disabled="!!subject" />
                </div>
                <x-support-input name="title" label="عنوان" maxlength="255" required />
                <x-support-input name="body" label="توضیحات" :multiline="true" rows="7" maxlength="10000" required />
                <x-support-input name="attachment" label="تصویر یا فایل پیوست (حداکثر ۱۰ مگابایت)" type="file" accept="image/jpeg,image/png,image/webp,image/gif,application/pdf,text/plain" />
                <button class="rounded-lg bg-primary px-4 py-2 font-bold text-white">ثبت درخواست</button>
            </form>
        @endif
    </section>
</x-app-layout>
