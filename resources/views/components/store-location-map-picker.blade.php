@props(['store' => null, 'editable' => true, 'adminForm' => false])

@php
    $initialLatitude = old('latitude', $store?->latitude);
    $initialLongitude = old('longitude', $store?->longitude);
    $mapConfig = [
        'editable' => $editable,
        'latitude' => $initialLatitude,
        'longitude' => $initialLongitude,
        'boundaryUrl' => asset('data/iran-country-boundary.geojson'),
        'tileUrl' => config('maps.tile_url'),
        'reverseUrl' => route('locations.reverse'),
    ];
@endphp

<section x-data="storeLocationMap(@js($mapConfig))" class="min-w-0 rounded-2xl border border-slate-200 bg-white/80 p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
    @if ($editable)
        <input type="hidden" name="latitude" x-model="latitude">
        <input type="hidden" name="longitude" x-model="longitude">
        <input type="hidden" name="remove_location" :value="removeLocation ? '1' : '0'">
    @endif

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <p class="text-sm font-black text-neutral dark:text-white">موقعیت روی نقشه</p>
            <p x-show="hasLocation" x-cloak class="mt-1 text-xs text-emerald-700 dark:text-emerald-300">موقعیت فروشگاه ثبت شده است.</p>
            <p x-show="!hasLocation" x-cloak class="mt-1 text-xs text-slate-500 dark:text-slate-400">انتخاب روی نقشه اختیاری است و آدرس دستی را تغییر نمی‌دهد.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" @click="open()" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-primary px-4 py-2 text-sm font-bold text-white shadow-sm transition hover:bg-primary-600 focus:outline-none focus:ring-2 focus:ring-primary/40">
                {{ $editable ? 'انتخاب موقعیت روی نقشه' : 'مشاهده روی نقشه' }}
            </button>
            @if ($editable)
                <button type="button" x-show="hasLocation" x-cloak @click="clear()" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-600 transition hover:border-error/30 hover:text-error dark:border-slate-700 dark:text-slate-300">حذف موقعیت</button>
            @endif
        </div>
    </div>
    @if ($editable)
        @error('latitude')<p class="mt-2 text-xs font-bold text-error" role="alert">{{ $message }}</p>@enderror
        @error('longitude')<p class="mt-2 text-xs font-bold text-error" role="alert">{{ $message }}</p>@enderror
        <p x-show="locationResolutionMessage" x-cloak x-text="locationResolutionMessage" role="status" class="mt-2 rounded-xl bg-slate-50 px-3 py-2 text-xs leading-6 text-slate-600 dark:bg-slate-800 dark:text-slate-300"></p>
    @endif

    <dialog x-ref="dialog" @cancel.prevent="cancel()" @close="dialogOpen = false" class="store-location-map-dialog fixed inset-0 m-auto max-h-[92dvh] w-[min(100vw-1rem,56rem)] max-w-none overflow-hidden rounded-2xl border border-slate-200 bg-white p-0 text-neutral shadow-2xl backdrop:bg-slate-950/60 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
        <div class="flex max-h-[92dvh] min-h-0 flex-col">
            <header class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 dark:border-slate-700">
                <h2 class="text-base font-black">{{ $editable ? 'انتخاب موقعیت فروشگاه' : 'موقعیت فروشگاه روی نقشه' }}</h2>
                <button type="button" @click="cancel()" aria-label="بستن نقشه" class="inline-flex h-10 w-10 items-center justify-center rounded-full border border-slate-200 text-slate-500 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"><span aria-hidden="true" class="text-xl">×</span></button>
            </header>
            <div class="min-h-0 flex-1 overflow-y-auto p-3 sm:p-4">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    @if ($editable)
                        <button type="button" @click="locate()" :disabled="locating" class="min-h-10 rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold text-neutral disabled:opacity-60 dark:border-slate-700 dark:text-white">
                            <span x-text="locating ? 'در حال دریافت موقعیت…' : 'موقعیت فعلی من'"></span>
                        </button>
                    @else
                        <span class="text-xs text-slate-500">نشانگر محل فروشگاه</span>
                    @endif
                    <span class="text-[11px] text-slate-500" dir="ltr" x-show="pendingLatitude !== null && pendingLongitude !== null" x-text="coordinateLabel"></span>
                </div>
                <div x-ref="map" class="store-location-map-canvas relative z-0 h-[min(52dvh,26rem)] min-h-64 w-full overflow-hidden rounded-xl border border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-800" aria-label="نقشه ایران"></div>
                <p x-show="message" x-cloak x-text="message" role="status" class="mt-3 rounded-xl bg-slate-50 px-3 py-2 text-xs leading-6 text-slate-700 dark:bg-slate-800 dark:text-slate-200"></p>
                <p x-show="boundaryError" x-cloak x-text="boundaryError" role="alert" class="mt-3 rounded-xl bg-error/10 px-3 py-2 text-xs leading-6 text-error"></p>
                <p x-show="tileError" x-cloak x-text="tileError" role="status" class="mt-2 text-xs leading-5 text-slate-500"></p>
                <p class="mt-2 text-[11px] text-slate-500">نقشه © OpenStreetMap contributors</p>
            </div>
            <footer class="flex shrink-0 flex-col-reverse gap-2 border-t border-slate-200 bg-white p-3 sm:flex-row sm:justify-end dark:border-slate-700 dark:bg-slate-900">
                <button type="button" @click="cancel()" class="min-h-11 rounded-xl border border-slate-200 px-5 text-sm font-bold dark:border-slate-700">{{ $editable ? 'انصراف' : 'بستن' }}</button>
                @if ($editable)
                    <button type="button" @click="confirm()" :disabled="!pendingValid || resolvingLocation" class="min-h-11 rounded-xl bg-primary px-5 text-sm font-black text-white disabled:cursor-not-allowed disabled:opacity-50" x-text="resolvingLocation ? 'در حال تکمیل استان و شهر…' : 'تأیید موقعیت'"></button>
                @endif
            </footer>
        </div>
    </dialog>
</section>
