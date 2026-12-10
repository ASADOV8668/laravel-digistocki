<x-app-layout title="خانه">
    <section x-data="pullToRefresh()" @touchstart.passive="touchStart($event)" @touchmove.passive="touchMove($event)"
        @touchend="touchEnd()" class="relative space-y-7 px-4 pb-6 pt-3">
        <div x-cloak x-show="distance > 0 || refreshing"
            class="pointer-events-none fixed inset-x-0 top-2 z-40 mx-auto flex max-w-md justify-center"
            aria-live="polite"><span
                class="rounded-full bg-white px-4 py-2 text-xs font-bold text-primary shadow-lg ring-1 ring-primary/10"
                x-text="refreshing ? 'در حال تازه‌سازی...' : 'برای تازه‌سازی رها کنید'"></span></div>

                <div data-search-wizard-enabled="{{ $searchWizardEnabled ? '1' : '0' }}" x-data="homeSearch(@js(url('/locations/provinces')), @js(route('listings.search.suggestions')), @js(url('/listings/models')), @js($locationPreference), @js($provinces->map(fn ($province) => ['id' => $province->id, 'name' => $province->name])->values()), @js($popularCities->map(fn ($city) => ['id' => $city->id, 'name' => $city->name, 'province_id' => $city->province_id, 'province_name' => $city->province?->name])->values()), true, 'catalog', true, @js($searchWizardEnabled))" @keydown.escape.window="closeSearchOverlay(); closeLocationPicker()" :class="{ 'search-shell-active': searchMode, 'z-[100]': locationModalOpen, 'z-30': !locationModalOpen }" class="home-search-shell relative sticky top-0 -mx-4 border-y border-slate-200 bg-slate-50/95 p-2 shadow-sm backdrop-blur dark:border-slate-700 dark:bg-slate-950/95 lg:static lg:mx-0 lg:rounded-xl lg:border lg:bg-slate-50/95 lg:shadow-sm lg:dark:bg-slate-900/95">
            <form method="GET" action="{{ route('listings.index') }}" class="min-h-0">
                <input type="hidden" name="province_id" x-model="provinceId"><input type="hidden" name="city_id"
                    x-model="cityId"><input type="hidden" name="q" x-model="searchQuery">
                <template x-for="cityIdValue in cityIds" :key="'home-hidden-city-' + cityIdValue"><input type="hidden"
                        name="city_ids[]" :value="cityIdValue"></template>
                <div x-show="searchMode" x-cloak class="search-mode-header flex items-center gap-3 border-b border-slate-200 px-4 py-3 dark:border-slate-700"><button type="button" @click="closeSearchOverlay()" aria-label="بستن جستجو" class="rounded-xl p-2 text-slate-500 hover:bg-slate-100 hover:text-primary dark:hover:bg-slate-800"><x-heroicon-o-arrow-right class="h-5 w-5" /></button><span class="text-sm font-black text-neutral dark:text-white">جستجو</span></div>
                <div class="search-form-row grid grid-cols-[minmax(0,1fr)_auto] items-center gap-2 p-2 sm:gap-3">
                    <div class="search-input-container relative min-w-0 rounded-full border border-slate-200 bg-white shadow-sm transition focus-within:border-primary/40 focus-within:ring-2 focus-within:ring-primary/10 dark:border-slate-700 dark:bg-slate-900" @click.outside="open = false"><label for="home-search"
                            class="sr-only">جستجو</label>
                        <button type="submit" aria-label="جستجوی آگهی‌ها"
                            class="absolute right-1 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full text-primary hover:bg-primary-50 focus-visible:ring-2 focus-visible:ring-primary dark:hover:bg-primary/10">
                            <x-heroicon-o-magnifying-glass class="h-5 w-5" />
                        </button>
                        <div class="pointer-events-none absolute inset-y-0 right-14 flex items-center gap-1 text-right" x-show="!query" x-cloak><span class="text-[10px] font-bold text-slate-400 dark:text-slate-500">جستجو در</span><span class="text-xs font-black text-primary">دیجی استوکی</span></div>
                        <input
                            id="home-search" x-model="query" @input="search"
                            @focus="openSearchMode()" @keydown.escape="closeSearchOverlay()" @keydown.arrow-down.prevent="moveSuggestion(1)" @keydown.arrow-up.prevent="moveSuggestion(-1)" @keydown.enter.prevent="activateHighlightedSuggestion()" :dir="queryDirection" type="search"
                            autocomplete="off" placeholder=""
                            class="public-input h-10 w-full rounded-full border-0 bg-transparent pr-14 pl-9 shadow-none dark:bg-transparent"><button x-show="selectedModelId" x-cloak
                            type="button" @click="resetModelSelection" aria-label="پاک کردن انتخاب مدل"
                            class="absolute left-2 top-1/2 -translate-y-1/2 rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-primary"><x-heroicon-o-x-mark
                                class="h-4 w-4" /></button><input
                            type="hidden" name="brand_id" x-model="selectedBrandId"><input type="hidden"
                            name="phone_model_id" x-model="selectedModelId">
                        <div x-show="open && !selectedModelId" x-cloak
                            class="search-suggestions-panel absolute inset-x-0 top-full z-30 mt-2 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white p-2 shadow-xl">
                            <div x-show="!query.trim() && recentSearches.length" x-cloak class="space-y-1"><div class="flex items-center justify-between px-3 pb-1 pt-2"><p class="text-[11px] font-black text-slate-400">جستجوهای اخیر</p><button type="button" @click="clearRecentSearches()" class="text-[11px] font-bold text-primary">پاک کردن همه</button></div><template x-for="recent in recentSearches" :key="`home-recent-${recent.createdAt}-${recent.params}`"><div class="search-suggestion-row flex items-center gap-1 rounded-lg px-2 py-1 hover:bg-primary-50 dark:hover:bg-primary/10"><button type="button" @click="selectRecentSearch(recent)" class="flex min-w-0 flex-1 items-center gap-3 truncate py-2 text-right text-sm font-bold text-neutral dark:text-white"><x-heroicon-o-magnifying-glass class="h-5 w-5 shrink-0 text-slate-500" /><span class="truncate" x-text="recent.label"></span></button><button type="button" @click.stop.prevent="continueRecentSearch(recent)" aria-label="ادامه جستجوی اخیر" class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button></div></template></div>
                            <div x-show="loading" class="px-3 py-3 text-xs text-slate-500">در حال جستجو...</div>
                            <template x-if="!loading && suggestions.correction"><div class="search-suggestion-row flex items-center justify-between gap-3 rounded-lg px-3 py-2 text-sm text-neutral dark:text-white"><button type="button" @click="applyCorrection" class="min-w-0 flex-1 truncate text-right font-bold"><span>منظورتان:</span> <span class="text-primary" x-html="highlightSuggestion(suggestions.correction)"></span></button><span class="shrink-0 text-[11px] text-slate-400">اصلاح جستجو</span></div></template>
                            <template x-if="!loading && suggestions.families.length">
                                <div><p class="px-3 pb-1 pt-2 text-[11px] font-bold text-slate-400">خانواده محصول</p><template x-for="family in suggestions.families" :key="'home-family-' + family.id"><div class="search-suggestion-row flex items-center gap-1 rounded-lg px-2 py-1 hover:bg-primary-50 dark:hover:bg-primary/10"><button type="button" data-search-option="true" aria-selected="false" @click="completeCatalogSearch(family)" class="min-w-0 flex-1 truncate py-2 text-right text-sm font-bold text-neutral dark:text-white"><span x-html="highlightSuggestion(family.label)"></span><span x-show="family.secondary" x-text="` · ${family.secondary}`" class="mr-1 text-xs font-medium text-slate-400"></span><span x-show="family.count" x-text="formatSuggestionCount(family.count)" class="mr-2 text-[11px] font-medium text-slate-400"></span></button><button type="button" @click.stop.prevent="completeCatalogSuggestion(family)" aria-label="ادامه با خانواده محصول" class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button></div></template></div>
                            </template>
                            <template x-if="!loading && suggestions.series.length">
                                <div><p class="px-3 pb-1 pt-2 text-[11px] font-bold text-slate-400">سری‌ها</p><template x-for="series in suggestions.series" :key="'home-series-' + series.id"><div class="search-suggestion-row flex items-center gap-1 rounded-lg px-2 py-1 hover:bg-primary-50 dark:hover:bg-primary/10"><button type="button" data-search-option="true" aria-selected="false" @click="completeCatalogSearch(series)" class="min-w-0 flex-1 truncate py-2 text-right text-sm font-bold text-neutral dark:text-white"><span x-html="highlightSuggestion(series.label)"></span><span x-show="series.secondary" x-text="` · ${series.secondary}`" class="mr-1 text-xs font-medium text-slate-400"></span><span x-show="series.count" x-text="formatSuggestionCount(series.count)" class="mr-2 text-[11px] font-medium text-slate-400"></span></button><button type="button" @click.stop.prevent="completeCatalogSuggestion(series)" aria-label="ادامه با سری محصول" class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button></div></template></div>
                            </template>
                            <template x-if="!loading && suggestions.attributes.length">
                                <div><p class="px-3 pb-1 pt-2 text-[11px] font-bold text-slate-400">ویژگی‌ها</p><template x-for="attribute in suggestions.attributes" :key="'home-attribute-' + attribute.id"><div class="search-suggestion-row flex items-center gap-1 rounded-lg px-2 py-1 hover:bg-primary-50 dark:hover:bg-primary/10"><button type="button" data-search-option="true" aria-selected="false" @click="selectSuggestion(attribute)" class="min-w-0 flex-1 truncate py-2 text-right text-sm font-bold text-neutral dark:text-white"><span x-html="highlightSuggestion(attribute.label)"></span><span x-show="attribute.secondary" x-text="` · ${attribute.secondary}`" class="mr-1 text-xs font-medium text-slate-400"></span><span x-show="attribute.count" x-text="formatSuggestionCount(attribute.count)" class="mr-2 text-[11px] font-medium text-slate-400"></span></button><button type="button" @click.stop.prevent="continueSuggestion(attribute)" aria-label="ادامه با ویژگی" class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button></div></template></div>
                            </template>
                            <template x-if="!loading && suggestions.brands.length">
                                <div>
                                    <p class="px-3 pb-1 pt-2 text-[11px] font-bold text-slate-400">برندها</p><template
                                        x-for="brand in suggestions.brands" :key="'home-brand-' + brand.id"><div
                                            class="search-suggestion-row flex items-center gap-1 rounded-lg px-2 py-1 hover:bg-primary-50 dark:hover:bg-primary/10"><button
                                                type="button" data-search-option="true" aria-selected="false" @click="completeCatalogSearch(brand)"
                                                class="min-w-0 flex-1 truncate py-2 text-right text-sm font-bold text-neutral dark:text-white"><span
                                                    x-html="highlightSuggestion(brand.label)"></span><span x-show="brand.secondary"
                                                    x-text="` · ${brand.secondary}`"
                                                    class="mr-1 text-xs font-medium text-slate-400"></span><span x-show="brand.count" x-text="formatSuggestionCount(brand.count)" class="mr-2 text-[11px] font-medium text-slate-400"></span></button><button
                                                type="button" @click.stop.prevent="completeCatalogSuggestion(brand)" aria-label="ادامه با پیشنهاد برند"
                                                class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button>
                                        </div></template>
                                </div>
                            </template><template x-if="!loading && suggestions.models.length">
                                <div>
                                    <p class="px-3 pb-1 pt-2 text-[11px] font-bold text-slate-400">مدل‌ها</p><template
                                        x-for="model in suggestions.models" :key="'home-model-' + model.id"><div
                                            class="search-suggestion-row flex items-center gap-1 rounded-lg px-2 py-1 hover:bg-primary-50 dark:hover:bg-primary/10"><button
                                                type="button" data-search-option="true" aria-selected="false" @click="completeCatalogSearch(model)"
                                                class="min-w-0 flex-1 truncate py-2 text-right text-sm font-bold text-neutral dark:text-white"><span
                                                    x-html="highlightSuggestion(model.label)"></span><span x-show="model.brand"
                                                    x-text="` · ${model.brand}`"
                                                    class="mr-1 text-xs font-medium text-slate-400"></span><span
                                                    x-show="model.secondary" x-text="` · ${model.secondary}`"
                                                    class="mr-1 text-xs font-medium text-slate-400"></span><span x-show="model.count" x-text="formatSuggestionCount(model.count)" class="mr-2 text-[11px] font-medium text-slate-400"></span></button><button
                                                type="button" @click.stop.prevent="completeCatalogSuggestion(model)" aria-label="ادامه با پیشنهاد مدل"
                                                class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button>
                                        </div></template>
                                </div>
                            </template>
                            <div x-show="!loading && query.trim().length >= 2 && !suggestions.families.length && !suggestions.series.length && !suggestions.attributes.length && !suggestions.brands.length && !suggestions.models.length"
                                class="px-3 py-3 text-xs text-slate-500">موردی پیدا نشد.</div>
                        </div>
                        <div x-show="open && selectedModelId && searchWizardEnabled" x-cloak
                            class="search-suggestions-panel absolute inset-x-0 top-full z-30 mt-2 rounded-xl border border-slate-200 bg-white p-3 shadow-xl">
                            <div x-show="attributesLoading" class="px-2 py-2 text-xs text-slate-500">در حال بارگذاری
                                ویژگی‌های موجود...</div>
                            <template x-if="!attributesLoading && independentAttributeSuggestions().length">
                                <div class="mb-3 border-b border-slate-100 pb-2 dark:border-slate-700">
                                    <p class="px-2 pb-2 text-[11px] font-black text-slate-400">پیشنهادهای مطابق متن</p>
                                    <div class="space-y-1">
                                        <template x-for="suggestion in independentAttributeSuggestions()" :key="`home-independent-${suggestion.id}`">
                                            <div class="search-suggestion-row flex items-center gap-1 rounded-lg px-2 py-2 hover:bg-primary-50 dark:hover:bg-primary/10">
                                                <button type="button" @click="completeCatalogSearch({ type: 'attribute', attribute: suggestion.attribute, value: suggestion.value })" class="min-w-0 flex-1 truncate text-right text-sm font-bold text-neutral dark:text-white"><span x-text="suggestion.label"></span></button>
                                                <button type="button" @click.stop.prevent="continueFreeAttributeSuggestion(suggestion)" aria-label="ادامه با ویژگی مستقل" class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary hover:bg-primary-100">↗</button>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </template>
                            <template x-if="!attributesLoading && currentQuickAttribute()">
                                <div>
                                    <p class="px-2 pb-2 text-[11px] font-black text-slate-400"><span x-text="currentQuickAttribute().name"></span> را انتخاب کنید</p>
                                    <div class="space-y-1">
                                        <template x-if="hasQuickSelection()"><div class="search-suggestion-row flex items-center gap-1 border-b border-slate-100 px-2 py-2 dark:border-slate-700"><button type="button" @click="completeCatalogSearch({ type: 'current' })" class="min-w-0 flex-1 truncate text-right text-sm font-bold text-neutral dark:text-white"><span x-text="quickDisplayQuery()"></span></button><button type="button" @click="continueCurrentQuickStage()" aria-label="ادامه مرحله ویژگی" class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button></div></template>
                                        <template x-for="option in quickOptionsForAttribute(currentQuickAttribute())" :key="`home-quick-${currentQuickAttribute().id}-${option}`">
                                            <div class="search-suggestion-row flex items-center gap-1 border-b border-slate-100 px-2 py-2 hover:bg-primary-50 dark:border-slate-700 dark:hover:bg-primary/10"><button type="button" @click="completeCatalogSearch({ type: 'attribute', attribute: currentQuickAttribute(), value: option })" class="min-w-0 flex-1 truncate text-right text-sm font-bold text-neutral dark:text-white"><span x-show="currentQuickAttribute().slug === 'color'" class="ml-2 inline-block h-3.5 w-3.5 rounded-full border border-slate-300 align-middle" :style="`background-color: ${window.listingColorHex?.[option] || '#94a3b8'}`"></span><span x-text="quickDisplayQuery(currentQuickAttribute(), option)"></span></button><button type="button" @click.stop.prevent="selectQuickAttribute(currentQuickAttribute(), option); searchMode = true; open = true; refocusSearchInput()" aria-label="ادامه با این ویژگی" class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary hover:bg-primary-100">↗</button></div>
                                        </template>
                                    </div>
                                </div>
                            </template>
                            <button x-show="quickStep === 'done'" type="button" @click="quickStageIndex = 0; syncQuickStage(); open = true"
                                class="w-full rounded-lg bg-primary-50 px-3 py-2 text-xs font-bold text-primary">تغییر مراحل انتخاب</button>
                        </div>
                    </div>
                    <button x-show="!searchMode" x-cloak type="button" @click="openLocationPicker" aria-haspopup="dialog"
                        class="relative flex h-10 w-[86px] min-w-0 flex-row-reverse items-center justify-center gap-1 rounded-full border border-slate-200 bg-white px-2 text-xs font-black text-slate-700 shadow-sm transition hover:border-primary/40 hover:text-primary focus-visible:ring-2 focus-visible:ring-primary dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 sm:w-56"><x-heroicon-o-map-pin
                            class="h-5 w-5 shrink-0 text-primary" /><span class="max-w-[2.75rem] truncate sm:max-w-none sm:overflow-visible sm:text-clip"
                            x-text="locationLabel">همه ایران</span><x-heroicon-o-chevron-down class="h-4 w-4 shrink-0 text-slate-400" /></button>
                </div>
                <template x-for="attribute in quickAttributes()" :key="`home-hidden-attribute-${attribute.id}`">
                    <input type="hidden" :name="`filters[${attribute.id}]`" x-model="filters[attribute.id]">
                </template>
            </form>

            <template x-teleport="body">
            <div x-show="locationModalOpen" x-cloak x-transition.opacity
                class="pointer-events-none fixed inset-0 z-[9999] flex items-start justify-center bg-slate-950/30 px-2 pt-24 backdrop-blur-[1px]">
                <div x-show="locationModalOpen" x-transition @click.outside="closeLocationPicker()" role="dialog"
                    aria-modal="true" aria-labelledby="home-location-title"
                    class="pointer-events-auto relative flex h-[min(34rem,calc(100dvh-6rem))] min-h-0 w-[min(24rem,calc(100vw-1rem))] flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
                    <span aria-hidden="true" class="absolute -top-2 left-24 h-4 w-4 rotate-45 border-l border-t border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900"></span>
                    <div class="relative flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-4 dark:border-slate-700">
                        <button x-show="locationStep === 'provinces'" type="button" @click="closeLocationPicker()" aria-label="بستن"
                            class="rounded-xl p-2 text-slate-500 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-primary"><x-heroicon-o-x-mark class="h-5 w-5" /></button>
                        <button x-show="locationStep === 'cities'" x-cloak type="button" @click="goBackToProvinces()" aria-label="بازگشت به استان‌ها"
                            class="rounded-xl p-2 text-slate-500 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-primary"><x-heroicon-o-arrow-right class="h-5 w-5" /></button>
                        <h3 id="home-location-title" class="text-base font-black text-neutral dark:text-white">انتخاب موقعیت<span class="sr-only">کجا جستجو کنیم؟</span></h3>
                        <span class="sr-only">محدوده جستجو</span>
                        <span class="w-9"></span>
                    </div>
                    <div x-ref="locationScroll" class="min-h-0 flex-1 touch-pan-y overflow-y-auto overscroll-contain px-4 pb-4" style="scrollbar-gutter: stable;">
                        <div class="relative mt-4">
                            <x-heroicon-o-magnifying-glass class="pointer-events-none absolute right-3 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" />
                            <input type="search" x-model="locationSearchQuery" @input="searchLocations" autocomplete="off" aria-label="جستجوی استان یا شهر"
                                placeholder="جستجوی استان یا شهر" class="public-input w-full rounded-xl pr-10 pl-10">
                            <button x-show="locationSearchQuery" x-cloak type="button" @click="locationSearchQuery = ''; searchLocations()" aria-label="پاک کردن جستجو"
                                class="absolute left-2 top-1/2 -translate-y-1/2 rounded-lg p-1 text-slate-400 hover:bg-slate-100"><x-heroicon-o-x-mark class="h-4 w-4" /></button>
                        </div>
                        <div x-show="recentLocationSearches.length && locationSearchQuery.length < 2" x-cloak class="mt-3 rounded-xl border border-slate-100 bg-slate-50/70 p-3 dark:border-slate-700 dark:bg-slate-800/50">
                            <p class="mb-2 text-xs font-black text-slate-500 dark:text-slate-400">جستجوهای اخیر موقعیت مکانی</p>
                            <div class="flex flex-wrap gap-2"><template x-for="entry in recentLocationSearches" :key="'recent-location-' + entry.createdAt"><button type="button" @click="selectRecentLocation(entry)" class="rounded-full border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-neutral hover:border-primary hover:text-primary dark:border-slate-700 dark:bg-slate-900 dark:text-white" x-text="entry.label"></button></template></div>
                        </div>
                        <div x-show="provinceId" x-cloak class="mt-3 flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-2 py-2 dark:border-slate-700 dark:bg-slate-900">
                            <button type="button" @click="scrollLocationSelection(1)" aria-label="حرکت به سمت چپ" class="shrink-0 rounded-lg p-1 text-slate-500 hover:bg-slate-100 hover:text-primary dark:hover:bg-slate-800">‹</button>
                            <div x-ref="locationSelectionScroller" class="flex min-w-0 flex-1 gap-1.5 overflow-x-auto whitespace-nowrap px-1 [scrollbar-width:none]"><button type="button" @click="selectAllIran()" class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-primary-50 px-2.5 py-1.5 text-[11px] font-black text-primary dark:bg-primary/10"><span x-text="provinces.find((province) => String(province.id) === String(provinceId))?.name || 'استان انتخابی'"></span><span>×</span></button><template x-for="city in selectedLocationCities()" :key="'selector-city-' + city.id"><button type="button" @click="toggleCity(city.id)" class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-slate-100 px-2.5 py-1.5 text-[11px] font-bold text-neutral hover:bg-error/10 hover:text-error dark:bg-slate-800 dark:text-white"><span x-text="city.name"></span><span class="text-error">×</span></button></template></div>
                            <button type="button" @click="scrollLocationSelection(-1)" aria-label="حرکت به سمت راست" class="shrink-0 rounded-lg p-1 text-slate-500 hover:bg-slate-100 hover:text-primary dark:hover:bg-slate-800">›</button>
                        </div>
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
                    <div class="border-t border-slate-100 bg-white px-4 pb-[calc(1rem+env(safe-area-inset-bottom))] pt-3 dark:border-slate-700 dark:bg-slate-900"><button type="button" @click="confirmLocation" class="w-full rounded-xl bg-primary px-4 py-3 text-sm font-black text-white shadow-sm transition hover:bg-primary-600 focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2">اعمال موقعیت</button></div>
                </div>
            </div>
            </template>
        </div>

        <div>
            <div data-drag-scroll class="flex cursor-grab select-none snap-x snap-mandatory gap-3 overflow-x-auto pb-2 scrollbar-thin">
                @foreach ($popularBrands as $brand)
                    @if ($brand->is_active)
                        <a href="{{ route('listings.index', ['brand_id' => $brand->id]) }}"
                            class="group w-28 shrink-0 snap-start rounded-lg border border-slate-200 bg-white p-3 text-center shadow-sm transition hover:-translate-y-1 hover:shadow-md">
                            <div class="mx-auto mb-2 h-11 w-11 overflow-hidden rounded-xl bg-white transition group-hover:scale-105">
                                <img src="{{ $brand->featuredImageUrl() }}" alt="{{ $brand->name }}" loading="lazy"
                                    class="h-full w-full object-contain">
                            </div>
                            <span class="text-xs font-black text-neutral">{{ $brand->name }}</span>
                        </a>
                    @else
                        <div aria-disabled="true" class="w-28 shrink-0 snap-start cursor-not-allowed rounded-lg border border-slate-200 bg-slate-100 p-3 text-center opacity-60 grayscale">
                            <div class="mx-auto mb-2 h-11 w-11 overflow-hidden rounded-xl bg-white">
                                <img src="{{ $brand->featuredImageUrl() }}" alt="{{ $brand->name }}" loading="lazy"
                                    class="h-full w-full object-contain">
                            </div>
                            <span class="text-xs font-black text-slate-700">{{ $brand->name }}</span>
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
        @foreach (['کاهش قیمت' => $priceDrops, 'قیمت‌های تازه به‌روزشده' => $recentPriceUpdates] as $sectionTitle => $sectionListings)
            @if ($sectionListings->isNotEmpty())
                <section class="space-y-3">
                    <h2 class="text-lg font-black text-neutral">{{ $sectionTitle }}</h2>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($sectionListings as $listing)
                            <a href="{{ route('listings.show', $listing) }}" class="rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-900">
                                <h3 class="truncate text-sm font-bold">{{ $listing->title }}</h3>
                                <p class="mt-1 text-sm font-black text-primary">
                                    {{ \App\Support\PersianNumber::format($listing->price) }} تومان
                                    @if ($listing->previous_price > $listing->price)
                                        <del class="mr-2 text-xs font-normal text-slate-500">{{ \App\Support\PersianNumber::format($listing->previous_price) }}</del>
                                    @endif
                                </p>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach
        <div>
            @include('home.partials.latest-listings', [
                'latestListings' => $latestListings,
                'paginationMode' => $paginationMode,
            ])
        </div>
        <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex items-center gap-3">
                <div class="rounded-lg bg-secondary/10 p-3 text-secondary"><x-heroicon-o-shield-check
                        class="h-6 w-6" /></div>
                <div>
                    <h3 class="font-bold text-neutral">خرید و فروش امن‌تر</h3>
                    <p class="mt-1 text-xs leading-6 text-slate-500">آگهی‌ها پیش از انتشار توسط تیم ما بررسی می‌شوند تا
                        تجربه مطمئن‌تری داشته باشید.</p>
                </div>
            </div>
        </div>
    </section>
</x-app-layout>
