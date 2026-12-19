@props(['value' => ''])

<div x-data="storeLicenseDateWheel" data-today="{{ \App\Support\PersianDate::format(now()) }}">
    <div x-ref="fields" x-show="!ready">
        <x-persian-date-select name="business_license_expires_at" :value="$value" :required="true" class="public-select" />
    </div>
    <button type="button" x-cloak x-show="ready" @click="open()"
        class="public-select flex items-center justify-between gap-2 px-3 py-2 text-sm" aria-haspopup="dialog">
        <span x-text="displayDate"></span>
        <x-heroicon-o-calendar-days class="h-5 w-5 shrink-0 text-primary" />
    </button>
    <dialog x-ref="dialog" class="store-date-dialog" aria-label="انتخاب تاریخ پایان جواز">
        <div class="space-y-3">
            <h2 class="text-center text-base font-bold">تاریخ اتمام اعتبار جواز کسب</h2>
            <p class="text-center text-xs text-slate-500">ستون‌ها را به بالا و پایین بکشید.</p>
            <div class="store-date-wheels" dir="rtl">
                <div class="store-date-highlight" aria-hidden="true"></div>
                <template x-for="column in columns" :key="column.key">
                    <div class="store-date-wheel-column" :data-column="column.key" role="listbox" tabindex="0"
                        :aria-label="column.label" @keydown.arrow-up.prevent="step(column.key, -1)"
                        @keydown.arrow-down.prevent="step(column.key, 1)"
                        @scroll.debounce.120ms="onScroll(column.key, $el)">
                        <template x-for="option in options(column.key)" :key="option.value">
                            <button type="button" tabindex="-1" role="option" class="store-date-wheel-option"
                                :aria-selected="String(selection[column.key]) === String(option.value)"
                                @click="choose(column.key, option.value)" x-text="option.label"></button>
                        </template>
                    </div>
                </template>
            </div>
            <div class="flex justify-between gap-3">
                <button type="button" class="mobile-button border border-slate-300" @click="$refs.dialog.close()">انصراف</button>
                <button type="button" class="mobile-button bg-primary text-white" @click="save()">تأیید تاریخ</button>
            </div>
        </div>
    </dialog>
</div>
