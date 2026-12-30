<x-app-layout title="لیست قیمت فروشگاه‌ها">
    <x-slot name="header">
        <div class="mx-auto max-w-4xl">
            <x-public-search-bar
                :action="route('price-lists.index')"
                search-input-id="price-list-search"
                :location-preference="$locationPreference"
                :provinces="$provinces"
                :popular-cities="$popularCities"
                :suggestions-endpoint="route('listings.search.suggestions', ['target' => 'price-lists'])"
                search-scope-label="لیست قیمت"
                :catalog-search="true"
                suggestion-mode="catalog"
                :smart-search="true"
                :stacked-location="true"
                :sticky="true"
                :initial-query="$queryText"
            />
        </div>
    </x-slot>

    <main class="mx-auto min-h-[calc(100dvh-11rem)] max-w-4xl space-y-4 px-3 pb-28 pt-1 sm:px-5">
        <div class="flex items-center justify-between px-1 text-xs text-slate-500 dark:text-slate-400">
            <span>نمای پیام‌های فروشگاه‌ها</span><span>{{ $lists->total() }} لیست تازه</span>
        </div>

        @forelse ($lists as $list)
            @php
                $ageHours = $list->published_at->diffInHours(now('UTC'));
                [$freshLabel, $freshTone] = $ageHours < 3 ? ['تازه', 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'] : ($ageHours < 12 ? ['اخیراً منتشرشده', 'bg-sky-500/10 text-sky-700 dark:text-sky-300'] : ['قدیمی‌تر از ۱۲ ساعت', 'bg-amber-500/10 text-amber-800 dark:text-amber-300']);
            @endphp
            <article x-data="{ expanded: false }" class="chat-glass overflow-hidden rounded-[1.7rem]">
                <header class="relative flex flex-wrap items-center gap-3 border-b border-white/40 px-4 py-3 pe-14 dark:border-white/10">
                    @if ($list->store->logo_path)
                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($list->store->logo_path) }}" alt="" class="h-11 w-11 rounded-2xl object-cover">
                    @else
                        <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-primary/10 text-primary"><x-heroicon-o-building-storefront class="h-6 w-6" /></span>
                    @endif
                    <div class="min-w-0 flex-1"><a href="{{ route('storefront.show', $list->store) }}" class="font-black hover:text-primary">{{ $list->store->name }}</a><span class="ms-1 inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-700 dark:text-emerald-300"><x-heroicon-o-check-badge class="h-3.5 w-3.5" />تأییدشده</span>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ $list->store->city?->name ?? 'شهر ثبت نشده' }} · {{ $list->published_at->setTimezone('Asia/Tehran')->format('Y/m/d · H:i') }} · {{ $list->published_at->locale('fa')->diffForHumans() }}</p></div>
                    <span class="rounded-full px-3 py-1 text-xs font-bold {{ $freshTone }}">{{ $freshLabel }}</span>
                    <button type="button" @click="expanded = !expanded" :aria-expanded="expanded.toString()"
                        :aria-label="expanded ? 'بستن ردیف‌های لیست قیمت' : 'نمایش همه ردیف‌های لیست قیمت'"
                        class="absolute left-3 top-1/2 inline-flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full border border-white/70 bg-white/60 text-slate-700 shadow-sm transition hover:bg-white dark:border-white/10 dark:bg-slate-900/50 dark:text-slate-100"
                        aria-label="نمایش همه ردیف‌های لیست قیمت">
                        <x-heroicon-o-chevron-down class="h-5 w-5 transition-transform" x-bind:class="{ 'rotate-180': expanded }" />
                    </button>
                </header>
                <div class="space-y-3 px-4 py-4">
                    <h2 class="text-base font-black">{{ $list->title }}</h2>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($list->items as $item)
                            <div x-cloak x-show="expanded || {{ $loop->index < 2 ? 'true' : 'false' }}" x-transition.opacity
                                class="rounded-2xl border border-white/60 bg-white/45 p-3 dark:border-white/10 dark:bg-slate-950/25">
                                <p class="font-bold">{{ $item->model_name }} @if($item->storage) · {{ $item->storage }} @endif</p>
                                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ collect([$item->color, $item->ram ? 'RAM '.$item->ram : null, $item->battery_health ? 'باتری '.$item->battery_health.'٪' : null, $item->condition === 'used' ? 'استوک' : ($item->condition === 'new' ? 'نو' : null)])->filter()->join(' · ') }}</p>
                                <p class="mt-2 font-black text-primary">{{ $item->price_toman ? \App\Support\PersianNumber::digits(number_format($item->price_toman)).' تومان' : 'قیمت اعلام نشده' }}</p>
                            </div>
                        @endforeach
                    </div>
                    @if ($list->items->count() > 2)
                        <p x-show="!expanded" class="text-xs text-slate-500">{{ \App\Support\PersianNumber::digits($list->items->count() - 2) }} ردیف دیگر · برای مشاهده فلش را بزنید</p>
                    @endif
                </div>
                <footer class="flex flex-wrap gap-2 border-t border-white/40 px-4 py-3 text-sm dark:border-white/10">
                    <a href="{{ route('price-lists.show', $list) }}" class="rounded-xl bg-primary px-4 py-2 font-bold text-white">مشاهده کامل لیست</a>
                    <a href="{{ route('storefront.show', $list->store) }}" class="rounded-xl border border-slate-300/70 px-4 py-2 font-bold">مشاهده فروشگاه</a>
                    <button type="button" class="rounded-xl border border-slate-300/70 px-4 py-2 font-bold" data-share-url="{{ route('price-lists.show', $list) }}">اشتراک‌گذاری</button>
                </footer>
            </article>
        @empty
            <div class="chat-glass rounded-3xl px-5 py-12 text-center"><x-heroicon-o-magnifying-glass class="mx-auto h-10 w-10 text-slate-400" /><h2 class="mt-3 font-black">لیست تازه‌ای پیدا نشد</h2><p class="mt-1 text-sm text-slate-500">شهر یا عبارت جست‌وجو را تغییر دهید.</p></div>
        @endforelse
        <div>{{ $lists->links() }}</div>
    </main>
    <script>
        document.querySelectorAll('[data-share-url]').forEach((button) => button.addEventListener('click', async () => {
            const url = button.dataset.shareUrl;
            try { if (navigator.share) await navigator.share({ title: 'لیست قیمت دیجی استوکی', url }); else { await navigator.clipboard.writeText(url); button.textContent = 'پیوند کپی شد'; } }
            catch (error) { if (error?.name !== 'AbortError') button.textContent = url; }
        }));
    </script>
</x-app-layout>
