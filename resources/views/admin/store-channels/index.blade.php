<x-admin-layout title="مدیریت کانال‌های فروشگاه">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><p class="text-xs font-bold text-info">محتوا و کانال‌های عمومی فروشگاه‌ها</p><h1 class="mt-1 text-xl font-black text-slate-900 dark:text-white">مدیریت کانال‌های فروشگاه</h1></div>
            <a href="{{ route('admin.dashboard') }}" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-700 dark:border-slate-700 dark:text-slate-200">بازگشت به مدیریت</a>
        </div>
    </x-slot>

    <section class="space-y-6">
        @if (session('status'))<div role="status" class="rounded-xl border border-success/25 bg-success/10 px-4 py-3 text-sm font-bold text-success">{{ session('status') }}</div>@endif
        <div class="admin-card overflow-hidden p-4 sm:p-5">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3"><h2 class="text-lg font-black text-slate-900 dark:text-white">گزارش‌های محتوا</h2>
                <nav class="flex flex-wrap gap-2 text-xs font-bold">
                    @foreach (['pending' => 'در انتظار', 'reviewed' => 'بررسی‌شده', 'dismissed' => 'ردشده', 'all' => 'همه'] as $key => $label)
                        <a href="{{ route('admin.store-channels.index', ['status' => $key]) }}" @class(['rounded-lg px-3 py-2', 'bg-info text-white' => $status === $key, 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-200' => $status !== $key])>{{ $label }}</a>
                    @endforeach
                </nav>
            </div>
            <div class="space-y-3">
                @forelse ($reports as $report)
                    <article class="rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0"><p class="font-black text-slate-900 dark:text-white">{{ $report->channel->name }} · {{ $report->channel->storefront->name }}</p>
                                <p class="mt-1 text-xs text-slate-500">{{ $report->post ? 'گزارش یک پست' : 'گزارش کانال' }} · دلیل: {{ $report->reason }} · ثبت {{ \App\Support\PersianNumber::digits(\App\Support\PersianDate::format($report->created_at, 'Y/m/d H:i')) }}</p>
                                @if ($report->post?->body)<p class="mt-2 whitespace-pre-line break-words text-sm text-slate-700 dark:text-slate-200">{{ $report->post->body }}</p>@endif
                                @if ($report->details)<p class="mt-2 whitespace-pre-line break-words text-xs leading-6 text-slate-500">{{ $report->details }}</p>@endif
                                <p class="mt-2 text-[11px] text-slate-400">وضعیت: {{ $report->status }} · گزارشگر: {{ $report->reporter?->name ?? 'حساب حذف‌شده' }}</p>
                            </div>
                            @if ($report->status === 'pending')
                                <div class="flex shrink-0 gap-2">
                                    <form method="POST" action="{{ route('admin.store-channel-reports.review', $report) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="reviewed"><button class="rounded-lg bg-success/10 px-3 py-2 text-xs font-bold text-success">بررسی شد</button></form>
                                    <form method="POST" action="{{ route('admin.store-channel-reports.review', $report) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="dismissed"><button class="rounded-lg bg-slate-100 px-3 py-2 text-xs font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-200">رد گزارش</button></form>
                                </div>
                            @endif
                        </div>
                    </article>
                @empty<div class="rounded-xl bg-slate-50 p-8 text-center text-sm text-slate-500 dark:bg-slate-900">گزارشی برای این وضعیت وجود ندارد.</div>@endforelse
            </div>
            @if ($reports->hasPages())<div class="mt-4">{{ $reports->links() }}</div>@endif
        </div>

        <div class="admin-card overflow-hidden p-4 sm:p-5">
            <h2 class="mb-4 text-lg font-black text-slate-900 dark:text-white">کانال‌ها</h2>
            <div class="space-y-2">
                @forelse ($channels as $channel)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                        <div class="min-w-0"><p class="truncate text-sm font-black text-slate-900 dark:text-white">{{ $channel->name }} · {{ $channel->storefront->name }}</p><p class="mt-1 text-xs text-slate-500">@{{ $channel->slug }} · {{ \App\Support\PersianNumber::digits($channel->members_count) }} عضو · {{ $channel->is_public ? 'عمومی' : 'خصوصی' }} · گروه {{ $channel->group?->is_active ? 'فعال' : 'خاموش' }}</p></div>
                        <form method="POST" action="{{ route('admin.store-channels.status.update', $channel) }}">@csrf @method('PATCH')<input type="hidden" name="is_active" value="{{ $channel->is_active ? 0 : 1 }}"><button class="rounded-lg px-3 py-2 text-xs font-bold {{ $channel->is_active ? 'bg-error/10 text-error' : 'bg-success/10 text-success' }}">{{ $channel->is_active ? 'غیرفعال‌کردن برای بررسی' : 'فعال‌کردن' }}</button></form>
                    </div>
                @empty<div class="rounded-xl bg-slate-50 p-8 text-center text-sm text-slate-500 dark:bg-slate-900">کانالی ثبت نشده است.</div>@endforelse
            </div>
            @if ($channels->hasPages())<div class="mt-4">{{ $channels->links() }}</div>@endif
        </div>
    </section>
</x-admin-layout>
