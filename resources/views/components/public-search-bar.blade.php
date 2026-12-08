@props([
    'action',
    'locationPreference' => [],
    'provinces' => collect(),
    'popularCities' => collect(),
    'suggestionsEndpoint' => null,
    'searchInputId' => 'public-search',
    'sticky' => false,
    'catalogSearch' => true,
    'searchPlaceholder' => '',
    'suggestionMode' => 'catalog',
    'smartSearch' => true,
])

<div x-data="homeSearch(@js(url('/locations/provinces')), @js($suggestionsEndpoint ?: route('listings.search.suggestions')), @js(url('/listings/models')), @js($locationPreference), @js($provinces->map(fn ($province) => ['id' => $province->id, 'name' => $province->name])->values()), @js($popularCities->map(fn ($city) => ['id' => $city->id, 'name' => $city->name, 'province_id' => $city->province_id, 'province_name' => $city->province?->name])->values()), @js($catalogSearch), @js($suggestionMode), @js($smartSearch))" @keydown.escape.window="closeLocationPicker()" @class([
    'home-search-shell relative z-30 -mx-4 border-y border-slate-200 bg-slate-50/95 p-2 shadow-sm backdrop-blur dark:border-slate-700 dark:bg-slate-950/95 lg:mx-0 lg:rounded-xl lg:border lg:bg-slate-50/95 lg:shadow-sm lg:dark:bg-slate-900/95',
    'sticky top-0 lg:static lg:z-auto' => $sticky,
])>
    <form method="GET" action="{{ $action }}">
        <input type="hidden" name="province_id" x-model="provinceId">
        <input type="hidden" name="city_id" x-model="cityId">
        <input type="hidden" name="q" x-model="searchQuery">
        <template x-for="cityIdValue in cityIds" :key="'shared-hidden-city-' + cityIdValue"><input type="hidden" name="city_ids[]" :value="cityIdValue"></template>
        <template x-for="attribute in quickAttributes()" :key="`shared-hidden-attribute-${attribute.id}`"><input type="hidden" :name="`filters[${attribute.id}]`" x-model="filters[attribute.id]"></template>
        <div class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-2 sm:gap-3">
            <div class="relative min-w-0 rounded-full border border-slate-200 bg-white shadow-sm transition focus-within:border-primary/40 focus-within:ring-2 focus-within:ring-primary/10 dark:border-slate-700 dark:bg-slate-900" @click.outside="open = false">
                <label for="{{ $searchInputId }}" class="sr-only">جستجو</label>
                <button type="submit" aria-label="جستجو" class="absolute right-1 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full text-primary hover:bg-primary-50 focus-visible:ring-2 focus-visible:ring-primary dark:hover:bg-primary/10">
                    <x-heroicon-o-magnifying-glass class="h-5 w-5" />
                </button>
                <div class="pointer-events-none absolute inset-y-0 right-14 flex items-center gap-1 text-right" x-show="!query" x-cloak>
                    @if ($catalogSearch)
                        <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500">جستجو در</span><span class="text-xs font-black text-primary">دیجی استوکی</span>
                    @else
                        <span class="text-xs font-bold text-slate-400 dark:text-slate-500">{{ $searchPlaceholder }}</span>
                    @endif
                </div>
                <input id="{{ $searchInputId }}" x-model="query" @input="search()" @focus="query.length >= 2 && (open = true)" @keydown.escape="open = false" type="search" autocomplete="off" placeholder="{{ $searchPlaceholder }}" :readonly="catalogSearch && Boolean(selectedModelId)" class="public-input h-10 w-full rounded-full border-0 bg-transparent pr-14 pl-9 shadow-none dark:bg-transparent">
                @if ($catalogSearch)
                    <button x-show="selectedModelId" x-cloak type="button" @click="resetModelSelection" aria-label="پاک کردن انتخاب مدل" class="absolute left-2 top-1/2 -translate-y-1/2 rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-primary"><x-heroicon-o-x-mark class="h-4 w-4" /></button>
                    <input type="hidden" name="brand_id" x-model="selectedBrandId"><input type="hidden" name="phone_model_id" x-model="selectedModelId">
                @endif
                @if ($catalogSearch)
                    <div x-show="open && !selectedModelId" x-cloak class="absolute inset-x-0 top-full z-30 mt-2 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white p-2 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                    <div x-show="loading" class="px-3 py-3 text-xs text-slate-500">در حال جستجو...</div>
                    <template x-if="!loading && suggestions.brands.length"><div><p class="px-3 pb-1 pt-2 text-[11px] font-bold text-slate-400">برندها</p><template x-for="brand in suggestions.brands" :key="'shared-brand-' + brand.id"><div class="flex items-center gap-1 rounded-lg px-2 py-1 hover:bg-primary-50 dark:hover:bg-primary/10"><button type="button" @click="completeCatalogSearch(brand)" class="min-w-0 flex-1 truncate py-2 text-right text-sm font-bold text-neutral dark:text-white"><span x-text="brand.label"></span><span x-show="brand.secondary" x-text="` · ${brand.secondary}`" class="mr-1 text-xs font-medium text-slate-400"></span></button><button type="button" @click.stop.prevent="completeCatalogSuggestion(brand)" aria-label="ادامه با پیشنهاد برند" class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button></div></template></div></template>
                    <template x-if="!loading && suggestions.models.length"><div><p class="px-3 pb-1 pt-2 text-[11px] font-bold text-slate-400">مدل‌ها</p><template x-for="model in suggestions.models" :key="'shared-model-' + model.id"><div class="flex items-center gap-1 rounded-lg px-2 py-1 hover:bg-primary-50 dark:hover:bg-primary/10"><button type="button" @click="completeCatalogSearch(model)" class="min-w-0 flex-1 truncate py-2 text-right text-sm font-bold text-neutral dark:text-white"><span x-text="model.label"></span><span x-show="model.brand" x-text="` · ${model.brand}`" class="mr-1 text-xs font-medium text-slate-400"></span><span x-show="model.secondary" x-text="` · ${model.secondary}`" class="mr-1 text-xs font-medium text-slate-400"></span></button><button type="button" @click.stop.prevent="completeCatalogSuggestion(model)" aria-label="ادامه با پیشنهاد مدل" class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button></div></template></div></template>
                    <div x-show="!loading && !suggestions.brands.length && !suggestions.models.length" class="px-3 py-3 text-xs text-slate-500">موردی پیدا نشد.</div>
                    </div>
                    @if ($smartSearch)
                        <div x-show="open && selectedModelId" x-cloak class="absolute inset-x-0 top-full z-30 mt-2 rounded-xl border border-slate-200 bg-white p-3 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                            <div x-show="attributesLoading" class="px-2 py-2 text-xs text-slate-500">در حال بارگذاری ویژگی‌های موجود...</div>
                            <template x-if="!attributesLoading && currentQuickAttribute()">
                                <div>
                                    <p class="px-2 pb-2 text-[11px] font-black text-slate-400"><span x-text="currentQuickAttribute().name"></span> را انتخاب کنید</p>
                                    <div class="flex flex-wrap gap-2">
                                        <button type="button" @click="completeCatalogAttribute(currentQuickAttribute(), '')" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-bold text-neutral hover:border-primary hover:bg-primary-50">همه موارد</button>
                                        <template x-for="option in quickOptionsForAttribute(currentQuickAttribute())" :key="`shared-quick-${currentQuickAttribute().id}-${option}`">
                                            <div class="inline-flex items-center rounded-lg border border-slate-200 hover:border-primary hover:bg-primary-50">
                                                <button type="button" @click="completeCatalogAttribute(currentQuickAttribute(), option)" class="inline-flex items-center gap-1.5 rounded-r-lg px-3 py-2 text-xs font-bold text-neutral">
                                                    <span x-show="currentQuickAttribute().slug === 'color'" class="h-3.5 w-3.5 rounded-full border border-slate-300" :style="`background-color: ${window.listingColorHex?.[option] || '#94a3b8'}`"></span>
                                                    <span x-text="quickOptionLabel(currentQuickAttribute(), option)"></span>
                                                    <span x-show="currentQuickAttribute().unit" class="text-[10px] text-slate-400" x-text="currentQuickAttribute().unit"></span>
                                                </button>
                                                <button type="button" @click.stop.prevent="completeCatalogSuggestion({ type: 'attribute', attribute: currentQuickAttribute(), value: option })" aria-label="ادامه با این ویژگی" class="rounded-l-lg px-2 py-2 text-base leading-none text-primary hover:bg-primary-100">↗</button>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </template>
                            <button x-show="quickStep === 'done'" type="button" @click="quickStageIndex = 0; syncQuickStage(); open = true" class="w-full rounded-lg bg-primary-50 px-3 py-2 text-xs font-bold text-primary">تغییر مراحل انتخاب</button>
                        </div>
                    @endif
                @elseif ($suggestionMode === 'store')
                    <div x-show="open" x-cloak class="absolute inset-x-0 top-full z-30 mt-2 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white p-2 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                        <div x-show="loading" class="px-3 py-3 text-xs text-slate-500">در حال جستجو...</div>
                        <template x-if="!loading && suggestions.items.length">
                            <div class="space-y-1">
                                <template x-for="suggestion in suggestions.items" :key="`store-suggestion-${suggestion.id}`">
                                    <div class="flex items-center gap-1 rounded-lg px-2 py-1 text-right hover:bg-primary-50 dark:hover:bg-primary/10">
                                        <button type="button" @click="selectSuggestion(suggestion)" class="min-w-0 flex-1 truncate py-2 text-right text-sm font-bold text-neutral dark:text-white">
                                            <span x-text="suggestion.label"></span>
                                            <span x-show="suggestion.secondary" x-text="` · ${suggestion.secondary}`" class="mr-1 text-xs font-medium text-slate-400"></span>
                                        </button>
                                        <button type="button" @click.stop.prevent="fillSuggestion(suggestion)" aria-label="تکمیل پیشنهاد" class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button>
                                    </div>
                                </template>
                            </div>
                        </template>
                        <div x-show="!loading && !suggestions.items.length" class="px-3 py-3 text-xs text-slate-500">موردی پیدا نشد.</div>
                    </div>
                @endif
            </div>
            <button type="button" @click="openLocationPicker" aria-haspopup="dialog" class="relative flex h-10 w-[86px] min-w-0 flex-row-reverse items-center justify-center gap-1 rounded-full border border-slate-200 bg-white px-2 text-xs font-black text-slate-700 shadow-sm transition hover:border-primary/40 hover:text-primary focus-visible:ring-2 focus-visible:ring-primary dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 sm:w-56"><x-heroicon-o-map-pin class="h-5 w-5 shrink-0 text-primary" /><span class="max-w-[2.75rem] truncate sm:max-w-none sm:overflow-visible sm:text-clip" x-text="locationLabel">همه ایران</span><x-heroicon-o-chevron-down class="h-4 w-4 shrink-0 text-slate-400" /></button>
        </div>
    </form>

    <div x-show="locationModalOpen" x-cloak x-transition.opacity class="pointer-events-none absolute left-2 top-[calc(100%+0.5rem)] z-[80] w-[min(calc(100vw-1rem),24rem)]">
        <div x-show="locationModalOpen" x-transition @click.outside="closeLocationPicker()" role="dialog" aria-modal="true" aria-labelledby="{{ $searchInputId }}-location-title" class="pointer-events-auto relative flex max-h-[min(72vh,36rem)] w-full flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
            <span aria-hidden="true" class="absolute -top-2 left-24 h-4 w-4 rotate-45 border-l border-t border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900"></span>
            <div class="relative flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-4 dark:border-slate-700"><button type="button" @click="closeLocationPicker()" aria-label="بستن" class="rounded-xl p-2 text-slate-500 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-primary"><x-heroicon-o-x-mark class="h-5 w-5" /></button><h3 id="{{ $searchInputId }}-location-title" class="text-base font-black text-neutral dark:text-white">انتخاب موقعیت</h3><span class="w-9"></span></div>
            <div class="min-h-0 flex-1 overflow-y-auto px-4 pb-4">
                <div class="relative mt-4"><x-heroicon-o-magnifying-glass class="pointer-events-none absolute right-3 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" /><input type="search" x-model="locationSearchQuery" @input="searchLocations" autocomplete="off" aria-label="جستجوی استان یا شهر" placeholder="جستجوی استان یا شهر" class="public-input w-full rounded-xl pr-10 pl-10"><button x-show="locationSearchQuery" x-cloak type="button" @click="locationSearchQuery = ''; searchLocations()" aria-label="پاک کردن جستجو" class="absolute left-2 top-1/2 -translate-y-1/2 rounded-lg p-1 text-slate-400 hover:bg-slate-100"><x-heroicon-o-x-mark class="h-4 w-4" /></button></div>
                <div x-show="locationSearchQuery.length >= 2" x-cloak class="mt-3 space-y-2"><div x-show="locationSearchLoading" class="rounded-xl bg-slate-50 px-3 py-4 text-center text-xs text-slate-500 dark:bg-slate-800 dark:text-slate-400">در حال جستجو...</div><template x-for="province in locationSearchResults.provinces" :key="'shared-location-province-' + province.id"><button type="button" @click="selectProvince(province.id); locationSearchQuery = ''" class="flex w-full items-center justify-between rounded-xl border border-slate-100 px-3 py-3 text-right text-sm font-bold text-neutral hover:border-primary/30 hover:bg-primary-50 dark:border-slate-700 dark:text-white dark:hover:bg-primary/10"><span x-text="province.name"></span><span class="text-[10px] text-slate-400">استان</span></button></template><template x-for="city in locationSearchResults.cities" :key="'shared-location-city-' + city.id"><button type="button" @click="selectCity(city); locationSearchQuery = ''" class="flex w-full items-center justify-between rounded-xl border border-slate-100 px-3 py-3 text-right text-sm font-bold text-neutral hover:border-primary/30 hover:bg-primary-50 dark:border-slate-700 dark:text-white dark:hover:bg-primary/10"><span x-text="city.name"></span><span class="text-[10px] text-slate-400" x-text="city.province_name"></span></button></template><p x-show="!locationSearchLoading && !locationSearchResults.provinces.length && !locationSearchResults.cities.length" class="rounded-xl bg-slate-50 px-3 py-4 text-center text-xs text-slate-500 dark:bg-slate-800 dark:text-slate-400">موردی پیدا نشد.</p></div>
                <div x-show="locationSearchQuery.length < 2" class="mt-4 space-y-4"><button type="button" @click="selectAllIran()" class="flex w-full items-center justify-between rounded-xl border px-3 py-3 text-right text-sm font-black" :class="!provinceId ? 'border-primary bg-primary-50 text-primary dark:bg-primary/10' : 'border-slate-200 text-neutral dark:border-slate-700 dark:text-white'"><span>همه ایران</span><x-heroicon-o-check x-show="!provinceId" class="h-5 w-5" /></button><div x-show="popularCities.length" x-cloak><p class="mb-2 text-xs font-black text-slate-500">شهرهای پرجستجو</p><div class="flex flex-wrap gap-2"><template x-for="city in popularCities" :key="'shared-popular-city-' + city.id"><button type="button" @click="selectCity(city)" class="rounded-full border border-slate-200 px-3 py-2 text-xs font-bold text-neutral hover:border-primary hover:text-primary dark:border-slate-700 dark:text-white" x-text="city.name"></button></template></div></div><div><p class="mb-2 text-xs font-black text-slate-500">استان‌ها</p><div class="grid grid-cols-2 gap-2"><template x-for="province in provinces" :key="'shared-province-' + province.id"><button type="button" @click="selectProvince(province.id)" class="flex items-center justify-between rounded-xl border px-3 py-3 text-right text-xs font-bold text-neutral hover:border-primary hover:bg-primary-50 dark:border-slate-700 dark:text-white dark:hover:bg-primary/10"><span class="truncate" x-text="province.name"></span><x-heroicon-o-chevron-left class="h-4 w-4 shrink-0 text-slate-400" /></button></template></div></div></div>
                <div x-show="provinceId && locationSearchQuery.length < 2" x-cloak class="mt-4 border-t border-slate-100 pt-4 dark:border-slate-700"><div class="mb-2 flex items-center justify-between"><p class="text-xs font-black text-slate-500">شهرهای استان</p><button type="button" @click="selectAllIran()" class="text-[11px] font-bold text-primary">حذف استان</button></div><div class="grid max-h-44 grid-cols-2 gap-2 overflow-y-auto"><template x-for="city in cities" :key="'shared-city-' + city.id"><button type="button" @click="toggleCity(city.id)" class="flex items-center justify-between rounded-xl border px-3 py-3 text-right text-xs font-bold" :class="cityIds.includes(String(city.id)) ? 'border-primary bg-primary-50 text-primary dark:bg-primary/10' : 'border-slate-200 text-neutral dark:border-slate-700 dark:text-white'"><span class="truncate" x-text="city.name"></span><x-heroicon-o-check x-show="cityIds.includes(String(city.id))" class="h-4 w-4" /></button></template></div><p x-show="citiesLoading" class="mt-2 text-center text-[11px] text-slate-400">در حال دریافت شهرها...</p></div>
            </div>
            <div class="border-t border-slate-100 bg-white px-4 pb-[calc(1rem+env(safe-area-inset-bottom))] pt-3 dark:border-slate-700 dark:bg-slate-900"><button type="button" @click="confirmLocation" class="w-full rounded-xl bg-primary px-4 py-3 text-sm font-black text-white shadow-sm transition hover:bg-primary-600 focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2">اعمال موقعیت</button></div>
        </div>
    </div>
</div>
