@extends('admin.bale-mini-layout')

@section('content')
    <h2 class="text-lg font-black text-slate-900 dark:text-white">گزارش‌های کاربران</h2>
    <form class="admin-card flex flex-wrap items-end gap-3 p-4" method="get" action="{{ route('admin.bale.mini.reports') }}">
        <label>وضعیت
            <select name="status">
                <option value="open" @selected($status === 'open')>گزارش‌های باز</option>
                @foreach ($statuses as $key => $label)
                    <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button class="rounded-lg bg-primary px-4 py-2 font-bold text-white" type="submit">نمایش</button>
    </form>

    @forelse ($reports as $report)
        <article class="admin-card space-y-3 break-words p-4" aria-labelledby="report-{{ $report->id }}">
            <h3 class="font-black text-slate-900" id="report-{{ $report->id }}">{{ $report->reason }}</h3>
            <p>{{ $statuses[$report->status] ?? $report->status }}</p>
            @if (filled($report->description))
                <p class="whitespace-pre-wrap text-sm text-slate-600">{{ $report->description }}</p>
            @endif
            @if ($report->listing)
                <a class="font-bold text-primary" href="{{ route('admin.listings.edit', $report->listing) }}">آگهی مرتبط · {{ $report->listing->title }}</a>
            @endif

            @php($options = array_diff_key($rules->availableStatuses($report), [$report->status => true]))
            @php($formErrors = $errors->getBag('report_'.$report->id))
            @if ($options)
                <form class="space-y-2" method="post" action="{{ route('admin.bale.mini.reports.update', $report) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="expected_status" value="{{ $report->status }}">
                    <label class="block" for="status-{{ $report->id }}">نتیجهٔ رسیدگی</label>
                    <select class="block w-full sm:w-auto" id="status-{{ $report->id }}" name="status" required>
                        <option value="">انتخاب وضعیت</option>
                        @foreach ($options as $key => $label)
                            <option value="{{ $key }}" @selected($formErrors->any() && old('status') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <label class="block" for="note-{{ $report->id }}">یادداشت مدیریتی</label>
                    <textarea class="block w-full" rows="3" id="note-{{ $report->id }}" name="note" maxlength="1000" required>{{ $formErrors->any() ? old('note') : '' }}</textarea>
                    @if ($formErrors->any())
                        <p role="alert">{{ $formErrors->first() }}</p>
                    @endif
                    <button class="rounded-lg bg-primary px-4 py-2 font-bold text-white" type="submit">ثبت نتیجه</button>
                </form>
            @endif

            @if ($updates->has($report->id))
                <details>
                    <summary class="cursor-pointer font-bold text-primary">تاریخچهٔ رسیدگی</summary>
                    @foreach ($updates->get($report->id) as $update)
                        <p>{{ $statuses[$update->status] ?? $update->status }} · {{ $update->admin_name ?? 'مدیر حذف‌شده' }} · {{ \App\Support\PersianDate::format(\Illuminate\Support\Carbon::parse($update->created_at)->setTimezone('Asia/Tehran'), 'Y/m/d H:i') }}</p>
                        <p class="whitespace-pre-wrap text-sm text-slate-600">{{ $update->note }}</p>
                    @endforeach
                </details>
            @endif
        </article>
    @empty
        <p class="admin-card p-4 text-slate-600">گزارشی با این وضعیت پیدا نشد.</p>
    @endforelse
    @include('admin.partials.bale-mini-pagination', ['items' => $reports])
@endsection
