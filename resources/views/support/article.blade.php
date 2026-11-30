<x-app-layout :title="$article->title">
    <section class="space-y-4 px-4 py-6">
        <a class="font-bold text-primary" href="{{ route('support.index') }}">راهنما و پشتیبانی</a>
        <a class="ms-2 text-sm text-primary" href="{{ route('support.index', ['category' => $category->id]) }}">{{ $category->label }}</a>
        @include('support.feedback')
        @include('support.article-content', ['preview' => false])
        @auth
            <form method="POST" action="{{ route('support.articles.vote', $article) }}" class="flex flex-wrap items-center gap-3">
                @csrf
                <span class="font-bold">آیا این مقاله مفید بود؟</span>
                <button name="helpful" value="1" aria-pressed="{{ $vote !== null && (bool) $vote ? 'true' : 'false' }}" class="rounded-lg border px-4 py-2 aria-pressed:border-primary aria-pressed:text-primary">مفید بود</button>
                <button name="helpful" value="0" aria-pressed="{{ $vote !== null && !(bool) $vote ? 'true' : 'false' }}" class="rounded-lg border px-4 py-2 aria-pressed:border-primary aria-pressed:text-primary">مفید نبود</button>
            </form>
        @else
            <a class="text-primary" href="{{ route('login') }}">ورود برای ثبت رأی</a>
        @endauth
        @if ($related->isNotEmpty())
            <section class="space-y-3 rounded-lg border bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                <h2 class="font-black">مقاله‌های مرتبط</h2>
                <ul class="space-y-2">
                    @foreach ($related as $item)
                        <li><a class="font-bold text-primary" href="{{ route('support.articles.show', $item) }}">{{ $item->title }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </section>
</x-app-layout>
