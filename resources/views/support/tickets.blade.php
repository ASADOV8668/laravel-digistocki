<x-dynamic-component :component="$canAssign ? 'admin-layout' : 'app-layout'" :title="$admin ? 'مدیریت تیکت‌های پشتیبانی' : 'درخواست‌های پشتیبانی من'">
    <section @class(['space-y-4', 'px-4 py-6' => !$canAssign])>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-xl font-black">{{ $canAssign ? 'مدیریت تیکت‌های پشتیبانی' : ($admin ? 'تیکت‌های واگذارشده' : 'درخواست‌های پشتیبانی من') }}</h1>
            @unless ($admin)
                <div class="flex flex-wrap items-center gap-3">
                    <a class="font-bold text-primary" href="{{ route('support.index') }}">راهنما و پشتیبانی</a>
                    @if (app(\App\Services\SystemOptions::class)->bool('support_tickets_enabled'))
                        <a class="rounded-lg bg-primary px-4 py-2 font-bold text-white" href="{{ route('support.tickets.create') }}">ثبت درخواست</a>
                    @endif
                </div>
            @endunless
        </div>
        @include('support.feedback')
        <form method="GET" class="flex flex-wrap items-end gap-3 rounded-lg border bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
            <x-support-input name="q" label="جست‌وجوی عنوان، موضوع یا شماره پیگیری" :value="$filters['q'] ?? ''" maxlength="100" />
            <x-support-select name="status" label="وضعیت" empty="همه" :options="\App\Models\Support\Ticket::STATUSES" :value="$filters['status'] ?? null" />
            @if ($canAssign)
                <x-support-select name="operator_id" label="اپراتور" empty="همه" :options="$operators" :value="$filters['operator_id'] ?? null" />
            @endif
            @if ($admin)
                <x-support-select name="category_id" label="دسته‌بندی" empty="همه" :options="$categories->pluck('label', 'id')" :value="$filters['category_id'] ?? null" />
            @endif
            <button class="rounded-lg border px-4 py-2">جست‌وجو</button>
        </form>
        <ul class="divide-y rounded-lg border bg-white dark:divide-slate-700 dark:border-slate-700 dark:bg-slate-900">
            @forelse ($tickets as $ticket)
                <li>
                    <a class="flex flex-wrap items-center justify-between gap-3 p-4 hover:bg-primary/5"
                        href="{{ route($admin ? 'admin.support.tickets.show' : 'support.tickets.show', $ticket) }}">
                        <div class="min-w-0">
                            <p class="font-bold text-primary">{{ $ticket->title }}</p>
                            <p class="text-sm">{{ $ticket->category->title }} · {{ $ticket->subject }}</p>
                            <bdi class="break-all text-xs text-slate-500">{{ $ticket->reference }}</bdi>
                        </div>
                        <div class="text-sm">
                            <p class="font-bold">{{ \App\Models\Support\Ticket::STATUSES[$ticket->status] }}</p>
                            <p>{{ \App\Support\PersianDate::format($ticket->updated_at, 'Y/m/d H:i') }}</p>
                            @if ($admin && $ticket->operator)
                                <p>{{ $ticket->operator->name }}</p>
                            @endif
                        </div>
                    </a>
                </li>
            @empty
                <li class="p-4">درخواستی پیدا نشد.</li>
            @endforelse
        </ul>
        {{ $tickets->links() }}
    </section>
</x-dynamic-component>
