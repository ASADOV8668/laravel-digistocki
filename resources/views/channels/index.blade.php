<x-app-layout title="کشف کانال‌های فروشگاه‌ها">
    <section class="chat-page mx-auto w-full max-w-3xl space-y-5 px-4 pb-28 pt-5 sm:px-6">
        <header class="chat-glass rounded-2xl p-5">
            <p class="text-xs font-bold text-primary">کانال‌های فروشگاهی</p>
            <h1 class="mt-1 text-2xl font-black text-neutral dark:text-white">کشف کانال‌ها</h1>
            <p class="mt-2 text-sm leading-7 text-slate-600 dark:text-slate-300">اطلاعیه‌ها، موجودی و لیست قیمت فروشگاه‌هایی را که دنبال می‌کنید ببینید.</p>
            <form method="GET" action="{{ route('channels.index') }}" class="mt-4 flex gap-2">
                <label for="channel-search" class="sr-only">جست‌وجوی کانال</label>
                <input id="channel-search" type="search" name="q" value="{{ $term }}" maxlength="120" placeholder="نام فروشگاه، شناسه، شهر یا محصول..." class="profile-glass-field min-w-0 flex-1 rounded-xl px-4 py-3 text-sm">
                <button class="rounded-xl bg-primary px-4 text-sm font-bold text-white">جست‌وجو</button>
            </form>
        </header>

        <div class="space-y-3">
            @forelse ($channels as $channel)
                <article class="chat-glass flex min-w-0 items-center gap-3 rounded-2xl p-4">
                    <a href="{{ route('channels.show', $channel->slug) }}" class="flex min-w-0 flex-1 items-center gap-3">
                        <span class="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-primary/10 text-primary">
                            @if ($channel->image_path)<img src="{{ asset('storage/'.$channel->image_path) }}" alt="تصویر {{ $channel->name }}" class="h-full w-full object-cover">@else<x-heroicon-o-megaphone class="h-6 w-6" />@endif
                        </span>
                        <span class="min-w-0">
                            <span class="block truncate font-black text-neutral dark:text-white">{{ $channel->name }}</span>
                            <span class="mt-1 block truncate text-xs text-slate-500">{{ $channel->storefront?->name }} · @{{ $channel->slug }}</span>
                            <span class="mt-1 block truncate text-xs text-slate-500">{{ collect([$channel->storefront?->city?->name, $channel->storefront?->province?->name])->filter()->implode('، ') ?: 'مکان ثبت نشده' }} · {{ \App\Support\PersianNumber::digits($channel->members_count) }} عضو</span>
                        </span>
                    </a>
                    @auth
                        @if ($channel->is_member)
                            <form method="POST" action="{{ route('channels.leave', $channel->slug) }}">@csrf @method('DELETE')<button class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-bold text-slate-600 dark:border-slate-700 dark:text-slate-200">خروج</button></form>
                        @else
                            <form method="POST" action="{{ route('channels.join', $channel->slug) }}">@csrf<button class="rounded-xl bg-primary px-3 py-2 text-xs font-bold text-white">عضویت</button></form>
                        @endif
                    @else
                        <a href="{{ route('login') }}" class="rounded-xl bg-primary px-3 py-2 text-xs font-bold text-white">ورود و عضویت</a>
                    @endauth
                </article>
            @empty
                <div class="chat-glass rounded-2xl px-5 py-14 text-center">
                    <x-heroicon-o-magnifying-glass class="mx-auto h-9 w-9 text-slate-400" />
                    <h2 class="mt-3 font-black text-neutral dark:text-white">کانالی پیدا نشد</h2>
                    <p class="mt-2 text-sm text-slate-500">عبارت دیگری جست‌وجو کنید یا بعداً دوباره سر بزنید.</p>
                </div>
            @endforelse
        </div>
        @if ($channels->hasPages())<div>{{ $channels->links() }}</div>@endif
    </section>
</x-app-layout>
