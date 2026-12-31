<x-app-layout title="فروشگاه‌ها">
    <section class="store-directory-page space-y-5 px-4 pt-0 pb-6">
        <x-public-search-bar action="{{ route('storefront.index') }}" search-input-id="storefront-search"
            :location-preference="$locationPreference" :provinces="$provinces" :popular-cities="$popularCities"
            :sticky="true" :catalog-search="false" :suggestions-endpoint="route('storefront.directory.suggestions')"
            suggestion-mode="store" :smart-search="false" :stacked-location="true" search-placeholder="جستجو در فروشگاه‌ها" />

        {{-- Directory sort controls are temporarily hidden. Backend sorting remains available. --}}

        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-2">
            @forelse ($stores as $store)
                <a href="{{ url('/store/' . rawurlencode((string) $store->slug)) }}"
                    class="chat-glass group rounded-3xl p-3 text-center transition duration-300 hover:-translate-y-1 hover:border-primary/35 hover:shadow-xl sm:p-4">
                    @if ($store->logo_path)
                        <img src="{{ asset('storage/' . $store->logo_path) }}" alt="{{ $store->name ?: 'فروشگاه' }}"
                            class="mx-auto h-16 w-16 rounded-full object-cover ring-4 ring-primary/10 sm:h-20 sm:w-20" loading="lazy"
                            onerror="this.onerror=null;this.style.display='none';this.nextElementSibling?.classList.remove('hidden')">
                        <span class="{{ $store->logo_path ? 'hidden' : '' }} mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-primary/10 text-2xl font-black text-primary ring-4 ring-white/50 sm:h-20 sm:w-20">{{ mb_substr($store->name ?: 'فروشگاه', 0, 1) }}</span>
                    @else
                        <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-primary/10 text-2xl font-black text-primary ring-4 ring-white/50 sm:h-20 sm:w-20">{{ mb_substr($store->name ?: 'فروشگاه', 0, 1) }}</span>
                    @endif
                    <h2 class="mt-3 truncate font-black text-slate-900 transition-colors group-hover:text-primary dark:text-slate-100 sm:mt-4">{{ $store->name ?: 'فروشگاه بدون نام' }}</h2>
                    <p class="mt-1 truncate text-xs text-slate-500 dark:text-slate-300">
                        {{ collect([$store->province?->name, $store->city?->name])->filter()->implode('، ') ?: 'موقعیت ثبت نشده' }}
                    </p>
                </a>
            @empty
                <div
                    class="chat-glass col-span-full rounded-3xl p-10 text-center text-sm text-slate-600 dark:text-slate-300">
                    فروشگاه فعالی در این محدوده پیدا نشد.</div>
            @endforelse
        </div>
        @if ($stores->hasPages())
            <div class="chat-glass rounded-2xl p-2">{{ $stores->links() }}</div>
        @endif
    </section>
</x-app-layout>
