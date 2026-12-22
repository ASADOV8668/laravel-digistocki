<x-app-layout title="فروشگاه‌ها">
    <section class="space-y-5 px-4 pt-0 pb-6">
        <x-public-search-bar action="{{ route('storefront.index') }}" search-input-id="storefront-search"
            :location-preference="$locationPreference" :provinces="$provinces" :popular-cities="$popularCities"
            :sticky="true" :catalog-search="false" :suggestions-endpoint="route('storefront.directory.suggestions')"
            suggestion-mode="store" :smart-search="false" :stacked-location="true" search-placeholder="جستجو در فروشگاه‌ها" />

        {{-- Directory sort controls are temporarily hidden. Backend sorting remains available. --}}

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-2">
            @forelse ($stores as $store)
                <a href="{{ url('/store/' . rawurlencode((string) $store->slug)) }}"
                    class="group rounded-lg border border-slate-200 bg-white p-4 text-center shadow-sm transition hover:-translate-y-1 hover:border-primary/30 hover:shadow-md">
                    @if ($store->logo_path)
                        <img src="{{ asset('storage/' . $store->logo_path) }}" alt="{{ $store->name ?: 'فروشگاه' }}"
                            class="mx-auto h-20 w-20 rounded-full object-cover ring-4 ring-rose-50" loading="lazy"
                            onerror="this.onerror=null;this.style.display='none';this.nextElementSibling?.classList.remove('hidden')">
                        <span class="{{ $store->logo_path ? 'hidden' : '' }} mx-auto flex h-20 w-20 items-center justify-center rounded-full bg-rose-50 text-2xl font-black text-rose-600 ring-4 ring-rose-50">{{ mb_substr($store->name ?: 'فروشگاه', 0, 1) }}</span>
                    @else
                        <span class="mx-auto flex h-20 w-20 items-center justify-center rounded-full bg-rose-50 text-2xl font-black text-rose-600 ring-4 ring-rose-50">{{ mb_substr($store->name ?: 'فروشگاه', 0, 1) }}</span>
                    @endif
                    <h2 class="mt-4 truncate font-black text-slate-900 group-hover:text-rose-600">{{ $store->name ?: 'فروشگاه بدون نام' }}</h2>
                    <p class="mt-1 truncate text-xs text-slate-500">
                        {{ collect([$store->province?->name, $store->city?->name])->filter()->implode('، ') ?: 'موقعیت ثبت نشده' }}
                    </p>
                </a>
            @empty
                <div
                    class="col-span-full rounded-lg border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
                    فروشگاه فعالی در این محدوده پیدا نشد.</div>
            @endforelse
        </div>
        {{ $stores->links() }}
    </section>
</x-app-layout>
