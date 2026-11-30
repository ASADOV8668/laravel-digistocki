<x-admin-layout title="آمار و گزارش‌های پشتیبانی">
    <section class="space-y-6">
        <h1 class="text-xl font-black">آمار و گزارش‌های پشتیبانی</h1>
        <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            @foreach ([
                'تیکت‌های ثبت‌شده' => $totals['total'],
                'تیکت‌های باز' => $totals['total'] - $totals['closed'],
                'تیکت‌های بسته' => $totals['closed'],
                'میانگین زمان اولین پاسخ' => $totals['first_count'] ? round($totals['first_seconds'] / $totals['first_count'] / 60, 1).' دقیقه' : '—',
                'میانگین زمان حل درخواست' => $totals['resolved_count'] ? round($totals['resolved_seconds'] / $totals['resolved_count'] / 60, 1).' دقیقه' : '—',
            ] as $label => $value)
                <div class="rounded-lg border bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                    <dt class="text-sm">{{ $label }}</dt>
                    <dd class="mt-2 text-lg font-black">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach (['مقالات پربازدید' => $most, 'مقالات کم‌بازدید' => $least] as $label => $ranking)
                <section class="space-y-3 rounded-lg border bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                    <h2 class="font-black">{{ $label }}</h2>
                    <ol class="space-y-2">
                        @forelse ($ranking as $article)
                            <li class="flex justify-between gap-2">
                                <a class="text-primary" href="{{ route('admin.support.articles.preview', $article) }}">{{ $article->title }}</a>
                                <span>{{ $article->views }} بازدید</span>
                            </li>
                        @empty
                            <li>مقاله‌ای ثبت نشده است.</li>
                        @endforelse
                    </ol>
                </section>
            @endforeach
        </div>
        <section class="space-y-3">
            <h2 class="font-black">بازدید و رأی مقالات</h2>
            <div class="overflow-x-auto rounded-lg border bg-white dark:border-slate-700 dark:bg-slate-900">
                <table class="w-full whitespace-nowrap text-start text-sm">
                    <thead><tr class="border-b dark:border-slate-700"><th scope="col" class="p-3 text-start">مقاله</th><th scope="col" class="p-3">بازدید</th><th scope="col" class="p-3">مفید</th><th scope="col" class="p-3">غیرمفید</th></tr></thead>
                    <tbody>
                        @forelse ($articles as $article)
                            <tr class="border-b last:border-0 dark:border-slate-700">
                                <td class="p-3"><a class="text-primary" href="{{ route('admin.support.articles.preview', $article) }}">{{ $article->title }}</a></td>
                                <td class="p-3 text-center">{{ $article->views }}</td>
                                <td class="p-3 text-center">{{ $article->helpful }}</td>
                                <td class="p-3 text-center">{{ $article->unhelpful }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-3">مقاله‌ای ثبت نشده است.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $articles->links() }}
        </section>
        <section class="space-y-3">
            <h2 class="font-black">عملکرد اپراتورها</h2>
            <div class="overflow-x-auto rounded-lg border bg-white dark:border-slate-700 dark:bg-slate-900">
                <table class="w-full whitespace-nowrap text-sm">
                    <thead><tr class="border-b dark:border-slate-700"><th scope="col" class="p-3 text-start">اپراتور</th><th scope="col" class="p-3">واگذارشده</th><th scope="col" class="p-3">تیکت‌های پاسخ‌داده‌شده</th><th scope="col" class="p-3">بسته‌شده از تیکت‌های واگذارشده</th></tr></thead>
                    <tbody>
                        @forelse ($operators as $operator)
                            <tr class="border-b last:border-0 dark:border-slate-700">
                                <td class="p-3">{{ $operator->name }}</td>
                                <td class="p-3 text-center">{{ $operator->assigned }}</td>
                                <td class="p-3 text-center">{{ $operator->replied }}</td>
                                <td class="p-3 text-center">{{ $operator->closed }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-3">اپراتوری پیدا نشد.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $operators->links() }}
        </section>
    </section>
</x-admin-layout>
