<x-admin-layout :title="\App\Http\Controllers\Admin\SupportController::SECTIONS[$section]">
    <section class="space-y-4">
        @include('support.feedback')
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-xl font-black">{{ \App\Http\Controllers\Admin\SupportController::SECTIONS[$section] }}</h1>
            <a class="rounded-lg bg-primary px-4 py-2 font-bold text-white" href="{{ route('admin.support.content.create', $section) }}">افزودن</a>
        </div>
        <form method="GET" class="flex items-end gap-2">
            <x-support-input name="q" label="جست‌وجو" :value="$search" maxlength="100" />
            <button class="rounded-lg border px-4 py-2">جست‌وجو</button>
        </form>
        <ul class="divide-y rounded-lg border bg-white dark:divide-slate-700 dark:border-slate-700 dark:bg-slate-900">
            @forelse ($items as $item)
                <li class="flex flex-wrap items-center justify-between gap-3 p-4">
                    <div>
                        <p class="font-bold">{{ $item->label ?? $item->title }}</p>
                        @if ($section !== 'categories')
                            <p class="text-sm">{{ $categories->get($item->category_id)?->label }}</p>
                        @endif
                        @if ($section === 'articles')
                            <p class="text-sm">{{ \App\Http\Controllers\Admin\SupportController::ARTICLE_STATUSES[$item->status] }} · {{ \App\Support\PersianDate::format($item->updated_at) }}</p>
                        @elseif ($section !== 'replies')
                            <p class="text-sm">{{ $item->active ? 'فعال' : 'غیرفعال' }}</p>
                        @endif
                    </div>
                    <div class="flex items-center gap-4 text-sm font-bold">
                        @if ($section === 'articles')
                            <a class="text-primary" href="{{ route('admin.support.articles.preview', $item) }}">پیش‌نمایش</a>
                        @endif
                        <a class="text-primary" href="{{ route('admin.support.content.edit', [$section, $item->id]) }}">ویرایش</a>
                        <form method="POST" action="{{ route('admin.support.content.destroy', [$section, $item->id]) }}" onsubmit="return confirm('این مورد حذف شود؟')">
                            @csrf
                            @method('DELETE')
                            <button class="text-red-700 dark:text-red-400">حذف</button>
                        </form>
                    </div>
                </li>
            @empty
                <li class="p-4">موردی پیدا نشد.</li>
            @endforelse
        </ul>
        @if ($section !== 'categories')
            {{ $items->links() }}
        @endif
    </section>
</x-admin-layout>
