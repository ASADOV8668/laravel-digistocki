<x-app-layout :title="$priceList->title">
    <x-slot name="header"><div class="flex flex-wrap items-center gap-3"><a href="{{ route('price-lists.index') }}" class="rounded-xl border border-slate-300/60 px-3 py-2 text-sm font-bold">بازگشت</a><h1 class="text-xl font-black">{{ $priceList->title }}</h1></div></x-slot>
    <main class="mx-auto max-w-3xl space-y-4 px-3 pb-28 pt-4 sm:px-5">
        @if (session('status'))<div class="rounded-2xl bg-emerald-100 p-3 text-sm font-bold text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-200">{{ session('status') }}</div>@endif
        <article class="chat-glass overflow-hidden rounded-[1.7rem]">
            <header class="flex items-center gap-3 border-b border-white/40 px-4 py-4 dark:border-white/10">
                <span class="flex h-12 w-12 items-center justify-center overflow-hidden rounded-2xl bg-primary/10 text-primary">@if($priceList->store->logo_path)<img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($priceList->store->logo_path) }}" alt="لوگوی {{ $priceList->store->name }}" class="h-full w-full object-cover">@else<x-heroicon-o-building-storefront class="h-6 w-6" />@endif</span>
                <div class="min-w-0 flex-1"><a href="{{ route('storefront.show', $priceList->store) }}" class="font-black hover:text-primary">{{ $priceList->store->name }}</a><span class="ms-1 inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-700 dark:text-emerald-300"><x-heroicon-o-check-badge class="h-3.5 w-3.5" />تأییدشده</span><p class="mt-1 text-xs text-slate-500">{{ $priceList->store->city?->name ?? 'شهر ثبت نشده' }} · {{ $priceList->published_at->setTimezone('Asia/Tehran')->format('Y/m/d · H:i') }}</p></div>
                <a href="{{ route('storefront.show', $priceList->store) }}" class="rounded-xl border border-slate-300/60 px-3 py-2 text-xs font-bold">مشاهده فروشگاه</a>
            </header>
            <div class="space-y-3 p-4 sm:p-5">
                @foreach ($priceList->items as $item)
                    <section class="rounded-2xl border border-white/60 bg-white/45 p-4 dark:border-white/10 dark:bg-slate-950/25">
                        <div class="flex flex-wrap items-start justify-between gap-2"><h2 class="font-black">{{ $item->model_name }}</h2><span class="font-black text-primary">{{ $item->price_toman ? \App\Support\PersianNumber::digits(number_format($item->price_toman)).' تومان' : 'قیمت اعلام نشده' }}</span></div>
                        <div class="mt-2 flex flex-wrap gap-2 text-xs">@foreach (collect([$item->storage, $item->ram ? 'RAM '.$item->ram : null, $item->color, $item->battery_health ? 'باتری '.$item->battery_health.'٪' : null, $item->condition === 'used' ? 'استوک' : ($item->condition === 'new' ? 'نو' : null), $item->availability === true ? 'موجود' : ($item->availability === false ? 'ناموجود' : null)])->filter() as $fact)<span class="rounded-full bg-white/70 px-3 py-1.5 dark:bg-slate-800">{{ $fact }}</span>@endforeach</div>
                        @if ($item->description)<p class="mt-3 text-sm leading-7">{{ $item->description }}</p>@endif
                        @if (isset($relatedListings[$item->id]) && $relatedListings[$item->id]->isNotEmpty())
                            <div class="mt-3 flex flex-wrap gap-2">@foreach ($relatedListings[$item->id]->take(3) as $listing)<a href="{{ route('listings.show', $listing) }}" class="rounded-xl border border-primary/30 px-3 py-2 text-xs font-bold text-primary">مشاهده آگهی مرتبط</a>@endforeach</div>
                        @endif
                    </section>
                @endforeach
            </div>
            @can('update', $priceList)
                <form method="POST" action="{{ route('seller.price-lists.update', $priceList) }}" class="border-t border-white/40 p-4 dark:border-white/10">
                    @csrf @method('PATCH')
                    <h2 class="font-black">ویرایش عنوان و توضیحات</h2>
                    <label class="mt-3 block text-xs font-bold">عنوان<input name="title" required maxlength="160" value="{{ $priceList->title }}" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"></label>
                    @foreach($priceList->items as $item)<label class="mt-3 block text-xs font-bold">توضیح {{ $item->model_name }}<input name="items[{{ $item->id }}][description]" maxlength="1000" value="{{ $item->description }}" class="mt-1 w-full rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"></label>@endforeach
                    <button class="mt-3 rounded-xl border border-primary/30 px-4 py-2 text-sm font-bold text-primary">ذخیره اصلاحات سبک</button>
                </form>
            @endcan
            @auth
                @if (auth()->id() !== $priceList->seller_id)
                    <form method="POST" action="{{ route('price-lists.reports.store', $priceList) }}" class="border-t border-white/40 p-4 dark:border-white/10">
                        @csrf<label class="block text-xs font-bold">گزارش این لیست<select name="reason" required class="mt-2 rounded-xl border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900"><option value="incorrect_price">قیمت اشتباه</option><option value="stale">لیست قدیمی</option><option value="misleading">اطلاعات گمراه‌کننده</option><option value="inappropriate">محتوای نامناسب</option><option value="other">سایر موارد</option></select></label><button class="mt-2 rounded-xl border border-slate-300 px-3 py-2 text-xs font-bold">ارسال گزارش</button>
                    </form>
                @endif
            @endauth
        </article>
    </main>
</x-app-layout>
