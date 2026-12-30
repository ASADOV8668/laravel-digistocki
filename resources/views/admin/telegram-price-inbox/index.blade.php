<x-admin-layout title="ایمپورت خودکار آگهی">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-xs font-bold text-info">پیام‌های ورودی تلگرام</p>
                <h1 class="mt-1 text-xl font-black text-slate-900">ایمپورت خودکار آگهی</h1>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admin.listing-imports.model-aliases.index') }}" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-700 dark:border-slate-700 dark:text-slate-200">نام‌های مستعار مدل</a>
                <a href="{{ route('admin.listing-imports.history.index') }}" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-700 dark:border-slate-700 dark:text-slate-200">سابقهٔ ایمپورت</a>
                <a href="{{ route('admin.listing-imports.test.create') }}" class="rounded-xl bg-info/10 px-4 py-2 text-sm font-bold text-info">تست ایمپورت آگهی</a>
            </div>
        </div>
    </x-slot>

    <section class="space-y-5" data-telegram-inbox>
        @if (session('status'))
            <div role="status" class="rounded-xl border border-info/25 bg-info/10 px-4 py-3 text-sm font-bold leading-6 text-info">{{ session('status') }}</div>
        @endif
        <div class="admin-card telegram-inbox-surface p-5 text-sm leading-7 text-slate-600">
            پیام‌ها پس از دریافت در این صف ذخیره می‌شوند. برای هر پیام فروشگاه را انتخاب کنید تا متن وارد پیش‌نمایش تست ایمپورت شود. ثبت نهایی از همان‌جا آگهی را فقط برای بررسی مدیر می‌سازد.
        </div>

        <nav aria-label="بخش‌های پیام‌های ایمپورت" class="telegram-inbox-nav flex flex-wrap gap-2">
            @foreach (['all' => 'همه پیام‌های فعال', 'new' => 'جدید', 'previewing' => 'در حال بررسی', 'imported' => 'ارسال‌شده‌ها', 'dismissed' => 'سطل زباله'] as $value => $label)
                <a href="{{ route('admin.listing-imports.automatic.index', [...request()->only('channel'), 'status' => $value]) }}"
                    @if ($status === $value) aria-current="page" @endif
                    class="telegram-inbox-nav-item rounded-lg border px-4 py-2 text-sm font-bold {{ $status === $value ? 'border-primary bg-primary text-white' : 'border-slate-200 bg-white text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200' }}">
                    {{ $label }}
                </a>
            @endforeach
        </nav>
        <form method="GET" class="admin-card telegram-inbox-surface telegram-inbox-filter flex flex-wrap items-end gap-3 p-4">
            <input type="hidden" name="status" value="{{ $status }}">
            <label class="min-w-48 flex-1 text-sm font-bold">کانال
                <select name="channel" class="telegram-inbox-filter-select mt-2 block w-full rounded-lg border-slate-200 text-sm">
                    <option value="">همه کانال‌ها</option>
                    @foreach ($channels as $channel)
                        <option value="{{ $channel }}" @selected(request('channel') === $channel)>{{ '@'.$channel }}</option>
                    @endforeach
                </select>
            </label>
            <button class="telegram-inbox-filter-button rounded-lg bg-info px-5 py-2.5 text-sm font-bold text-white">اعمال فیلتر</button>
        </form>

        <div class="w-full space-y-4" data-inbox-list>
            @foreach ($messages as $message)
                @php
                    $reviewMedia = $message->reviewMediaItems();
                    $hasReviewImages = collect($reviewMedia)->contains('kind', 'image');
                    $hasReviewVideos = collect($reviewMedia)->contains('kind', 'video');
                @endphp
                <article class="admin-card telegram-inbox-surface min-w-0 overflow-hidden p-4 sm:p-5" data-inbox-card x-data="{ expanded: false, mediaTab: '{{ $hasReviewImages ? 'image' : 'video' }}' }">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-info/10 px-3 py-1 text-xs font-bold text-info" dir="ltr">{{ '@'.$message->channel_username }}</span>
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">{{ ['new' => 'جدید', 'previewing' => 'در حال بررسی', 'imported' => 'ارسال‌شده برای بررسی آگهی', 'dismissed' => 'سطل زباله'][$message->status] ?? $message->status }}</span>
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
                    @if (filled($message->text) || $reviewMedia !== [])
                        <div class="mt-4 grid grid-cols-1 gap-3 xl:grid-cols-5" dir="ltr">
                            @if (filled($message->text))
                                <div class="min-w-0 xl:col-span-3" dir="rtl">
                                    <pre id="telegram-text-{{ $message->id }}" dir="auto" :class="expanded ? 'max-h-none overflow-visible' : 'max-h-80 overflow-y-auto'" class="telegram-inbox-copy break-words whitespace-pre-wrap rounded-xl p-4 text-sm leading-7 text-slate-800">{{ $message->text }}</pre>
                                    @if (mb_strlen($message->text) > 500 || substr_count($message->text, "\n") > 10)
                                        <button type="button" @click="expanded = !expanded" :aria-expanded="expanded" aria-controls="telegram-text-{{ $message->id }}" class="telegram-text-toggle mt-3" x-text="expanded ? 'نمایش کمتر' : 'نمایش کامل متن'">نمایش کامل متن</button>
                                    @endif
                                </div>
                            @endif
                            @if ($reviewMedia !== [])
                                <div class="telegram-inbox-media min-w-0 self-start rounded-xl p-2 xl:col-span-2 {{ filled($message->text) ? '' : 'xl:col-start-4' }}" dir="rtl">
                                    <div class="mb-2 flex flex-wrap items-center gap-2" role="tablist" aria-label="انتخاب نوع رسانه">
                                        @if ($hasReviewImages)
                                            <button type="button" role="tab" @click="mediaTab = 'image'" :aria-selected="mediaTab === 'image'" :class="mediaTab === 'image' ? 'telegram-inbox-tab-active border-info bg-info text-white shadow-sm' : 'telegram-inbox-tab'" class="rounded-lg border px-3 py-1.5 text-xs font-bold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-info">عکس</button>
                                        @endif
                                        @if ($hasReviewVideos)
                                            <button type="button" role="tab" @click="mediaTab = 'video'" :aria-selected="mediaTab === 'video'" :class="mediaTab === 'video' ? 'telegram-inbox-tab-active border-info bg-info text-white shadow-sm' : 'telegram-inbox-tab'" class="rounded-lg border px-3 py-1.5 text-xs font-bold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-info">فیلم</button>
                                        @endif
                                    </div>
                                    <div class="grid grid-cols-1 gap-2">
                                        @foreach ($reviewMedia as $media)
                                            <div x-show="mediaTab === '{{ $media['kind'] }}'" x-cloak role="tabpanel" class="telegram-inbox-media-item min-w-0 rounded-lg p-1.5">
                                                @if ($media['kind'] === 'video')
                                                    <video class="max-h-[28rem] w-full rounded-lg bg-black" controls preload="metadata" playsinline>
                                                        <source src="{{ route('admin.listing-imports.automatic.media', [$message, $media['index']]) }}" type="{{ $media['mime_type'] }}">
                                                        مرورگر شما پخش ویدیو را پشتیبانی نمی‌کند.
                                                    </video>
                                                @else
                                                    <a href="{{ route('admin.listing-imports.automatic.media', [$message, $media['index']]) }}" target="_blank" rel="noopener" aria-label="نمایش تصویر پیوست {{ $loop->iteration }}">
                                                        <img src="{{ route('admin.listing-imports.automatic.media', [$message, $media['index']]) }}" alt="تصویر پیوست {{ $loop->iteration }}" loading="lazy" class="max-h-[28rem] w-full rounded-lg bg-slate-100 object-contain">
                                                    </a>
                                                @endif
                                                <p class="mt-1.5 break-all text-[11px] leading-4 text-slate-500">{{ $media['name'] }}</p>
                                                @php
                                                    $currentBytes = (int) $media['size_bytes'];
                                                    $originalBytes = (int) $media['original_size_bytes'];
                                                    $currentSizeLabel = $currentBytes >= 1048576
                                                        ? \App\Support\PersianNumber::digits(number_format($currentBytes / 1048576, 2).' مگابایت')
                                                        : \App\Support\PersianNumber::digits(number_format($currentBytes / 1024, 1).' کیلوبایت');
                                                    $originalSizeLabel = $originalBytes >= 1048576
                                                        ? \App\Support\PersianNumber::digits(number_format($originalBytes / 1048576, 2).' مگابایت')
                                                        : \App\Support\PersianNumber::digits(number_format($originalBytes / 1024, 1).' کیلوبایت');
                                                    $savedPercent = $originalBytes > 0 && $originalBytes > $currentBytes
                                                        ? (int) round((1 - $currentBytes / $originalBytes) * 100)
                                                        : 0;
                                                @endphp
                                                <p class="mt-1 text-[11px] leading-5 text-slate-600 dark:text-slate-300">
                                                    حجم فعلی {{ $currentSizeLabel }}
                                                    @if ($originalBytes > $currentBytes)
                                                        · پیش از فشرده‌سازی {{ $originalSizeLabel }} · کاهش {{ \App\Support\PersianNumber::digits($savedPercent) }}٪
                                                    @elseif ($media['compression_status'] === 'compressed')
                                                        · فشرده‌شده
                                                    @elseif ($media['compression_status'] === 'unsupported')
                                                        · ابزار فشرده‌سازی این نوع رسانه روی سرور در دسترس نیست
                                                    @elseif ($media['compression_status'] === 'failed')
                                                        · فشرده‌سازی ناموفق بود؛ فایل اصلی حفظ شده
                                                    @else
                                                        · بدون کاهش حجم
                                                    @endif
                                                </p>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endif
                    @if (in_array($message->status, ['new', 'previewing'], true))
                        <div class="telegram-inbox-destination-surface mt-4 flex flex-wrap items-end gap-3 p-3 sm:p-4">
                            <form method="POST" action="{{ route('admin.listing-imports.automatic.preview', $message) }}" class="contents">
                                @csrf
                                <label class="w-full min-w-0 text-sm font-bold">فروشگاه مقصد
                                    <select name="seller" required class="telegram-inbox-destination-select mt-2 block w-full min-w-0 rounded-lg border-slate-200 text-sm">
                                        <option value="">انتخاب فروشگاه</option>
                                        @foreach ($sellers as $seller)
                                            <option value="{{ $seller->id }}" @selected((int) $seller->id === (int) ($defaultSellerByChannel[strtolower(ltrim(trim($message->channel_username), '@'))] ?? 0))>{{ $seller->storefront->name }} · {{ $seller->name }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <button class="telegram-inbox-destination-preview rounded-lg bg-primary px-5 py-2.5 text-sm font-bold text-white">باز کردن پیش‌نمایش</button>
                            </form>
                            <form method="POST" data-inbox-action action="{{ route('admin.listing-imports.automatic.dismiss', $message) }}">
                                @csrf @method('PATCH')
                                <button type="submit" title="انتقال به سطل زباله" aria-label="انتقال پیام به سطل زباله" class="telegram-inbox-destination-dismiss rounded-lg border border-slate-200 p-2.5 text-error hover:bg-error/10"><x-heroicon-o-trash class="h-5 w-5" /></button>
                            </form>
                        </div>
                    @endif
                    @if ($message->status === 'dismissed')
                        <div class="mt-4 flex flex-wrap gap-3">
                            <form method="POST" data-inbox-action action="{{ route('admin.listing-imports.automatic.restore', $message) }}">
                                @csrf @method('PATCH')
                                <button type="submit" class="rounded-lg border border-slate-200 px-4 py-2.5 text-sm font-bold text-slate-600">بازگرداندن به صف</button>
                            </form>
                            <form method="POST" data-inbox-action action="{{ route('admin.listing-imports.automatic.destroy', $message) }}" onsubmit="return confirm('این پیام برای همیشه حذف می‌شود و قابل بازگردانی نیست. ادامه می‌دهید؟')">
                                @csrf @method('DELETE')
                                <button type="submit" class="inline-flex items-center gap-2 rounded-lg border border-error/30 px-4 py-2.5 text-sm font-bold text-error hover:bg-error/10"><x-heroicon-o-trash class="h-5 w-5" />حذف دائمی</button>
                            </form>
                        </div>
                    @endif
                </article>
            @endforeach
            <div data-inbox-empty @if ($messages->isNotEmpty()) hidden @endif class="admin-card p-10 text-center text-sm text-slate-500">پیامی با این فیلترها پیدا نشد.</div>
        </div>
        {{ $messages->links() }}
        <div data-inbox-notice role="status" aria-live="polite" hidden class="fixed bottom-4 inset-x-4 z-50 mx-auto max-w-md rounded-lg bg-slate-800 px-4 py-3 text-center text-sm font-bold text-white shadow-lg"></div>
    </section>

    @push('scripts')
        <script>
            (() => {
                const inbox = document.querySelector('[data-telegram-inbox]');
                if (!inbox) return;
                const list = inbox.querySelector('[data-inbox-list]');
                const notice = inbox.querySelector('[data-inbox-notice]');
                let noticeTimer;
                const notify = message => {
                    notice.textContent = message;
                    notice.hidden = false;
                    clearTimeout(noticeTimer);
                    noticeTimer = setTimeout(() => { notice.hidden = true; }, 5000);
                };

                inbox.addEventListener('submit', async event => {
                    const form = event.target;
                    if (event.defaultPrevented || !form.matches('[data-inbox-action]')) return;
                    event.preventDefault();
                    const card = form.closest('[data-inbox-card]');
                    if (!card || card.dataset.busy) return;
                    card.dataset.busy = '1';
                    const buttons = card.querySelectorAll('button[type="submit"]');
                    const data = new FormData(form);
                    buttons.forEach(button => { button.disabled = true; });
                    try {
                        const response = await fetch(form.action, {
                            method: 'POST', body: data, credentials: 'same-origin',
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        });
                        if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) {
                            throw new Error(response.status === 419 ? 'نشست شما منقضی شده است. دوباره وارد پنل شوید.' : 'عملیات انجام نشد. وضعیت پیام را بررسی و دوباره تلاش کنید.');
                        }
                        const result = await response.json();
                        const position = { left: window.scrollX, top: window.scrollY, behavior: 'instant' };
                        card.remove();
                        list.querySelector('[data-inbox-empty]').hidden = !!list.querySelector('[data-inbox-card]');
                        window.scrollTo(position);
                        notify(result.message);
                    } catch (error) {
                        notify(error.message || 'ارتباط با سرور برقرار نشد. دوباره تلاش کنید.');
                    } finally {
                        delete card.dataset.busy;
                        buttons.forEach(button => { button.disabled = false; });
                    }
                });
            })();
        </script>
    @endpush
</x-admin-layout>
