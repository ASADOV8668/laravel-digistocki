<x-admin-layout :title="\App\Http\Controllers\Admin\SupportController::SECTIONS[$section]">
    <section class="max-w-4xl space-y-4">
        <a class="text-sm font-bold text-primary" href="{{ route('admin.support.content.index', $section) }}">بازگشت</a>
        <h1 class="text-xl font-black">{{ $item->exists ? 'ویرایش' : 'افزودن' }} · {{ \App\Http\Controllers\Admin\SupportController::SECTIONS[$section] }}</h1>
        @include('support.feedback')
        <form method="POST" enctype="multipart/form-data" class="space-y-4 rounded-lg border bg-white p-5 dark:border-slate-700 dark:bg-slate-900"
            action="{{ $item->exists ? route('admin.support.content.update', [$section, $item->id]) : route('admin.support.content.store', $section) }}">
            @csrf
            @if ($item->exists)
                @method('PATCH')
            @endif
            <x-support-input name="title" :label="$section === 'faqs' ? 'سؤال' : 'عنوان'" :value="$item->title" maxlength="255" required />
            @if ($section === 'categories')
                <x-support-select name="parent_id" label="دستهٔ والد" empty="دستهٔ اصلی"
                    :options="$categories->reject(fn ($category) => $category->id === $item->id || in_array($item->id, $category->ancestors, true))->pluck('label', 'id')"
                    :value="old('parent_id', $item->parent_id)" />
                <x-support-select name="icon" label="آیکون" empty="بدون آیکون" :options="\App\Services\Support\CategoryTree::ICONS" :value="old('icon', $item->icon)" />
            @elseif ($section === 'articles')
                @php
                    $current = $categories->get($item->category_id);
                    $root = $current->ancestors[0] ?? $item->category_id;
                    $selectedRoot = (string) old('category_id', $root);
                    $selectedSubcategory = (string) old('subcategory_id', $item->category_id !== $root ? $item->category_id : null);
                @endphp
                <div class="grid gap-4 sm:grid-cols-2" x-data="{ root: @js($selectedRoot), subcategory: @js($selectedSubcategory) }">
                    <x-support-select name="category_id" label="دستهٔ اصلی" empty="انتخاب دستهٔ اصلی"
                        :options="$categories->reject(fn ($category) => $category->parent_id !== null)->pluck('label', 'id')"
                        :value="$selectedRoot" x-model="root" x-on:change="subcategory = ''" required />
                    <label class="block space-y-1">
                        <span class="block text-sm font-bold">زیردسته</span>
                        <select name="subcategory_id" x-model="subcategory" class="w-full rounded-lg border-slate-300 bg-white dark:border-slate-600 dark:bg-slate-800">
                            <option value="">بدون زیردسته</option>
                            @foreach ($categories as $category)
                                @if ($category->parent_id !== null)
                                    <option value="{{ $category->id }}" @selected($selectedSubcategory === (string) $category->id)
                                        x-bind:hidden="root !== @js((string) $category->ancestors[0])"
                                        x-bind:disabled="root !== @js((string) $category->ancestors[0])">{{ $category->label }}</option>
                                @endif
                            @endforeach
                        </select>
                    </label>
                </div>
            @else
                <x-support-select name="category_id" label="دسته‌بندی یا زیردسته" empty="انتخاب دسته‌بندی"
                    :options="$categories->pluck('label', 'id')" :value="old('category_id', $item->category_id)" required />
            @endif
            @if (in_array($section, ['categories', 'articles'], true))
                <x-support-input name="description" label="توضیحات" :value="$item->description" :multiline="true" rows="3" maxlength="4000" />
            @endif
            @if ($section === 'articles')
                @include('admin.support.editor')
                <x-support-input name="video_url" label="لینک ویدئوی آموزشی" :value="$item->video_url" type="url" maxlength="2048" dir="ltr" />
                @foreach (['cover' => 'تصویر شاخص', 'inline_image' => 'تصویر داخل متن', 'attachment' => 'فایل پیوست'] as $field => $label)
                    <x-support-input :name="$field" :label="$label" type="file" />
                    @if ($item->{$field})
                        <a class="text-sm font-bold text-primary" href="{{ route('admin.support.articles.file', [$item, $field]) }}">مشاهده فایل فعلی</a>
                    @endif
                @endforeach
                <x-support-select name="status" label="وضعیت انتشار" :options="\App\Http\Controllers\Admin\SupportController::ARTICLE_STATUSES"
                    :value="old('status', $item->status ?? 'draft')" required />
            @elseif ($section !== 'categories')
                <x-support-input name="body" label="پاسخ" :value="$item->body" :multiline="true" rows="7" maxlength="50000" required />
            @endif
            @if ($section !== 'replies')
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-support-select name="audience" label="مخاطب" :options="\App\Services\Support\CategoryTree::AUDIENCES"
                        :value="old('audience', $item->audience ?? 'both')" required />
                    <x-support-input name="position" label="ترتیب نمایش" :value="$item->position ?? 0" type="number" min="0" max="1000000" required />
                </div>
            @endif
            @if (in_array($section, ['categories', 'faqs'], true))
                <x-support-select name="active" label="وضعیت" :options="[1 => 'فعال', 0 => 'غیرفعال']" :value="old('active', $item->active ?? 1)" required />
            @endif
            <button class="rounded-lg bg-primary px-4 py-2 font-bold text-white">ذخیره</button>
        </form>
    </section>
</x-admin-layout>
