<template x-if="!loading && dynamicFacets.length">
    <div class="space-y-[3px]">
        <div x-show="facetContext?.label" class="search-suggestion-row flex items-center gap-1 rounded-lg px-2 py-0.5">
            <button type="button" @click="completeSelectedModelSearch()" class="min-w-0 flex-1 truncate py-1 text-right text-sm font-bold text-neutral focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-slate-400 dark:text-white" x-text="facetContext.label"></button>
        </div>
        <template x-for="facet in dynamicFacets" :key="`search-facet-${facet.id}`">
            <div class="space-y-[3px]">
                <template x-for="value in facet.values" :key="`search-facet-${facet.id}-${value}`">
                    <div class="search-suggestion-row flex items-center gap-1 rounded-lg px-2 py-0.5 hover:bg-primary-50 dark:hover:bg-primary/10">
                        <button type="button" data-search-option="true" aria-selected="false" @click="completeFacetSearch(value)" class="min-w-0 flex-1 truncate py-1 text-right text-sm font-bold text-neutral dark:text-white">
                            <span x-show="facet.slug === 'color'" class="ml-2 inline-block h-3.5 w-3.5 rounded-full border border-slate-300 align-middle" :style="`background-color: ${window.listingColorHex?.[value] || '#94a3b8'}`"></span>
                            <span x-text="facetSearchQuery(value)"></span>
                        </button>
                        <button type="button" @pointerdown.prevent @click.stop.prevent="continueFacetSearch(value)" aria-label="ادامه جستجو با این ویژگی" class="shrink-0 rounded-lg px-2 py-0 text-xl leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button>
                    </div>
                </template>
            </div>
        </template>
    </div>
</template>
