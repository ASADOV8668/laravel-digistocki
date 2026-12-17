<div x-cloak x-show="$store.listingCompare" class="absolute inset-0 pointer-events-none">
    <button type="button"
        @click.stop.prevent="$store.listingCompare.toggle(@js($listingId))"
        :aria-pressed="$store.listingCompare?.ids.includes(@js($listingId)) ? 'true' : 'false'"
        :aria-label="$store.listingCompare?.ids.includes(@js($listingId)) ? 'حذف از مقایسه' : 'افزودن به مقایسه'"
        :disabled="$store.listingCompare?.ids.length >= 3 && !$store.listingCompare.ids.includes(@js($listingId))"
        title="مقایسه"
        class="pointer-events-auto absolute left-1 bottom-2 flex h-8 w-8 items-center justify-center rounded-full border border-slate-200 bg-white/50 shadow-sm transition hover:text-primary focus:outline-none focus:ring-4 focus:ring-primary/20 disabled:opacity-50"
        :class="$store.listingCompare?.ids.includes(@js($listingId)) ? 'text-primary' : 'text-slate-500'">
        <x-heroicon-o-scale class="h-[18px] w-[18px]" />
    </button>
    <a x-show="$store.listingCompare?.ids.length >= 2 && $store.listingCompare.ids.includes(@js($listingId))"
        :href="$store.listingCompare?.url(@js(route('listings.index')))"
        class="pointer-events-auto absolute left-2 right-10 top-2 rounded-md text-center bg-white/95 px-2 py-1 text-xs font-bold text-primary shadow-sm">مشاهدهٔ مقایسه</a>
</div>
