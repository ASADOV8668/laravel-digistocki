<div class="space-y-4">
    @auth
        <div class="flex flex-wrap gap-2">
            @if ($settings['support_tickets_enabled'])
                <a class="rounded-lg bg-primary px-4 py-2 font-bold text-white" href="{{ route('support.tickets.create') }}">ثبت تیکت پشتیبانی</a>
            @endif
            <a class="rounded-lg border px-4 py-2 font-bold text-primary" href="{{ route('support.tickets.index') }}">درخواست‌های پشتیبانی من</a>
        </div>
    @else
        @if ($settings['support_tickets_enabled'])
            <a class="inline-block rounded-lg bg-primary px-4 py-2 font-bold text-white" href="{{ route('login') }}">ورود برای ثبت درخواست پشتیبانی</a>
        @endif
    @endauth
    <form method="GET" class="grid items-end gap-3 rounded-lg border bg-white p-4 dark:border-slate-700 dark:bg-slate-900 sm:grid-cols-[1fr_1fr_auto]">
        <x-support-input type="search" name="q" label="جست‌وجوی راهنما و سؤالات متداول" :value="$search" maxlength="100" />
        <x-support-select name="category" label="دسته‌بندی" empty="همهٔ دسته‌ها" :options="$categories->pluck('label', 'id')" :value="$selected" />
        <button class="rounded-lg bg-primary px-4 py-2 font-bold text-white">جست‌وجو</button>
    </form>
    @if ($categories->isNotEmpty())
        @php
            $currentCategory = $categories->get($selected);
            $currentChildren = $categories->where('parent_id', $currentCategory?->id);
        @endphp
        @if ($currentCategory)
            <nav aria-label="مسیر دسته‌بندی" class="flex flex-wrap gap-2 text-sm">
                <a class="font-bold text-primary" href="{{ route('support.index', ['q' => $search]) }}">همهٔ دسته‌ها</a>
                @foreach ($currentCategory->ancestors as $id)
                    <a class="font-bold text-primary" href="{{ route('support.index', ['category' => $id, 'q' => $search]) }}">{{ $categories->get($id)->title }}</a>
                @endforeach
                <span aria-current="page">{{ $currentCategory->title }}</span>
            </nav>
        @endif
        @if ($currentChildren->isNotEmpty())
            <h2 class="font-black">{{ $currentCategory ? 'زیردسته‌ها' : 'دسته‌بندی‌های راهنما' }}</h2>
            <nav aria-label="{{ $currentCategory ? 'زیردسته‌ها' : 'دسته‌بندی‌های راهنما' }}" class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                @foreach ($currentChildren as $category)
                    <a href="{{ route('support.index', ['category' => $category->id, 'q' => $search]) }}"
                        class="flex items-center gap-2 rounded-lg border px-3 py-2 text-sm font-bold hover:border-primary hover:text-primary dark:border-slate-700">
                        @if ($category->icon && isset(\App\Services\Support\CategoryTree::ICONS[$category->icon]))
                            <x-dynamic-component :component="'heroicon-o-'.$category->icon" class="h-4 w-4 shrink-0" />
                        @endif
                        {{ $category->title }}
                    </a>
                @endforeach
            </nav>
        @endif
        @if ($categories->get($selected)?->description)
            <p class="text-sm leading-7">{{ $categories->get($selected)->description }}</p>
        @endif
    @endif
    <section class="space-y-3">
        <h2 class="font-black">مقالات و راهنماها</h2>
        @forelse ($articles as $article)
            <a class="block rounded-lg border bg-white p-4 dark:border-slate-700 dark:bg-slate-900" href="{{ route('support.articles.show', $article) }}">
                <h3 class="font-bold text-primary">{{ $article->title }}</h3>
                @if ($article->description)
                    <p class="mt-1 text-sm">{{ $article->description }}</p>
                @endif
            </a>
        @empty
            <p class="text-sm text-slate-500">مقاله‌ای پیدا نشد.</p>
        @endforelse
        {{ $articles->links() }}
    </section>
    <section class="space-y-3">
        <h2 class="font-black">سؤالات متداول</h2>
        @forelse ($faqs as $faq)
            <details class="rounded-lg border bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                <summary class="cursor-pointer font-bold">{{ $faq->title }}</summary>
                <p class="mt-3 whitespace-pre-wrap text-sm leading-7">{{ $faq->body }}</p>
            </details>
        @empty
            <p class="text-sm text-slate-500">سؤالی پیدا نشد.</p>
        @endforelse
        {{ $faqs->links() }}
    </section>
</div>
