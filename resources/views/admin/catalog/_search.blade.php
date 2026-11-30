<div x-data="catalogAutocomplete()" @click.outside="options = []" @keydown.escape="options = []" class="relative flex-1">
    <x-heroicon-o-magnifying-glass class="pointer-events-none absolute right-3 top-2.5 h-5 w-5 text-slate-400" />
    <input name="q" value="{{ request('q') }}" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}"
        type="search" autocomplete="off" x-ref="query" @input.debounce.250ms="suggest($el)"
        class="w-full rounded-xl border-slate-200 py-2.5 pr-10 text-sm focus:border-accent focus:ring-accent">
    <ul x-show="options.length" x-cloak aria-label="پیشنهادهای جستجو"
        class="absolute inset-x-0 z-40 mt-1 max-h-60 overflow-y-auto rounded-lg border border-slate-200 bg-white p-1 shadow-lg">
        <template x-for="(option, index) in options" :key="index">
            <li><button type="button" @click="choose(option, $refs.query)"
                class="flex w-full items-center justify-between gap-2 rounded-md px-3 py-2 text-right text-sm hover:bg-slate-100 focus:bg-slate-100">
                <span x-text="option.label"></span><span x-text="option.secondary" class="text-xs text-slate-500"></span>
            </button></li>
        </template>
    </ul>
</div>
