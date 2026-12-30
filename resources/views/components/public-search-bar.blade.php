@props([
    'action',
    'locationPreference' => [],
    'provinces' => collect(),
    'popularCities' => collect(),
    'suggestionsEndpoint' => null,
    'searchInputId' => 'public-search',
    'sticky' => false,
    'catalogSearch' => true,
    'searchScopeLabel' => null,
    'searchPlaceholder' => '',
    'suggestionMode' => 'catalog',
    'smartSearch' => true,
    'searchWizardEnabled' => true,
    'stackedLocation' => false,
    'showListingSort' => false,
    'listingSort' => 'newest',
    'listingNearCityId' => 0,
    'listingNearCityName' => null,
    'locationOnly' => false,
    'initialQuery' => '',
])

<div data-search-wizard-enabled="{{ $searchWizardEnabled ? '1' : '0' }}" x-data="homeSearch(@js(url('/locations/provinces')), @js($suggestionsEndpoint ?: route('listings.search.suggestions')), @js(url('/listings/models')), @js($locationPreference), @js($provinces->map(fn ($province) => ['id' => $province->id, 'name' => $province->name])->values()), @js($popularCities->map(fn ($city) => ['id' => $city->id, 'name' => $city->name, 'province_id' => $city->province_id, 'province_name' => $city->province?->name])->values()), @js($catalogSearch), @js($suggestionMode), @js($smartSearch), @js($searchWizardEnabled))" @keydown.escape.window="closeSearchOverlay(); closeLocationPicker()" :class="{ 'search-shell-active': searchMode }" @class([
    'home-search-shell relative z-30 -mx-4 border-y border-slate-200 bg-slate-50/95 shadow-sm backdrop-blur dark:border-slate-700 dark:bg-slate-950/95 lg:mx-0 lg:rounded-xl lg:border lg:bg-slate-50/95 lg:shadow-sm lg:dark:bg-slate-900/95',
    'px-2 py-[2px]' => $stackedLocation,
    'p-2' => !$stackedLocation,
    'sticky top-0 lg:static lg:z-auto' => $sticky,
]) @if ($showListingSort)
    x-init="listingSortValue = @js($listingSort); listingNearCityValue = @js($listingNearCityId); listingNearCityLabel = @js($listingNearCityName ?: '')"
    :style="sortMenuOpen ? { zIndex: 60, position: 'sticky' } : {}"
    @listing-sort-sync.window="listingSortValue = $event.detail.sort; listingNearCityValue = $event.detail.nearCityId; listingNearCityLabel = $event.detail.nearCityName"
@endif>
    <form method="GET" action="{{ $action }}" class="min-h-0">
        @if ($showListingSort)
            <input type="hidden" name="sort" value="{{ $listingSort }}" :value="listingSortValue">
            <input type="hidden" name="near_city_id" :value="listingNearCityValue"
                :disabled="listingSortValue !== 'nearest' || !listingNearCityValue">
        @endif
        <input type="hidden" name="province_id" x-model="provinceId">
        <input type="hidden" name="city_id" x-model="cityId">
        @if ($locationOnly)
            <input type="hidden" name="q" x-model="searchQuery" x-init="query = @js($initialQuery); searchQuery = @js($initialQuery)">
        @else
            <input type="hidden" name="q" x-model="searchQuery">
        @endif
        <template x-for="cityIdValue in cityIds" :key="'shared-hidden-city-' + cityIdValue"><input type="hidden" name="city_ids[]" :value="cityIdValue"></template>
        <template x-for="attribute in quickAttributes()" :key="`shared-hidden-attribute-${attribute.id}`"><input type="hidden" :name="`filters[${attribute.id}]`" x-model="filters[attribute.id]"></template>
        <div x-show="searchMode" x-cloak class="search-mode-header flex items-center gap-3 border-b border-slate-200 px-4 py-3 dark:border-slate-700">
            <button type="button" @click="closeSearchOverlay()" aria-label="بستن جستجو" class="rounded-xl p-2 text-slate-500 hover:bg-slate-100 hover:text-primary dark:hover:bg-slate-800"><x-heroicon-o-arrow-right class="h-5 w-5" /></button>
            <span class="text-sm font-black text-neutral dark:text-white">جستجو</span>
        </div>
        <div @class(['search-form-row grid items-center', 'grid-cols-1 gap-[4px] px-2 py-0' => $stackedLocation, 'grid-cols-[minmax(0,1fr)_auto] gap-2 sm:gap-3 p-2' => !$stackedLocation])>
            @unless ($locationOnly)
            <div class="search-input-container relative min-w-0" @click.outside="open = false">
                <div class="search-input-control relative h-11 min-w-0 rounded-full border border-slate-200 bg-white shadow-sm transition focus-within:border-primary/40 focus-within:ring-2 focus-within:ring-primary/10 dark:border-slate-700 dark:bg-slate-900">
                <label for="{{ $searchInputId }}" class="sr-only">جستجو</label>
                <button type="submit" aria-label="جستجو" class="absolute right-1 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full text-primary hover:bg-primary-50 focus-visible:ring-2 focus-visible:ring-primary dark:hover:bg-primary/10">
                    <x-heroicon-o-magnifying-glass class="h-5 w-5" />
                </button>
                <div class="pointer-events-none absolute inset-y-0 right-14 flex items-center gap-1 text-right" x-show="!query" x-cloak>
                    @if (filled($searchScopeLabel))
                        <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500">جستجو در</span><span class="text-xs font-black text-primary">{{ $searchScopeLabel }}</span>
                    @elseif ($catalogSearch)
                        <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500">جستجو در</span><span class="text-xs font-black text-primary">دیجی استوکی</span>
                    @elseif ($suggestionMode === 'store')
                        <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500">جستجو در</span><span class="text-xs font-black text-primary">فروشگاه‌ها</span>
                    @else
                        <span class="text-xs font-bold text-slate-400 dark:text-slate-500">{{ $searchPlaceholder }}</span>
                    @endif
                </div>
                <input id="{{ $searchInputId }}" x-model="query" @if ($initialQuery !== '') x-init="query = $el.value; searchQuery = $el.value" value="{{ $initialQuery }}" @endif @input="search()" @focus="openSearchMode()" @click="openSearchMode(false)" @keydown.escape="closeSearchOverlay()" @keydown.backspace="handleSearchBackspace($event)" @keydown.arrow-down.prevent="moveSuggestion(1)" @keydown.arrow-up.prevent="moveSuggestion(-1)" @keydown.enter.prevent="activateHighlightedSuggestion()" :dir="queryDirection" type="search" autocomplete="off" placeholder="{{ $suggestionMode === 'store' ? '' : $searchPlaceholder }}" class="public-input h-10 w-full rounded-full border-0 bg-transparent pr-14 pl-9 shadow-none dark:bg-transparent">
                @if ($catalogSearch)
                    <button x-show="selectedModelId" x-cloak type="button" @click="resetModelSelection" aria-label="پاک کردن انتخاب مدل" class="absolute left-2 top-1/2 -translate-y-1/2 rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-primary"><x-heroicon-o-x-mark class="h-4 w-4" /></button>
                @endif
                </div>
                @if ($catalogSearch)
                    <input type="hidden" name="brand_id" x-model="selectedBrandId"><input type="hidden" name="phone_model_id" x-model="selectedModelId">
                @endif
                @if ($catalogSearch)
                    <div x-show="open && !selectedModelId" x-cloak class="search-suggestions-panel absolute inset-x-0 top-full z-30 mt-2 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white p-2 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                    <div x-show="!query.trim() && recentSearches.length" x-cloak class="search-recent-list flex flex-col gap-[3px]">
                        <div class="flex items-center justify-between px-3 pb-0.5 pt-1.5"><p class="text-[11px] font-black text-slate-400">جستجوهای اخیر</p><button type="button" @click="clearRecentSearches()" class="text-[11px] font-bold text-primary">پاک کردن همه</button></div>
                        <template x-for="recent in recentSearches" :key="`shared-recent-${recent.createdAt}-${recent.params}`"><div class="search-recent-row flex items-center gap-1 rounded-lg px-2 py-0 hover:bg-primary-50 dark:hover:bg-primary/10"><button type="button" @click="selectRecentSearch(recent)" class="flex min-w-0 flex-1 items-center gap-2 truncate py-1 text-right text-[13px] leading-4 font-bold text-neutral dark:text-white"><x-heroicon-o-magnifying-glass class="h-4 w-4 shrink-0 text-slate-500" /><span class="truncate" x-text="recent.label"></span></button><button type="button" @pointerdown.prevent @click.stop.prevent="continueRecentSearch(recent)" aria-label="ادامه جستجوی اخیر" class="shrink-0 rounded-lg px-1 py-0 text-base leading-4 text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button></div></template>
                    </div>
                    <div x-show="loading" class="px-3 py-3 text-xs text-slate-500">در حال جستجو...</div>
                    @include('components.search-feature-matches')
                    <template x-if="!loading && suggestions.correction"><div class="search-suggestion-row flex items-center justify-between gap-3 rounded-lg px-3 py-2 text-sm text-neutral dark:text-white"><button type="button" @click="applyCorrection" class="min-w-0 flex-1 truncate text-right font-bold"><span>منظورتان:</span> <span class="text-primary" x-html="highlightSuggestion(suggestions.correction)"></span></button><span class="shrink-0 text-[11px] text-slate-400">اصلاح جستجو</span></div></template>
                    <template x-if="!loading && suggestions.families.length"><div><p class="px-3 pb-1 pt-2 text-[11px] font-bold text-slate-400">خانواده محصول</p><template x-for="family in suggestions.families" :key="'shared-family-' + family.id"><div class="search-suggestion-row flex items-center gap-1 rounded-lg px-2 py-1 hover:bg-primary-50 dark:hover:bg-primary/10"><button type="button" data-search-option="true" aria-selected="false" @click="completeCatalogSearch(family)" class="min-w-0 flex-1 truncate py-2 text-right text-sm font-bold text-neutral dark:text-white"><span x-html="highlightSuggestion(family.label)"></span><span x-show="family.secondary" x-text="` · ${family.secondary}`" class="mr-1 text-xs font-medium text-slate-400"></span><span x-show="family.count" x-text="formatSuggestionCount(family.count)" class="mr-2 text-[11px] font-medium text-slate-400"></span></button><button type="button" @pointerdown.prevent @click.stop.prevent="completeCatalogSuggestion(family)" aria-label="ادامه با خانواده محصول" class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button></div></template></div></template>
                    <template x-if="!loading && suggestions.series.length"><div><p class="px-3 pb-1 pt-2 text-[11px] font-bold text-slate-400">سری‌ها</p><template x-for="series in suggestions.series" :key="'shared-series-' + series.id"><div class="search-suggestion-row flex items-center gap-1 rounded-lg px-2 py-1 hover:bg-primary-50 dark:hover:bg-primary/10"><button type="button" data-search-option="true" aria-selected="false" @click="completeCatalogSearch(series)" class="min-w-0 flex-1 truncate py-2 text-right text-sm font-bold text-neutral dark:text-white"><span x-html="highlightSuggestion(series.label)"></span><span x-show="series.secondary" x-text="` · ${series.secondary}`" class="mr-1 text-xs font-medium text-slate-400"></span><span x-show="series.count" x-text="formatSuggestionCount(series.count)" class="mr-2 text-[11px] font-medium text-slate-400"></span></button><button type="button" @pointerdown.prevent @click.stop.prevent="completeCatalogSuggestion(series)" aria-label="ادامه با سری محصول" class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button></div></template></div></template>
                    <template x-if="!loading && suggestions.models.length"><div><p class="px-3 pb-1 pt-2 text-[11px] font-bold text-slate-400">مدل‌ها</p><template x-for="model in suggestions.models" :key="'shared-model-' + model.id"><div class="search-suggestion-row flex items-center gap-1 rounded-lg px-2 py-1 hover:bg-primary-50 dark:hover:bg-primary/10"><button type="button" @click="completeCatalogSearch(model)" class="min-w-0 flex-1 truncate py-3 text-right text-base font-bold text-neutral dark:text-white"><span x-html="highlightSuggestion(model.label)"></span><span x-show="model.brand" x-text="` · ${model.brand}`" class="mr-1 text-xs font-medium text-slate-400"></span><span x-show="model.secondary" x-text="` · ${model.secondary}`" class="mr-1 text-xs font-medium text-slate-400"></span><span x-show="model.count" x-text="formatSuggestionCount(model.count)" class="mr-2 text-[11px] font-medium text-slate-400"></span></button><button type="button" @pointerdown.prevent @click.stop.prevent="completeCatalogSuggestion(model)" aria-label="ادامه با پیشنهاد مدل" class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button></div></template></div></template>
                    @include('components.search-dynamic-facets')
                    <template x-if="!loading && suggestions.attributes.length"><div><p class="px-3 pb-1 pt-2 text-[11px] font-bold text-slate-400">ویژگی‌ها</p><template x-for="attribute in suggestions.attributes" :key="'shared-attribute-' + attribute.id"><div class="search-suggestion-row flex items-center gap-1 rounded-lg px-2 py-1 hover:bg-primary-50 dark:hover:bg-primary/10"><button type="button" data-search-option="true" aria-selected="false" @click="selectSuggestion(attribute)" class="min-w-0 flex-1 truncate py-2 text-right text-sm font-bold text-neutral dark:text-white"><span x-html="highlightSuggestion(attribute.label)"></span><span x-show="attribute.secondary" x-text="` · ${attribute.secondary}`" class="mr-1 text-xs font-medium text-slate-400"></span><span x-show="attribute.count" x-text="formatSuggestionCount(attribute.count)" class="mr-2 text-[11px] font-medium text-slate-400"></span></button><button type="button" @pointerdown.prevent @click.stop.prevent="continueSuggestion(attribute)" aria-label="ادامه با ویژگی" class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button></div></template></div></template>
                    <template x-if="!loading && suggestions.brands.length"><div><p class="px-3 pb-1 pt-2 text-[11px] font-bold text-slate-400">برندها</p><template x-for="brand in suggestions.brands" :key="'shared-brand-' + brand.id"><div class="search-suggestion-row flex items-center gap-1 rounded-lg px-2 py-1 hover:bg-primary-50 dark:hover:bg-primary/10"><button type="button" @click="completeCatalogSearch(brand)" class="min-w-0 flex-1 truncate py-2 text-right text-sm font-bold text-neutral dark:text-white"><span x-html="highlightSuggestion(brand.label)"></span><span x-show="brand.secondary" x-text="` · ${brand.secondary}`" class="mr-1 text-xs font-medium text-slate-400"></span><span x-show="brand.count" x-text="formatSuggestionCount(brand.count)" class="mr-2 text-[11px] font-medium text-slate-400"></span></button><button type="button" @pointerdown.prevent @click.stop.prevent="completeCatalogSuggestion(brand)" aria-label="ادامه با پیشنهاد برند" class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button></div></template></div></template>
                    <div x-show="!loading && query.trim().length >= 2 && !featureSearch && !dynamicFacets.length && !suggestions.families.length && !suggestions.series.length && !suggestions.attributes.length && !suggestions.brands.length && !suggestions.models.length" class="px-3 py-3 text-xs text-slate-500">موردی پیدا نشد.</div>
                    </div>
                    @if ($smartSearch)
                        <div x-show="open && selectedModelId && searchWizardEnabled" x-cloak class="search-suggestions-panel absolute inset-x-0 top-full z-30 mt-2 rounded-xl border border-slate-200 bg-white p-3 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                            <div x-show="loading" class="px-2 py-2 text-xs text-slate-500">در حال بررسی آگهی‌های منطبق...</div>
                            @include('components.search-dynamic-facets')
                            <p x-show="!loading && !dynamicFacets.length" class="px-2 py-2 text-xs text-slate-500">برای این عبارت، ویژگی ثبت‌شده‌ای در آگهی‌های منطبق پیدا نشد.</p>
                        </div>
                    @endif
                @elseif ($suggestionMode === 'store')
                    <div x-show="open" x-cloak class="search-suggestions-panel absolute inset-x-0 top-full z-30 mt-2 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white p-2 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                        <div x-show="!query.trim() && recentSearches.length" x-cloak class="search-recent-list flex flex-col gap-[3px]"><div class="flex items-center justify-between px-3 pb-0.5 pt-1.5"><p class="text-[11px] font-black text-slate-400">جستجوهای اخیر</p><button type="button" @click="clearRecentSearches()" class="text-[11px] font-bold text-primary">پاک کردن همه</button></div><template x-for="recent in recentSearches" :key="`store-recent-${recent.createdAt}-${recent.params}`"><div class="search-recent-row flex items-center gap-1 rounded-lg px-2 py-0 hover:bg-primary-50 dark:hover:bg-primary/10"><button type="button" @click="selectRecentSearch(recent)" class="flex min-w-0 flex-1 items-center gap-2 truncate py-1 text-right text-[13px] leading-4 font-bold text-neutral dark:text-white"><x-heroicon-o-magnifying-glass class="h-4 w-4 shrink-0 text-slate-500" /><span class="truncate" x-text="recent.label"></span></button><button type="button" @pointerdown.prevent @click.stop.prevent="continueRecentSearch(recent)" aria-label="ادامه جستجوی اخیر" class="shrink-0 rounded-lg px-1 py-0 text-base leading-4 text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button></div></template></div>
                        <div x-show="loading" class="px-3 py-3 text-xs text-slate-500">در حال جستجو...</div>
                        <template x-if="!loading && suggestions.correction"><div class="search-suggestion-row flex items-center justify-between gap-3 rounded-lg px-3 py-2 text-sm text-neutral dark:text-white"><button type="button" @click="applyCorrection" class="min-w-0 flex-1 truncate text-right font-bold"><span>منظورتان:</span> <span class="text-primary" x-html="highlightSuggestion(suggestions.correction)"></span></button><span class="shrink-0 text-[11px] text-slate-400">اصلاح جستجو</span></div></template>
                        <template x-if="!loading && suggestions.items.length">
                            <div class="space-y-[3px]">
                                <template x-for="suggestion in suggestions.items" :key="`store-suggestion-${suggestion.id}`">
                                    <div class="search-suggestion-row flex items-center gap-1 rounded-lg px-2 py-1 text-right hover:bg-primary-50 dark:hover:bg-primary/10">
                                        <button type="button" @click="selectSuggestion(suggestion)" class="min-w-0 flex-1 truncate py-2 text-right text-sm font-bold text-neutral dark:text-white">
                                            <span x-html="highlightSuggestion(suggestion.label)"></span>
                                            <span x-show="suggestion.secondary" x-text="` · ${suggestion.secondary}`" class="mr-1 text-xs font-medium text-slate-400"></span>
                                            <span x-show="suggestion.count" x-text="formatSuggestionCount(suggestion.count)" class="mr-2 text-[11px] font-medium text-slate-400"></span>
                                        </button>
                                        <button type="button" @pointerdown.prevent @click.stop.prevent="continueSuggestion(suggestion)" aria-label="ادامه پیشنهاد" class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button>
                                    </div>
                                </template>
                            </div>
                        </template>
                        <div x-show="!loading && query.trim().length >= 2 && !suggestions.items.length" class="px-3 py-3 text-xs text-slate-500">موردی پیدا نشد.</div>
                    </div>
                @endif
            </div>
            @endunless
            @if ($stackedLocation)
                <div dir="rtl" x-show="!searchMode" x-cloak class="relative flex min-w-0 items-center justify-center">
            @endif
            @if ($showListingSort && $stackedLocation)
                <div x-show="!searchMode" x-cloak @click.outside="sortMenuOpen = false"
                    @keydown.escape.stop="sortMenuOpen = false" class="absolute left-0 top-1/2 z-10 -translate-y-1/2">
                    <button type="button" @click="sortMenuOpen = !sortMenuOpen" :aria-expanded="sortMenuOpen.toString()"
                        aria-label="مرتب‌سازی آگهی‌ها" aria-haspopup="true" title="مرتب‌سازی"
                        :class="listingSortValue !== 'newest' ? 'border-primary bg-primary/10 text-primary' : 'border-slate-200 bg-white text-primary dark:border-slate-700 dark:bg-slate-900'"
                        class="flex h-[28px] w-[42px] items-center justify-center rounded-full border shadow-sm focus-visible:ring-2 focus-visible:ring-primary">
                        <x-heroicon-o-adjustments-horizontal class="h-5 w-5" />
                    </button>
                    <div x-show="sortMenuOpen" x-cloak class="absolute left-0 top-full z-50 mt-1 min-w-40 rounded-xl border border-slate-200 bg-white p-1 shadow-lg dark:border-slate-700 dark:bg-slate-900">
                        @foreach (['newest' => 'جدیدترین', 'price_asc' => 'ارزان‌ترین', 'price_desc' => 'گران‌ترین', 'nearest' => 'نزدیک‌ترین'] as $value => $label)
                            <a href="{{ route('listings.index', [...request()->except(['sort', 'page', 'near_city_id']), 'sort' => $value, ...($value === 'nearest' && $listingNearCityId ? ['near_city_id' => $listingNearCityId] : [])]) }}"
                                @click.prevent="sortMenuOpen = false; chooseListingSort('{{ $value }}')"
                                :aria-current="listingSortValue === '{{ $value }}' ? 'true' : null"
                                :class="listingSortValue === '{{ $value }}' ? 'bg-primary/10 text-primary' : 'text-slate-700 dark:text-slate-100'"
                                class="block rounded-lg px-3 py-2 text-sm font-bold hover:bg-primary/10">{{ $label }}</a>
                        @endforeach
                        <button x-show="listingSortValue === 'nearest' && listingNearCityLabel" x-cloak type="button"
                            @click="sortMenuOpen = false; pendingListingSort = 'nearest'; openLocationPicker()"
                            class="block w-full rounded-lg px-3 py-2 text-right text-xs font-bold text-primary">تغییر شهر مبنا · <span x-text="listingNearCityLabel"></span></button>
                    </div>
                </div>
            @endif
            <button x-show="!searchMode" x-cloak type="button" @click="openLocationPicker" aria-haspopup="dialog" @class(['relative flex min-w-0 flex-row-reverse items-center justify-center gap-1 rounded-full border border-slate-200 bg-white px-2 text-xs font-black text-slate-700 shadow-sm transition hover:border-primary/40 hover:text-primary focus-visible:ring-2 focus-visible:ring-primary dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100', 'h-10 w-full justify-between rounded-2xl px-3' => $locationOnly, 'h-[28px] w-fit max-w-full justify-self-center' => $stackedLocation && !$locationOnly, 'h-10 w-[86px] sm:w-56' => !$stackedLocation])><x-heroicon-o-map-pin class="h-5 w-5 shrink-0 text-primary" /><span @class(['min-w-0 truncate', 'max-w-[2.75rem] sm:max-w-none sm:overflow-visible sm:text-clip' => !$stackedLocation]) x-text="locationLabel">همه ایران</span><x-heroicon-o-chevron-down class="h-4 w-4 shrink-0 text-slate-400" /></button>
            @if ($stackedLocation)
                </div>
            @endif
        </div>
    </form>

    <template x-teleport="body">
            <div x-show="locationModalOpen" x-cloak x-transition.opacity
                class="pointer-events-none fixed inset-0 z-[9999] flex items-start justify-center bg-slate-950/30 px-2 pt-24 backdrop-blur-[1px]">
                <div x-show="locationModalOpen" x-transition @click.outside="closeLocationPicker()" role="dialog"
                    aria-modal="true" aria-labelledby="{{ $searchInputId }}-location-title"
                    @wheel.stop @touchmove.stop
                    class="pointer-events-auto relative flex h-[min(34rem,calc(100dvh-6rem))] min-h-0 w-[min(24rem,calc(100vw-1rem))] flex-col overscroll-contain overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
                    <span aria-hidden="true" class="absolute -top-2 left-24 h-4 w-4 rotate-45 border-l border-t border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900"></span>
                    <div class="relative flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-4 dark:border-slate-700">
                        <button x-show="locationStep === 'provinces'" type="button" @click="closeLocationPicker()" aria-label="بستن"
                            class="rounded-xl p-2 text-slate-500 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-primary"><x-heroicon-o-x-mark class="h-5 w-5" /></button>
                        <button x-show="locationStep === 'cities'" x-cloak type="button" @click="goBackToProvinces()" aria-label="بازگشت به استان‌ها"
                            class="rounded-xl p-2 text-slate-500 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-primary"><x-heroicon-o-arrow-right class="h-5 w-5" /></button>
                        <h3 id="{{ $searchInputId }}-location-title" class="text-base font-black text-neutral dark:text-white"><span x-text="pendingListingSort === 'nearest' ? 'انتخاب شهر مبنا' : 'انتخاب موقعیت'">انتخاب موقعیت</span><span class="sr-only" x-show="!pendingListingSort">کجا جستجو کنیم؟</span></h3>
                        <span class="sr-only">محدوده جستجو</span>
                        <span class="w-9"></span>
                    </div>
                    <button type="button" x-show="!pendingListingSort" @click="useLocation" aria-label="استفاده از موقعیت فعلی" title="استفاده از موقعیت فعلی" class="absolute right-14 top-3 z-10 rounded-xl p-2 text-primary hover:bg-primary-50 focus-visible:ring-2 focus-visible:ring-primary"><x-heroicon-o-map-pin class="h-5 w-5" /></button>
                    <div x-ref="locationScroll" class="min-h-0 flex-1 touch-pan-y overflow-y-auto overscroll-contain px-4 pb-4" style="scrollbar-gutter: stable;">
                        <div class="relative mt-4">
                            <x-heroicon-o-magnifying-glass class="pointer-events-none absolute right-3 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" />
                            <input type="search" x-model="locationSearchQuery" @input="searchLocations" autocomplete="off" aria-label="جستجوی استان یا شهر"
                                placeholder="جستجوی استان یا شهر" class="public-input w-full rounded-xl pr-10 pl-10">
                            <button x-show="locationSearchQuery" x-cloak type="button" @click="locationSearchQuery = ''; searchLocations()" aria-label="پاک کردن جستجو"
                                class="absolute left-2 top-1/2 -translate-y-1/2 rounded-lg p-1 text-slate-400 hover:bg-slate-100"><x-heroicon-o-x-mark class="h-4 w-4" /></button>
                        </div>
                        <div x-show="provinceId" x-cloak class="mt-3 flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-2 py-2 dark:border-slate-700 dark:bg-slate-900">
                            <button type="button" @click="scrollLocationSelection(1)" aria-label="حرکت به سمت چپ" class="shrink-0 rounded-lg p-1 text-slate-500 hover:bg-slate-100 hover:text-primary dark:hover:bg-slate-800">‹</button>
                            <div x-ref="locationSelectionScroller" class="flex min-w-0 flex-1 gap-1.5 overflow-x-auto whitespace-nowrap px-1 [scrollbar-width:none]"><button type="button" @click="selectAllIran()" class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-primary-50 px-2.5 py-1.5 text-[11px] font-black text-primary dark:bg-primary/10"><span x-text="provinces.find((province) => String(province.id) === String(provinceId))?.name || 'استان انتخابی'"></span><span>×</span></button><template x-for="city in selectedLocationCities()" :key="'selector-city-' + city.id"><button type="button" @click="toggleCity(city.id)" class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-slate-100 px-2.5 py-1.5 text-[11px] font-bold text-neutral hover:bg-error/10 hover:text-error dark:bg-slate-800 dark:text-white"><span x-text="city.name"></span><span class="text-error">×</span></button></template></div>
                            <button type="button" @click="scrollLocationSelection(-1)" aria-label="حرکت به سمت راست" class="shrink-0 rounded-lg p-1 text-slate-500 hover:bg-slate-100 hover:text-primary dark:hover:bg-slate-800">›</button>
                        </div>
                        <p x-show="locationError" x-text="locationError" class="mt-2 text-center text-xs text-error"></p>
                        <div x-show="locationSearchQuery.length >= 2" x-cloak class="mt-3 space-y-2">
                            <div x-show="locationSearchLoading" class="rounded-xl bg-slate-50 px-3 py-4 text-center text-xs text-slate-500 dark:bg-slate-800 dark:text-slate-400">در حال جستجو...</div>
                            <template x-for="province in locationSearchResults.provinces" :key="'location-search-province-' + province.id"><button type="button" @click="selectProvince(province.id); locationSearchQuery = ''" class="flex w-full items-center justify-between rounded-xl border border-slate-100 px-3 py-3 text-right text-sm font-bold text-neutral hover:border-primary/30 hover:bg-primary-50 dark:border-slate-700 dark:text-white dark:hover:bg-primary/10"><span x-text="province.name"></span><span class="text-[10px] text-slate-400">استان</span></button></template>
                            <template x-for="city in locationSearchResults.cities" :key="'location-search-city-' + city.id"><button type="button" @click="selectCity(city); locationSearchQuery = ''" class="flex w-full items-center justify-between rounded-xl border border-slate-100 px-3 py-3 text-right text-sm font-bold text-neutral hover:border-primary/30 hover:bg-primary-50 dark:border-slate-700 dark:text-white dark:hover:bg-primary/10"><span x-text="city.name"></span><span class="text-[10px] text-slate-400" x-text="city.province_name"></span></button></template>
                            <p x-show="!locationSearchLoading && !locationSearchResults.provinces.length && !locationSearchResults.cities.length" class="rounded-xl bg-slate-50 px-3 py-4 text-center text-xs text-slate-500 dark:bg-slate-800 dark:text-slate-400">موردی پیدا نشد.</p>
                        </div>
                        <div x-show="locationStep === 'provinces' && locationSearchQuery.length < 2" class="mt-4 space-y-4">
                            <button type="button" @click="selectAllIran()" class="flex w-full items-center justify-between rounded-xl border px-3 py-3 text-right text-sm font-black" :class="!provinceId ? 'border-primary bg-primary-50 text-primary dark:bg-primary/10' : 'border-slate-200 text-neutral dark:border-slate-700 dark:text-white'"><span>همه ایران</span><x-heroicon-o-check x-show="!provinceId" class="h-5 w-5" /></button>
                            <div>
                                <p class="mb-2 text-xs font-black text-slate-500">استان‌ها<span class="sr-only">همه استان‌ها</span></p>
                                <div class="grid grid-cols-2 gap-2"><template x-for="province in provinces" :key="'province-option-' + province.id"><button type="button" @click="selectProvince(province.id)" class="flex items-center justify-between rounded-xl border px-3 py-3 text-right text-xs font-bold hover:border-primary dark:hover:bg-primary/10" :class="String(province.id) === String(provinceId) ? 'border-primary bg-primary-50 text-primary dark:bg-primary/10' : 'border-slate-200 text-neutral dark:border-slate-700 dark:text-white'"><span class="truncate" x-text="province.name"></span><x-heroicon-o-check x-show="String(province.id) === String(provinceId)" class="h-4 w-4 shrink-0" /><x-heroicon-o-chevron-left x-show="String(province.id) !== String(provinceId)" class="h-4 w-4 shrink-0 text-slate-400" /></button></template></div>
                            </div>
                        </div>
                        <div x-show="locationStep === 'cities'" x-cloak class="mt-4 flex min-h-0 flex-1 flex-col border-t border-slate-100 pt-4 dark:border-slate-700">
                            <div class="mb-2 flex items-center justify-between"><p class="text-xs font-black text-slate-500"><span x-text="provinces.find((province) => String(province.id) === String(provinceId))?.name || 'استان انتخابی'"></span> — شهرها</p><button type="button" @click="goBackToProvinces()" class="text-[11px] font-bold text-primary">تغییر استان</button></div>
                            <button type="button" @click="toggleAllProvinceCities()" :disabled="citiesLoading || !cities.length" class="mb-3 flex w-full items-center justify-between rounded-xl border px-3 py-3 text-right text-xs font-black transition disabled:cursor-not-allowed disabled:opacity-50" :class="cities.length && cities.every((city) => cityIds.includes(String(city.id))) ? 'border-primary bg-primary-50 text-primary dark:bg-primary/10' : 'border-slate-200 text-neutral dark:border-slate-700 dark:text-white'"><span x-text="cities.length && cities.every((city) => cityIds.includes(String(city.id))) ? 'لغو انتخاب همه شهرها' : 'انتخاب همه شهرهای استان'"></span><x-heroicon-o-check x-show="cities.length && cities.every((city) => cityIds.includes(String(city.id)))" class="h-5 w-5" /></button>
                            <div class="grid grid-cols-2 content-start gap-2"><template x-for="city in cities" :key="'home-modal-city-' + city.id"><button type="button" @click="toggleCity(city.id)" class="flex items-center justify-between rounded-xl border px-3 py-3 text-right text-xs font-bold" :class="cityIds.includes(String(city.id)) ? 'border-primary bg-primary-50 text-primary dark:bg-primary/10' : 'border-slate-200 text-neutral dark:border-slate-700 dark:text-white'"><span class="truncate" x-text="city.name"></span><x-heroicon-o-check x-show="cityIds.includes(String(city.id))" class="h-4 w-4" /></button></template></div>
                            <p x-show="citiesLoading" class="mt-2 text-center text-[11px] text-slate-400">در حال دریافت شهرها...</p>
                        </div>
                    </div>
                    <div class="border-t border-slate-100 bg-white px-4 pb-[calc(1rem+env(safe-area-inset-bottom))] pt-3 dark:border-slate-700 dark:bg-slate-900"><button type="button" @click="confirmLocation" class="w-full rounded-xl bg-primary px-4 py-3 text-sm font-black text-white shadow-sm transition hover:bg-primary-600 focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2" x-text="pendingListingSort === 'nearest' ? 'اعمال شهر مبنا' : 'اعمال موقعیت'">اعمال موقعیت</button></div>
                </div>
            </div>
            </template>
</div>
