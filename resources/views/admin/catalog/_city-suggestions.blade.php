<div x-show="cityQuery.trim()" x-cloak class="mb-2 max-h-32 overflow-y-auto rounded-lg border border-slate-200 p-1">
    <template x-for="city in matchCityOptions(cities, cityQuery)" :key="city.id">
        <button type="button" @click="cityId = String(city.id); cityQuery = ''" x-text="city.name"
            class="block w-full rounded px-2 py-1 text-right text-sm hover:bg-slate-100"></button>
    </template>
    <p x-show="!matchCityOptions(cities, cityQuery).length" class="px-2 py-1 text-xs text-slate-500">شهری پیدا نشد.</p>
</div>
