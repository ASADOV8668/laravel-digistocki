<x-app-layout title="فروشگاه‌ها">
    <x-slot name="header">
        <div class="flex items-center gap-3"><span
                class="flex h-11 w-11 items-center justify-center rounded-lg bg-primary-50 text-primary"><x-heroicon-o-building-storefront
                    class="h-6 w-6" /></span>
            <div>
                <p class="text-xs font-bold text-primary">فروشندگان دیجی استوکی</p>
                <h1 class="mt-1 text-xl font-black text-neutral">فروشگاه‌ها</h1>
            </div>
        </div>
    </x-slot>
    <section class="space-y-5 px-4 py-6">
        <x-public-search-bar action="{{ route('storefront.index') }}" search-input-id="storefront-search"
            :location-preference="$locationPreference" :provinces="$provinces" :popular-cities="$popularCities" />

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-2">
            @forelse ($stores as $store)
                <a href="{{ route('storefront.show', $store) }}"
                    class="group rounded-lg border border-slate-200 bg-white p-4 text-center shadow-sm transition hover:-translate-y-1 hover:border-primary/30 hover:shadow-md">
                    @if ($store->logo_path)
                        <img src="{{ asset('storage/' . $store->logo_path) }}" alt="{{ $store->name }}"
                        class="mx-auto h-20 w-20 rounded-full object-cover ring-4 ring-primary-50">@else<span
                            class="mx-auto flex h-20 w-20 items-center justify-center rounded-full bg-primary-50 text-2xl font-black text-primary ring-4 ring-primary-50">{{ mb_substr($store->name, 0, 1) }}</span>
                    @endif
                    <h2 class="mt-4 truncate font-black text-neutral group-hover:text-primary">{{ $store->name }}</h2>
                    <p class="mt-1 truncate text-xs text-slate-400">
                        {{ collect([$store->province?->name, $store->city?->name])->filter()->implode('، ') ?:'موقعیت ثبت نشده' }}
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
