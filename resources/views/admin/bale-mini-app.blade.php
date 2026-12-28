@extends('admin.bale-mini-layout')

@section('content')
    <dl class="grid gap-3 sm:grid-cols-3">
        <div class="admin-card p-4"><dt class="text-sm text-slate-500">آگهی جدید امروز</dt><dd class="font-bold text-slate-900">{{ $newListings }}</dd></div>
        <div class="admin-card p-4"><dt class="text-sm text-slate-500">در انتظار تأیید</dt><dd class="font-bold text-slate-900">{{ $inbox['listings'] }}</dd></div>
        <div class="admin-card p-4"><dt class="text-sm text-slate-500">گزارش باز</dt><dd class="font-bold text-slate-900">{{ $inbox['reports'] }}</dd></div>
    </dl>

    <h2 class="text-lg font-black text-slate-900 dark:text-white">آگهی‌های در انتظار تأیید</h2>
    <form method="get" action="{{ route('admin.bale.mini.queue') }}" class="admin-card flex flex-wrap items-end gap-3 p-4">
        <label>عنوان <input name="q" type="search" maxlength="100" value="{{ $filters['q'] ?? '' }}"></label>
        <label>دسته
            <select name="device">
                <option value="">همهٔ دستگاه‌ها</option>
                @foreach ($devices as $key => $label)
                    <option value="{{ $key }}" @selected(($filters['device'] ?? '') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>تاریخ ثبت <input name="date" type="date" value="{{ $filters['date'] ?? '' }}"></label>
        <button class="rounded-lg bg-primary px-4 py-2 font-bold text-white">جست‌وجو</button>
        @if ($filters)
            <a class="font-bold text-primary" href="{{ route('admin.bale.mini.queue') }}">بازگشت به کل صف</a>
        @endif
    </form>
    @forelse ($listings as $listing)
        <article class="admin-card space-y-3 break-words p-4" aria-labelledby="listing-{{ $listing->id }}">
            <h3 class="font-black text-slate-900" id="listing-{{ $listing->id }}">{{ $listing->title }}</h3>
            <p>{{ $listing->brand?->name }} {{ $listing->phoneModel?->name }}</p>
            <p>{{ $listing->price_on_request ? 'تماس بگیرید' : number_format($listing->price ?? 0).' تومان' }}</p>
            @if ($listing->city || $listing->province)
                <p>{{ $listing->city?->name ?? $listing->province->name }}</p>
            @endif
            @if ($listing->images->isNotEmpty())
                <div class="my-3 flex gap-3 overflow-x-auto">
                    @foreach ($listing->images as $image)
                        @if ($imageUrl = $image->displayUrl())
                            <a class="font-bold text-primary" href="{{ $imageUrl }}" aria-label="باز کردن عکس {{ $loop->iteration }} آگهی">
                                <img class="h-24 w-32 max-w-none rounded-lg object-cover" src="{{ $image->displayUrl(true) }}" alt="عکس {{ $loop->iteration }} آگهی" loading="lazy">
                            </a>
                        @endif
                    @endforeach
                </div>
            @endif
            @if (filled($listing->description))
                <p class="whitespace-pre-wrap text-sm text-slate-600">{{ $listing->description }}</p>
            @endif
            @if ($listing->attributeValues->isNotEmpty())
                <dl class="grid gap-2 sm:grid-cols-2">
                    @foreach ($listing->attributeValues as $value)
                        @if ($value->attribute)
                            <div>
                                <dt>{{ $value->attribute->name }}</dt>
                                <dd class="font-bold text-slate-900">{{ $value->attribute->slug === 'color' ? $value->attribute->optionLabel((string) ($value->value_string ?? '')) : ($value->value_json ? collect($value->value_json)->implode('، ') : ($value->value_string ?? $value->value_integer ?? $value->value_decimal ?? ($value->value_boolean ? 'بله' : 'خیر'))) }} {{ $value->attribute->unit }}</dd>
                            </div>
                        @endif
                    @endforeach
                </dl>
            @endif
            <a class="font-bold text-primary" href="{{ route('admin.listings.edit', $listing) }}">مشخصات کامل در پنل</a>
            @can('approve', $listing)
                <form method="post" action="{{ route('admin.bale.mini.review', ['listing' => $listing, 'action' => 'approve'] + \Illuminate\Support\Arr::except($filters, 'listing')) }}">
                    @csrf
                    @method('PATCH')
                    <button class="rounded-lg bg-primary px-4 py-2 font-bold text-white">تأیید آگهی</button>
                </form>
            @endcan
            @can('reject', $listing)
                @php($rejectErrors = $errors->getBag('reject_'.$listing->id))
                <details @if ($rejectErrors->any()) open @endif>
                    <summary class="cursor-pointer font-bold text-primary">رد آگهی</summary>
                    <form method="post" action="{{ route('admin.bale.mini.review', ['listing' => $listing, 'action' => 'reject'] + \Illuminate\Support\Arr::except($filters, 'listing')) }}">
                        @csrf
                        @method('PATCH')
                        <label class="block" for="preset-{{ $listing->id }}">دلیل آماده</label>
                        <select class="block w-full sm:w-auto" id="preset-{{ $listing->id }}" name="reason_preset">
                            <option value="">دلیل دلخواه</option>
                            @foreach ($reasons as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <label class="block" for="reason-{{ $listing->id }}">متن دلیل دلخواه</label>
                        <textarea class="block w-full" rows="3" id="reason-{{ $listing->id }}" name="rejection_reason" minlength="5" maxlength="1000">{{ $rejectErrors->any() ? old('rejection_reason') : '' }}</textarea>
                        @if ($rejectErrors->any())
                            <p role="alert">{{ $rejectErrors->first('rejection_reason') }}</p>
                        @endif
                        <button class="mt-2 rounded-lg bg-error px-4 py-2 font-bold text-white">ثبت رد آگهی</button>
                    </form>
                </details>
            @endcan
        </article>
    @empty
        <p class="admin-card p-4 text-slate-600">{{ $filters ? 'آگهی در انتظار مطابق این انتخاب پیدا نشد.' : 'هیچ آگهی در انتظار تأیید نیست.' }}</p>
    @endforelse

    @if ($listings->hasPages())
        <nav class="flex flex-wrap justify-between gap-3 font-bold text-primary" aria-label="صفحه‌بندی آگهی‌ها">
            @if ($listings->previousPageUrl())
                <a class="font-bold text-primary" href="{{ $listings->previousPageUrl() }}">صفحه قبل</a>
            @endif
            <span>صفحه {{ $listings->currentPage() }} از {{ $listings->lastPage() }}</span>
            @if ($listings->nextPageUrl())
                <a class="font-bold text-primary" href="{{ $listings->nextPageUrl() }}">صفحه بعد</a>
            @endif
        </nav>
    @endif

    <h2 class="text-lg font-black text-slate-900 dark:text-white">تاریخچهٔ بررسی در بله</h2>
    @forelse ($history as $decision)
        <article class="admin-card space-y-3 break-words p-4">
            <h3 class="font-black text-slate-900">{{ $decision->listing_title ?? 'آگهی شمارهٔ '.$decision->listing_id }}</h3>
            <p>{{ $decision->action === 'approve' ? 'تأیید شد' : 'رد شد' }} توسط {{ $decision->admin_name ?? 'مدیر شمارهٔ '.$decision->admin_id }}</p>
            <p>{{ \App\Support\PersianDate::format(\Illuminate\Support\Carbon::parse($decision->created_at)->setTimezone('Asia/Tehran'), 'Y/m/d H:i') }}</p>
            @if ($decision->reason)
                <p>{{ $decision->reason }}</p>
            @endif
        </article>
    @empty
        <p class="admin-card p-4 text-slate-600">هنوز تصمیمی در ربات یا پنل موبایلی ثبت نشده است.</p>
    @endforelse
    <nav class="flex flex-wrap justify-between gap-3 font-bold text-primary" aria-label="صفحه‌بندی تاریخچه">
        @if ($history->previousPageUrl())
            <a class="font-bold text-primary" href="{{ $history->previousPageUrl() }}">تاریخچهٔ قبلی</a>
        @endif
        @if ($history->nextPageUrl())
            <a class="font-bold text-primary" href="{{ $history->nextPageUrl() }}">تاریخچهٔ بعدی</a>
        @endif
    </nav>
@endsection
