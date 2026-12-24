<x-admin-layout title="ایمپورت خودکار آگهی">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-xs font-bold text-info">پیام‌های ورودی تلگرام</p>
                <h1 class="mt-1 text-xl font-black text-slate-900">ایمپورت خودکار آگهی</h1>
            </div>
            <a href="{{ route('admin.listing-imports.test.create') }}" class="rounded-xl bg-info/10 px-4 py-2 text-sm font-bold text-info">تست ایمپورت آگهی</a>
        </div>
    </x-slot>

    <section class="space-y-5">
        <div class="admin-card p-5 text-sm leading-7 text-slate-600">
            پیام‌ها پس از دریافت در این صف ذخیره می‌شوند. برای هر پیام فروشگاه را انتخاب کنید تا متن وارد پیش‌نمایش تست ایمپورت شود. ثبت نهایی از همان‌جا آگهی را فقط برای بررسی مدیر می‌سازد.
        </div>

        <form method="GET" class="admin-card flex flex-wrap items-end gap-3 p-4">
            <label class="min-w-48 flex-1 text-sm font-bold">کانال
                <select name="channel" class="mt-2 block w-full rounded-lg border-slate-200 text-sm">
                    <option value="">همه کانال‌ها</option>
                    @foreach ($channels as $channel)
                        <option value="{{ $channel }}" @selected(request('channel') === $channel)>{{ '@'.$channel }}</option>
                    @endforeach
                </select>
            </label>
            <label class="min-w-48 flex-1 text-sm font-bold">وضعیت
                <select name="status" class="mt-2 block w-full rounded-lg border-slate-200 text-sm">
                    <option value="">همه وضعیت‌ها</option>
                    @foreach (['new' => 'جدید', 'previewing' => 'در حال بررسی', 'imported' => 'ارسال‌شده برای بررسی آگهی', 'dismissed' => 'کنار گذاشته‌شده'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button class="rounded-lg bg-info px-5 py-2.5 text-sm font-bold text-white">اعمال فیلتر</button>
        </form>

        <div class="space-y-4">
            @forelse ($messages as $message)
                <article class="admin-card overflow-hidden p-4 sm:p-5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-info/10 px-3 py-1 text-xs font-bold text-info" dir="ltr">{{ '@'.$message->channel_username }}</span>
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">{{ ['new' => 'جدید', 'previewing' => 'در حال بررسی', 'imported' => 'ارسال‌شده برای بررسی آگهی', 'dismissed' => 'کنار گذاشته‌شده'][$message->status] ?? $message->status }}</span>
                            <span class="text-xs text-slate-400">پیام {{ $message->message_id }} · {{ $message->message_date?->timezone('Asia/Tehran')->format('Y/m/d H:i') }}</span>
                        </div>
                        @if ($message->status === 'imported' && $message->listing_ids)
                            <div class="flex flex-wrap gap-2">
                                @foreach ($message->listing_ids as $listingId)
                                    <a class="text-xs font-bold text-info underline" href="{{ route('admin.listings.edit', $listingId) }}">آگهی {{ $listingId }}</a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    <pre dir="auto" class="mt-4 max-h-80 overflow-auto whitespace-pre-wrap rounded-xl bg-slate-50 p-4 text-sm leading-7 text-slate-800">{{ $message->text }}</pre>
                    @if (in_array($message->status, ['new', 'previewing'], true))
                        <div class="mt-4 grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-end">
                            <form method="POST" action="{{ route('admin.listing-imports.automatic.preview', $message) }}" class="contents">
                                @csrf
                                <label class="min-w-0 text-sm font-bold">فروشگاه مقصد
                                    <select name="seller" required class="mt-2 block w-full min-w-0 rounded-lg border-slate-200 text-sm">
                                        <option value="">انتخاب فروشگاه</option>
                                        @foreach ($sellers as $seller)
                                            <option value="{{ $seller->id }}" @selected((int) $seller->id === (int) ($defaultSellerByChannel[strtolower(ltrim(trim($message->channel_username), '@'))] ?? 0))>{{ $seller->storefront->name }} · {{ $seller->name }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <button class="rounded-lg bg-primary px-5 py-2.5 text-sm font-bold text-white">باز کردن پیش‌نمایش</button>
                            </form>
                            <form method="POST" action="{{ route('admin.listing-imports.automatic.dismiss', $message) }}">
                                @csrf @method('PATCH')
                                <button class="rounded-lg border border-slate-200 px-4 py-2.5 text-sm font-bold text-slate-600">کنار گذاشتن</button>
                            </form>
                        </div>
                    @endif
                </article>
            @empty
                <div class="admin-card p-10 text-center text-sm text-slate-500">پیامی با این فیلترها پیدا نشد.</div>
            @endforelse
        </div>
        {{ $messages->links() }}
    </section>
</x-admin-layout>
