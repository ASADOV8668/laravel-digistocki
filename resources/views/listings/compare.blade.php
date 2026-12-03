<x-app-layout title="مقایسهٔ آگهی‌ها و مدل گوشی">
    <section x-data class="mx-auto max-w-5xl space-y-4 px-4 py-6" dir="rtl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-xl font-black text-neutral">مقایسهٔ آگهی‌ها و مدل گوشی</h1>
            <div class="flex gap-3 text-sm font-bold text-primary">
                <button type="button" @click="$store.listingCompare.clear(); window.location.assign(@js(route('listings.index')))" >پاک‌کردن انتخاب‌ها</button>
                <a href="{{ route('listings.index') }}">بازگشت به آگهی‌ها</a>
            </div>
        </div>
        @if ($listings->count() !== 2)
            <p class="rounded-lg border border-slate-200 p-4 text-sm">برای مقایسه دقیقاً دو آگهی فعال انتخاب کنید.</p>
        @else
            <div class="overflow-x-auto rounded-lg border border-slate-200">
                <table class="w-full min-w-[32rem] text-right text-sm">
                    <thead><tr><th class="p-3">ویژگی</th>
                        @foreach ($listings as $listing)
                            <th class="p-3 align-top"><a href="{{ route('listings.show', $listing) }}" class="block">
                                <img class="mb-2 h-24 w-full rounded-lg object-cover" src="{{ $listing->primaryImage?->displayUrl(true) ?: asset('images/listing-placeholder.svg') }}" alt="">
                                {{ $listing->title }}</a></th>
                        @endforeach
                    </tr></thead>
                    <tbody class="divide-y divide-slate-200">
                        @foreach ([
                            'brand' => 'برند', 'phone_model' => 'مدل گوشی', 'price' => 'قیمت', 'city' => 'شهر',
                            'storage' => 'حافظه', 'battery_health' => 'سلامت باتری', 'registration_status' => 'رجیستری', 'color' => 'رنگ', 'condition' => 'وضعیت دستگاه'
                        ] as $slug => $label)
                            <tr><th class="p-3">{{ $label }}</th>
                                @foreach ($listings as $listing)
                                    @php
                                        $value = $listing->attributeValues->first(fn ($entry) => $entry->attribute?->slug === $slug);
                                        $display = match ($slug) {
                                            'brand' => $listing->brand?->name ?? $listing->brand?->name_en,
                                            'phone_model' => $listing->phoneModel?->name_fa ?? $listing->phoneModel?->name ?? $listing->phoneModel?->name_en,
                                            'price' => $listing->price_on_request || $listing->price === null ? 'تماس بگیرید' : \App\Support\PersianNumber::format($listing->price).' تومان',
                                            'city' => $listing->city?->name,
                                            default => $value?->value_string ?? $value?->value_integer ?? ($value?->value_boolean === null ? null : ($value->value_boolean ? 'دارد' : 'ندارد')),
                                        };
                                    @endphp
                                    <td class="p-3">{{ $display === null || $display === '' ? '—' : \App\Support\PersianNumber::digits((string) $display).' '.($value?->attribute?->unit ?? '') }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</x-app-layout>
