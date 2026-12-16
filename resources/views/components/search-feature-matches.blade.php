<template x-if="!loading && featureSearch && Number(featureSearch.count) > 0">
    <div class="mb-2 border-b border-slate-100 pb-2 dark:border-slate-700">
        <p class="px-3 pb-1 pt-2 text-[11px] font-black text-slate-400">مدل‌های دارای <span class="text-neutral dark:text-white" x-text="featureSearch.summary"></span></p>
        <button type="button" data-search-option="true" aria-selected="false" @click="completeFeatureSearch()" class="search-suggestion-row flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-right text-sm font-bold text-primary hover:bg-primary-50 dark:hover:bg-primary/10">
            <span x-text="`همهٔ آگهی‌های ${featureSearch.summary}`"></span>
            <span class="shrink-0 text-[11px] font-medium text-slate-500" x-text="formatSuggestionCount(featureSearch.count)"></span>
        </button>
        <template x-for="model in featureSearch.models" :key="`feature-match-model-${model.id}`">
            <div class="search-suggestion-row flex items-center gap-1 rounded-lg px-2 py-1 hover:bg-primary-50 dark:hover:bg-primary/10">
                <button type="button" data-search-option="true" aria-selected="false" @click="completeFeatureModelSearch(model)" class="min-w-0 flex-1 truncate py-2 text-right text-sm font-bold text-neutral dark:text-white">
                    <span x-text="model.search_term"></span>
                    <span x-show="model.brand" x-text="` · ${model.brand}`" class="mr-1 text-xs font-medium text-slate-400"></span>
                    <span class="mr-2 text-[11px] font-medium text-slate-400" x-text="formatSuggestionCount(model.count)"></span>
                </button>
                <button type="button" @pointerdown.prevent @click.stop.prevent="continueFeatureModelSearch(model)" aria-label="ادامه جستجو با این مدل" class="shrink-0 rounded-lg px-2 py-1 text-lg leading-none text-primary transition hover:bg-primary-50 dark:hover:bg-primary/10">↗</button>
            </div>
        </template>
    </div>
</template>
