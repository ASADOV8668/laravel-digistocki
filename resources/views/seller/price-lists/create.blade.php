<x-app-layout title="انتشار لیست قیمت">
    <x-slot name="header"><div class="flex items-center gap-3"><span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-primary/10 text-primary"><x-heroicon-o-queue-list class="h-6 w-6" /></span><div><h1 class="text-xl font-black">انتشار لیست قیمت</h1><p class="mt-1 text-xs text-slate-500">فروشگاه {{ $store->name }} · {{ $store->city?->name ?? 'شهر ثبت نشده' }}</p></div></div></x-slot>

    <main class="mx-auto max-w-5xl space-y-5 px-3 pb-28 pt-4 sm:px-5">
        @if (session('status'))<div class="rounded-2xl bg-emerald-100 p-3 text-sm font-bold text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-200">{{ session('status') }}</div>@endif
        @if ($errors->any())<div role="alert" class="rounded-2xl border border-red-300 bg-red-50 p-4 text-sm font-bold text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200">{{ $errors->first() }}</div>@endif

        <section class="chat-glass grid gap-3 rounded-3xl p-4 sm:grid-cols-[1fr_auto] sm:items-center">
            <div><h2 class="font-black">چه کاری می‌خواهید انجام دهید؟</h2><p class="mt-1 text-sm text-slate-600 dark:text-slate-300">انتشار لیست قیمت مستقل از ثبت آگهی است و هیچ آگهی جدیدی خودکار نمی‌سازد.</p></div>
            <a href="{{ route('listings.import.create') }}" class="rounded-2xl border border-primary/30 px-4 py-3 text-center text-sm font-black text-primary">رفتن به ایمپورت آگهی</a>
        </section>

        <section class="chat-glass rounded-3xl p-4 sm:p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div><h2 class="font-black">سهمیه انتشار در ۲۴ ساعت اخیر</h2><p class="mt-1 text-xs text-slate-500">{{ $quotaSnapshot['used'] }} از {{ $quotaSnapshot['limit'] }} استفاده شده · {{ $quotaSnapshot['remaining'] }} باقی‌مانده</p></div>
                <div class="h-2.5 w-36 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700"><div class="h-full rounded-full bg-primary" style="width: {{ min(100, (int) round($quotaSnapshot['used'] / max(1, $quotaSnapshot['limit']) * 100)) }}%"></div></div>
            </div>
            @if ($quotaSnapshot['remaining'] === 0 && $quotaSnapshot['next_release_at'])<p class="mt-3 text-xs font-bold text-amber-700 dark:text-amber-300">سهمیه کامل است. آزادشدن سهمیه بعدی: {{ $quotaSnapshot['next_release_at']->setTimezone('Asia/Tehran')->format('Y/m/d · H:i') }}</p>@endif
        </section>

        @if ($preview)
            <section class="space-y-4">
                <div class="chat-glass rounded-3xl p-4"><h2 class="font-black">پیش‌نمایش قابل ویرایش</h2><p class="mt-1 text-sm text-slate-500">مدل‌های پیشنهادی از کاتالوگ انتخاب می‌شوند. قیمت‌ها به تومان ذخیره می‌شوند.</p></div>
                <form method="POST" action="{{ route('seller.price-lists.publish') }}" class="space-y-4" data-price-list-publish>
                    @csrf
                    <input type="hidden" name="preview_token" value="{{ $token }}">
                    <input type="hidden" name="request_key" value="{{ $preview['request_key'] }}">
                    <label class="chat-glass block rounded-3xl p-4 text-sm font-black">عنوان لیست<input name="title" value="{{ old('title', $preview['title']) }}" required maxlength="160" class="mt-2 w-full rounded-2xl border-white/60 bg-white/70 text-sm dark:border-slate-700 dark:bg-slate-900/70"></label>
                    @foreach ($preview['items'] as $index => $item)
                        @php
                            $candidates = collect($item['model_candidates'] ?? []);
                            $knownOptions = $candidates->mapWithKeys(fn ($candidate) => [(int) ($candidate['phone_model_id'] ?? 0) => $candidate['name'] ?? $candidate['model_name'] ?? 'مدل پیشنهادی'])->filter(fn ($name, $id) => $id > 0);
                            if (! empty($item['phone_model_id'])) $knownOptions->put((int) $item['phone_model_id'], $item['model_name']);
                            $statusLabel = ! empty($item['phone_model_id']) ? 'تشخیص‌شده' : ($knownOptions->isNotEmpty() ? 'نیازمند بررسی' : 'تشخیص ناموفق');
                        @endphp
                        <article class="chat-glass space-y-3 rounded-3xl p-4" data-price-list-row>
                            <header class="flex items-center justify-between gap-2"><div class="flex items-center gap-2"><span class="flex h-8 w-8 items-center justify-center rounded-xl bg-primary/10 text-sm font-black text-primary">{{ $index + 1 }}</span><span class="text-sm font-black">ردیف محصول</span></div><span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold dark:bg-slate-800">{{ $statusLabel }}</span></header>
                            <input type="hidden" name="rows[{{ $index }}][enabled]" value="0">
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="rows[{{ $index }}][enabled]" value="1" checked class="rounded border-slate-300 text-primary"> نگه‌داشتن این ردیف در لیست</label>
                            <label class="block text-xs font-bold">مدل کاتالوگ
                                <select name="rows[{{ $index }}][model_id]" required class="mt-1 w-full rounded-xl border-slate-300 bg-white/70 text-sm dark:border-slate-700 dark:bg-slate-900">
                                    <option value="">انتخاب مدل معتبر</option>
                                    @foreach ($knownOptions as $modelId => $modelName)<option value="{{ $modelId }}" @selected((int) ($item['phone_model_id'] ?? 0) === (int) $modelId)>{{ $modelName }}</option>@endforeach
                                </select>
                            </label>
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                <label class="text-xs font-bold">رنگ<input name="rows[{{ $index }}][color]" value="{{ $item['color_value'] ?? '' }}" maxlength="100" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"></label>
                                <label class="text-xs font-bold">حافظه<input name="rows[{{ $index }}][storage]" value="{{ $item['storage_value'] ?? '' }}" maxlength="32" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"></label>
                                <label class="text-xs font-bold">RAM<input name="rows[{{ $index }}][ram]" value="{{ $item['ram_value'] ?? '' }}" maxlength="32" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"></label>
                                <label class="text-xs font-bold">سلامت باتری<input type="number" min="0" max="100" name="rows[{{ $index }}][battery_health]" value="{{ $item['battery_value'] ?? '' }}" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"></label>
                            </div>
                            <div class="grid gap-2 sm:grid-cols-3">
                                <label class="text-xs font-bold">وضعیت کالا<select name="rows[{{ $index }}][condition]" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"><option value="unknown">مشخص نشده</option><option value="new">نو</option><option value="used">استوک</option></select></label>
                                <label class="text-xs font-bold">مبلغ به تومان<input type="number" inputmode="numeric" min="0" max="999999999999" name="rows[{{ $index }}][price_toman]" value="{{ $item['price_toman'] ?? '' }}" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"></label>
                                <label class="text-xs font-bold">موجودی<select name="rows[{{ $index }}][availability]" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"><option value="unknown">اعلام نشده</option><option value="available">موجود</option><option value="unavailable">ناموجود</option></select></label>
                            </div>
                            @if ($item['price_confirmation_required'] ?? false)<label class="flex items-start gap-2 rounded-2xl bg-amber-100/70 p-3 text-xs font-bold leading-6 text-amber-900 dark:bg-amber-900/20 dark:text-amber-200"><input type="checkbox" name="rows[{{ $index }}][price_confirmed]" value="1" class="mt-1 rounded border-amber-500 text-primary"> واحد در متن مشخص نبود. مبلغ نمایش‌داده‌شده را به تومان بررسی و تأیید می‌کنم.</label>@else<input type="hidden" name="rows[{{ $index }}][price_confirmed]" value="1">@endif
                            <label class="block text-xs font-bold">توضیحات<input name="rows[{{ $index }}][description]" value="{{ $item['description'] ?? '' }}" maxlength="1000" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"></label>
                            <details class="rounded-xl bg-white/35 px-3 py-2 text-xs dark:bg-slate-950/20"><summary class="cursor-pointer font-bold">مشاهده متن تشخیص‌داده‌شده</summary><pre dir="auto" class="mt-2 whitespace-pre-wrap font-sans leading-6">{{ $item['raw'] ?? '' }}</pre></details>
                        </article>
                    @endforeach
                    <div id="manual-price-list-rows" class="space-y-4"></div>
                    <button type="button" id="add-manual-price-list-row" class="w-full rounded-2xl border border-dashed border-primary/50 px-5 py-3 text-sm font-black text-primary">افزودن دستی محصول از کاتالوگ</button>
                    <button @disabled($quotaSnapshot['remaining'] === 0) class="w-full rounded-2xl bg-primary px-5 py-3 font-black text-white disabled:cursor-not-allowed disabled:opacity-50">انتشار لیست قیمت</button>
                </form>
            </section>
        @else
            <section class="chat-glass rounded-3xl p-4 sm:p-5">
                <h2 class="font-black">متن لیست را وارد کنید</h2>
                <form method="POST" action="{{ route('seller.price-lists.analyze') }}" class="mt-4 space-y-3" data-price-list-analyze>
                    @csrf<input type="hidden" name="store_id" value="{{ $store->id }}">
                    <input name="title" value="{{ old('title') }}" maxlength="160" placeholder="عنوان اختیاری، مثلاً لیست قیمت امروز" class="w-full rounded-2xl border-white/60 bg-white/70 text-sm dark:border-slate-700 dark:bg-slate-900/70">
                    <textarea id="price-list-text" name="text" rows="12" maxlength="{{ config('price_lists.max_text_length', 40000) }}" required dir="auto" placeholder="متن لیست موجودی فروشگاه را اینجا جای‌گذاری کنید..." class="w-full rounded-2xl border-white/60 bg-white/70 text-sm leading-7 dark:border-slate-700 dark:bg-slate-900/70">{{ old('text') }}</textarea>
                    <div class="flex flex-wrap justify-between gap-2"><span id="price-list-char-count" class="self-center text-xs text-slate-500">۰ نویسه</span><div class="flex flex-wrap gap-2"><button type="button" data-paste-price-list class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-bold">جایگذاری متن</button><button type="button" data-clear-price-list class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-bold">پاک‌کردن</button><button class="rounded-xl bg-primary px-5 py-2 text-sm font-black text-white">تحلیل و پیش‌نمایش</button></div></div>
                </form>
            </section>
        @endif

        <section class="chat-glass rounded-3xl p-4"><h2 class="font-black">تاریخچه لیست‌های فروشگاه</h2><div class="mt-3 divide-y divide-slate-200/50 dark:divide-slate-700/60">
            @forelse($history as $list)
                <div class="flex flex-wrap items-center justify-between gap-2 py-3"><div><a href="{{ $list->status === 'published' ? route('price-lists.show', $list) : '#' }}" class="text-sm font-bold {{ $list->status === 'published' ? 'hover:text-primary' : 'text-slate-500' }}">{{ $list->title }}</a><p class="mt-1 text-xs text-slate-500">{{ $list->published_at->setTimezone('Asia/Tehran')->format('Y/m/d · H:i') }} · {{ $list->status === 'published' ? 'نمایش عمومی' : 'پنهان' }}</p></div>
                    @if($list->status === 'published')<form method="POST" action="{{ route('seller.price-lists.hide', $list) }}" onsubmit="return confirm('این لیست از نمایش عمومی پنهان شود؟ سهمیه آن برنمی‌گردد.')">@csrf @method('PATCH')<button class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-bold">پنهان‌کردن</button></form>@endif
                </div>
            @empty<p class="py-4 text-sm text-slate-500">هنوز لیستی منتشر نکرده‌اید.</p>@endforelse
        </div></section>
    </main>
    <script>
        (() => {
            const manualRows = document.getElementById('manual-price-list-rows');
            const addManual = document.getElementById('add-manual-price-list-row');
            let nextIndex = {{ count($preview['items'] ?? []) }};
            addManual?.addEventListener('click', () => {
                const index = nextIndex++;
                const card = document.createElement('article');
                card.className = 'chat-glass space-y-3 rounded-3xl p-4';
                card.dataset.priceListRow = '';
                card.innerHTML = `<input type="hidden" name="rows[${index}][manual]" value="1"><input type="hidden" name="rows[${index}][enabled]" value="1"><header class="flex items-center justify-between"><span class="font-black">محصول دستی</span><button type="button" class="rounded-lg border px-3 py-1 text-xs" data-remove-manual>حذف ردیف</button></header><label class="block text-xs font-bold">مدل کاتالوگ<select required name="rows[${index}][model_id]" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"><option value="">انتخاب مدل</option>@foreach ($catalogModels as $model)<option value="{{ $model->id }}">{{ addslashes(($model->brand?->name_en ?: $model->brand?->name).' · '.($model->name_en ?: $model->name_fa ?: $model->name)) }}</option>@endforeach</select></label><div class="grid grid-cols-2 gap-2 sm:grid-cols-4"><label class="text-xs font-bold">رنگ<input name="rows[${index}][color]" maxlength="100" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"></label><label class="text-xs font-bold">حافظه<input name="rows[${index}][storage]" maxlength="32" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"></label><label class="text-xs font-bold">RAM<input name="rows[${index}][ram]" maxlength="32" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"></label><label class="text-xs font-bold">باتری<input type="number" min="0" max="100" name="rows[${index}][battery_health]" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"></label></div><div class="grid gap-2 sm:grid-cols-3"><label class="text-xs font-bold">وضعیت<select name="rows[${index}][condition]" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"><option value="unknown">مشخص نشده</option><option value="new">نو</option><option value="used">استوک</option></select></label><label class="text-xs font-bold">قیمت به تومان<input type="number" required min="1" max="999999999999" name="rows[${index}][price_toman]" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"></label><label class="text-xs font-bold">موجودی<select name="rows[${index}][availability]" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"><option value="unknown">اعلام نشده</option><option value="available">موجود</option><option value="unavailable">ناموجود</option></select></label></div><label class="block text-xs font-bold">توضیحات<input name="rows[${index}][description]" maxlength="1000" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"></label>`;
                card.querySelector('[data-remove-manual]').addEventListener('click', () => card.remove());
                manualRows.append(card);
            });
            const text = document.getElementById('price-list-text');
            const count = document.getElementById('price-list-char-count');
            const update = () => { if (text && count) count.textContent = new Intl.NumberFormat('fa-IR').format(text.value.length) + ' نویسه'; };
            text?.addEventListener('input', update); update();
            document.querySelector('[data-paste-price-list]')?.addEventListener('click', async () => { try { text.value = await navigator.clipboard.readText(); text.dispatchEvent(new Event('input')); } catch { text.focus(); } });
            document.querySelector('[data-clear-price-list]')?.addEventListener('click', () => { text.value = ''; text.dispatchEvent(new Event('input')); text.focus(); });
            document.querySelector('[data-price-list-analyze]')?.addEventListener('submit', (event) => { if (!text.value.trim()) { event.preventDefault(); text.focus(); return; } const button = event.currentTarget.querySelector('button[type="submit"], button:not([type])'); if (button) { button.disabled = true; button.textContent = 'در حال تحلیل…'; } });
            document.querySelector('[data-price-list-publish]')?.addEventListener('submit', (event) => { const button = event.currentTarget.querySelector('button[type="submit"], button:not([type])'); if (button) { button.disabled = true; button.textContent = 'در حال انتشار…'; } });
        })();
    </script>
</x-app-layout>
