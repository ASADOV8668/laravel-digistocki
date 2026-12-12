<template x-if="!loading && dynamicFacets.length">
    <div class="space-y-[3px]">
        <p x-show="facetContext?.label" class="px-2 pb-0.5 text-[11px] font-bold text-slate-400" x-text="facetContext.label"></p>
        <template x-for="facet in dynamicFacets" :key="`search-facet-${facet.id}`">
            <div class="space-y-[3px]">
                <template x-for="value in facet.values" :key="`search-facet-${facet.id}-${value}`">
                    <div class="search-suggestion-row flex items-center gap-1 rounded-lg px-2 py-0.5 hover:bg-primary-50 dark:hover:bg-primary/10">
                        <button type="button" data-search-option="true" aria-selected="false" @click="completeFacetSearch(value)" class="min-w-0 flex-1 truncate py-1 text-right text-sm font-bold text-neutral dark:text-white">
                            <span x-show="facet.slug === 'color'" class="ml-2 inline-block h-3.5 w-3.5 rounded-full border border-slate-300 align-middle" :style="`background-color: ${window.listingColorHex?.[value] || '#94a3b8'}`"></span>
                            <span x-text="facetSearchQuery(value)"></span>
                        </button>
                        <button type="button" @click.stop.prevent="continueFacetSearch(value)" aria-label="ادامه جستجو با این ویژگی" class="shrink-0 rounded-lg px-2 py-0 text-xl leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button>
                    </div>
                </template>
            </div>
        </template>
    </div>
</template>
