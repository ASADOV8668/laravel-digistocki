@php
    $prefix = $admin ? 'admin.support.tickets.' : 'support.tickets.';
    $statuses = \App\Models\Support\Ticket::STATUSES;
@endphp
<x-dynamic-component :component="$canAssign ? 'admin-layout' : 'app-layout'" :title="$ticket->title">
    <section @class(['space-y-4', 'px-4 py-6' => !$canAssign])>
        <a class="font-bold text-primary" href="{{ route($prefix.'index') }}">فهرست درخواست‌ها</a>
        @include('support.feedback')
        <div class="space-y-2 rounded-lg border bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
            <h1 class="text-xl font-black">{{ $ticket->title }}</h1>
            <p>{{ $ticket->category->title }} · {{ $ticket->subject }}</p>
            <p class="text-sm">شماره پیگیری <bdi class="break-all font-mono">{{ $ticket->reference }}</bdi></p>
            <p class="font-bold">{{ $statuses[$ticket->status] }}</p>
            @if ($admin)
                <form method="POST" action="{{ route($prefix.'update', $ticket) }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    @method('PATCH')
                    <x-support-select name="status" label="وضعیت" :options="$statuses" :value="old('status', $ticket->status)" />
                    @if ($canAssign)
                        <x-support-select name="operator_id" label="اپراتور مسئول" empty="بدون اپراتور"
                            :options="$ticket->operator && !$operators->has($ticket->operator_id) ? $operators->union([$ticket->operator_id => $ticket->operator->name.' (بدون دسترسی)']) : $operators"
                            :value="old('operator_id', $ticket->operator_id)" />
                    @endif
                    <button class="rounded-lg border px-4 py-2">{{ $canAssign ? 'ذخیره وضعیت و اپراتور' : 'ذخیره وضعیت' }}</button>
                </form>
            @endif
        </div>
        <h2 class="font-black">سوابق مکاتبات</h2>
        @foreach ($messages as $message)
            <article @class(['space-y-2 rounded-lg border p-4', 'bg-amber-50 dark:bg-amber-950' => in_array($message->kind, ['note', 'event']), 'bg-white dark:bg-slate-900' => in_array($message->kind, ['user', 'operator']), 'dark:border-slate-700'])>
                <div class="flex flex-wrap justify-between gap-2 text-sm">
                    <p class="font-bold">
                        {{ $message->sender }}
                        @switch($message->kind)
                            @case('note') · یادداشت داخلی @break
                            @case('event') · تغییر در تیکت @break
                            @case('operator') · پشتیبانی @break
                        @endswitch
                    </p>
                    <time datetime="{{ $message->created_at->toIso8601String() }}">{{ \App\Support\PersianDate::format($message->created_at, 'Y/m/d H:i') }}</time>
                </div>
                <p class="whitespace-pre-wrap break-words">{{ $message->body }}</p>
                @if ($message->attachment)
                    <a class="block font-bold text-primary" href="{{ route($prefix.'file', [$ticket, $message->id]) }}">دانلود پیوست</a>
                @endif
            </article>
        @endforeach
        {{ $messages->links() }}
        @if ($admin || $ticket->status !== 'closed')
            <form x-data method="POST" action="{{ route($prefix.'reply', $ticket) }}" enctype="multipart/form-data"
                class="space-y-4 rounded-lg border bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                @csrf
                @if ($admin && $replies->isNotEmpty() && $ticket->status !== 'closed')
                    <label class="block space-y-1">
                        <span class="block text-sm font-bold">افزودن پاسخ آماده از دستهٔ تیکت</span>
                        <select @change="if ($event.target.value) { $refs.reply.value += ($refs.reply.value ? '\n\n' : '') + $event.target.value; $event.target.selectedIndex = 0; $refs.reply.focus(); }"
                            class="w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-800">
                            <option value="">انتخاب پاسخ</option>
                            @foreach ($replies as $reply)
                                <option value="{{ $reply->body }}">{{ $reply->title }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <x-support-input name="body" :label="$ticket->status === 'closed' ? 'یادداشت داخلی' : 'متن پاسخ'" :multiline="true" rows="6" maxlength="50000" x-ref="reply" required />
                <x-support-input name="attachment" label="تصویر یا فایل پیوست (حداکثر ۱۰ مگابایت)" type="file" accept="image/jpeg,image/png,image/webp,image/gif,application/pdf,text/plain" />
                @if ($admin)
                    @if ($ticket->status === 'closed')
                        <input type="hidden" name="internal" value="1">
                    @else
                        <label class="flex items-center gap-2 text-sm font-bold">
                            <input type="checkbox" name="internal" value="1" @checked(old('internal'))>
                            یادداشت داخلی
                        </label>
                    @endif
                @endif
                <button class="rounded-lg bg-primary px-4 py-2 font-bold text-white">ثبت پیام</button>
            </form>
        @endif
    </section>
</x-dynamic-component>
