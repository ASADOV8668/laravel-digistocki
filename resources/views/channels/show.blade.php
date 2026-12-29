<x-app-layout :title="$channel->name">
    <section class="chat-page mx-auto w-full max-w-3xl space-y-5 px-4 pb-28 pt-5 sm:px-6">
        <header class="chat-glass rounded-2xl p-4 sm:p-5">
            <div class="flex items-center gap-3">
                <a href="{{ route('channels.index') }}" class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/70 text-slate-600 dark:bg-slate-900/60 dark:text-slate-200" aria-label="بازگشت"><x-heroicon-o-arrow-right class="h-5 w-5" /></a>
                <span class="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-primary/10 text-primary">
                    @if ($channel->image_path)<img src="{{ asset('storage/'.$channel->image_path) }}" alt="تصویر {{ $channel->name }}" class="h-full w-full object-cover">@else<x-heroicon-o-megaphone class="h-6 w-6" />@endif
                </span>
                <div class="min-w-0 flex-1">
                    <h1 class="truncate text-lg font-black text-neutral dark:text-white">{{ $channel->name }}</h1>
                    <p class="truncate text-xs text-slate-500">{{ $channel->storefront->name }} · @{{ $channel->slug }} · {{ \App\Support\PersianNumber::digits($channel->members()->count()) }} عضو</p>
                </div>
            </div>
            @if ($channel->group?->is_active)
                <a href="{{ route('channels.groups.show', $channel->slug) }}" class="mt-3 flex items-center justify-between gap-3 rounded-xl border border-primary/15 bg-primary/5 p-3 transition hover:bg-primary/10">
                    <span class="flex min-w-0 items-center gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-primary/10 text-primary">@if ($channel->group->image_path)<img src="{{ asset('storage/'.$channel->group->image_path) }}" alt="" class="h-full w-full object-cover">@else<x-heroicon-o-user-group class="h-5 w-5" />@endif</span>
                        <span class="min-w-0"><span class="block truncate text-sm font-black text-neutral dark:text-white">گروه گفت‌وگوی {{ $channel->group->name }}</span><span class="block text-xs text-slate-500">{{ \App\Support\PersianNumber::digits($channel->group->memberships_count) }} عضو</span></span>
                    </span>
                    <span class="shrink-0 rounded-lg bg-primary px-3 py-2 text-xs font-bold text-white">مشاهدهٔ گروه</span>
                </a>
            @endif
            @if ($channel->description)<p class="mt-3 text-sm leading-7 text-slate-600 dark:text-slate-300">{{ $channel->description }}</p>@endif
            <div class="mt-4 flex flex-wrap gap-2">
                @auth
                    @if ($membership)
                        <form method="POST" action="{{ route('channels.leave', $channel->slug) }}">@csrf @method('DELETE')<button class="rounded-xl border border-slate-300 px-4 py-2 text-xs font-bold text-slate-700 dark:border-slate-700 dark:text-slate-200">خروج از کانال</button></form>
                        <form method="POST" action="{{ route('channels.notifications.toggle', $channel->slug) }}">@csrf @method('PATCH')<button class="rounded-xl bg-primary/10 px-4 py-2 text-xs font-bold text-primary">{{ $membership->pivot->notifications_muted ? 'فعال‌کردن اعلان' : 'بی‌صداکردن' }}</button></form>
                    @else
                        <form method="POST" action="{{ route('channels.join', $channel->slug) }}">@csrf<button class="rounded-xl bg-primary px-4 py-2 text-xs font-bold text-white">عضویت در کانال</button></form>
                    @endif
                @else
                    <a href="{{ route('login') }}" class="rounded-xl bg-primary px-4 py-2 text-xs font-bold text-white">ورود برای عضویت</a>
                @endauth
            </div>
            @auth
                <details class="mt-4 rounded-xl border border-white/60 bg-white/30 p-3 text-xs dark:border-white/10 dark:bg-slate-950/20">
                    <summary class="cursor-pointer font-bold text-slate-600 dark:text-slate-300">گزارش کانال</summary>
                    <form method="POST" action="{{ route('channels.reports.store', $channel->slug) }}" class="mt-3 space-y-2">@csrf
                        <label class="sr-only" for="channel-report-reason">دلیل گزارش کانال</label><select id="channel-report-reason" name="reason" required class="public-select rounded-lg"><option value="">انتخاب دلیل</option><option value="spam">هرزنامه</option><option value="fraud">محتوای گمراه‌کننده یا تقلب</option><option value="unsafe">محتوای نامناسب</option><option value="copyright">حقوق مالکیت محتوا</option><option value="other">سایر</option></select>
                        <textarea name="details" maxlength="1500" rows="2" class="profile-glass-field rounded-lg" placeholder="توضیح اختیاری"></textarea><button class="rounded-lg bg-error/10 px-3 py-2 font-bold text-error">ارسال گزارش</button>
                    </form>
                </details>
            @endauth
        </header>

        <div class="space-y-4">
            @forelse ($posts as $post)
                <article class="chat-glass overflow-hidden rounded-2xl p-4">
                    <div class="flex items-center justify-between gap-3 text-xs text-slate-500">
                        <span class="font-bold">{{ $post->is_pinned ? '📌 سنجاق‌شده · ' : '' }}{{ $post->author?->name ?: $channel->storefront->name }}</span>
                        <time datetime="{{ $post->published_at->toIso8601String() }}">{{ \App\Support\PersianNumber::digits(\App\Support\PersianDate::format($post->published_at, 'Y/m/d H:i')) }}</time>
                    </div>
                    @if ($post->body)<p class="mt-3 whitespace-pre-line break-words text-sm leading-7 text-slate-800 dark:text-slate-100">{{ $post->body }}</p>@endif
                    @if ($post->image_path)<img src="{{ asset('storage/'.$post->image_path) }}" alt="تصویر پست کانال" loading="lazy" class="mt-3 max-h-[34rem] w-full rounded-xl bg-slate-100 object-contain">@endif
                    @if ($post->products->isNotEmpty())
                        <div class="mt-3 space-y-2">
                            @foreach ($post->products as $product)
                                @php($listing = $product->listing)
                                <div class="flex min-w-0 items-center gap-3 rounded-xl border border-white/60 bg-white/40 p-3 dark:border-white/10 dark:bg-slate-950/20">
                                    @if ($listing?->primaryImage?->displayUrl(true))<img src="{{ $listing->primaryImage->displayUrl(true) }}" alt="" class="h-12 w-12 shrink-0 rounded-lg object-cover">@endif
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-bold text-neutral dark:text-white">{{ $product->listing_title }}</p>
                                        <p class="mt-1 text-xs text-slate-500">قیمت هنگام انتشار: {{ $product->price_on_request_at_publish ? 'تماس بگیرید' : ($product->price_at_publish ? \App\Support\PersianNumber::digits(number_format($product->price_at_publish)).' تومان' : 'ثبت نشده') }}</p>
                                        @if ($listing && ($listing->price !== $product->price_at_publish || $listing->price_on_request !== $product->price_on_request_at_publish))
                                            <p class="mt-1 text-xs font-bold text-primary">قیمت فعلی: {{ $listing->price_on_request ? 'تماس بگیرید' : ($listing->price ? \App\Support\PersianNumber::digits(number_format($listing->price)).' تومان' : 'ثبت نشده') }}</p>
                                        @endif
                                    </div>
                                    @if ($listing && $listing->status->value === 'approved' && ! $listing->is_user_disabled)<a href="{{ route('listings.show', $listing) }}" class="shrink-0 rounded-lg bg-primary/10 px-3 py-2 text-xs font-bold text-primary">مشاهده</a>@else<span class="shrink-0 text-[10px] text-slate-400">{{ $listing ? 'ناموجود' : 'آگهی حذف شده' }}</span>@endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                    @auth
                        <details class="mt-4 border-t border-slate-200/60 pt-3 text-xs dark:border-slate-700/60">
                            <summary class="cursor-pointer font-bold text-slate-500">گزارش این پست</summary>
                            <form method="POST" action="{{ route('channels.posts.reports.store', [$channel->slug, $post->id]) }}" class="mt-3 space-y-2">@csrf
                                <label class="sr-only" for="post-report-reason-{{ $post->id }}">دلیل گزارش پست</label><select id="post-report-reason-{{ $post->id }}" name="reason" required class="public-select rounded-lg"><option value="">انتخاب دلیل</option><option value="spam">هرزنامه</option><option value="fraud">محتوای گمراه‌کننده یا تقلب</option><option value="unsafe">محتوای نامناسب</option><option value="copyright">حقوق مالکیت محتوا</option><option value="other">سایر</option></select>
                                <textarea name="details" maxlength="1500" rows="2" class="profile-glass-field rounded-lg" placeholder="توضیح اختیاری"></textarea><button class="rounded-lg bg-error/10 px-3 py-2 font-bold text-error">ارسال گزارش</button>
                            </form>
                        </details>
                    @endauth
                </article>
            @empty
                <div class="chat-glass rounded-2xl p-12 text-center text-sm text-slate-500">هنوز پستی در این کانال منتشر نشده است.</div>
            @endforelse
        </div>
        @if ($posts->hasPages())<div>{{ $posts->links() }}</div>@endif
    </section>
</x-app-layout>
