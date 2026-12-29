<x-app-layout title="گفتگوها">
    <section class="chat-page mx-auto w-full max-w-3xl space-y-5 px-4 pb-28 pt-5 sm:px-6">
        <header class="chat-glass rounded-2xl p-4 sm:p-5">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="text-xs font-bold text-primary">ارتباط در دیجی‌استوکی</p>
                    <h1 class="mt-1 text-2xl font-black text-neutral dark:text-white">گفتگوها</h1>
                </div>
                <span class="rounded-full bg-primary/10 px-3 py-1 text-xs font-bold text-primary" aria-label="پیام‌های خوانده‌نشده">
                    {{ \App\Support\PersianNumber::digits($unreadCount) }} خوانده‌نشده
                </span>
            </div>
            <form method="GET" action="{{ route('chats.index') }}" class="mt-4 flex gap-2">
                <label for="chat-search" class="sr-only">جست‌وجوی گفتگوها</label>
                <input id="chat-search" name="q" type="search" value="{{ $term }}" maxlength="120" placeholder="جست‌وجوی نام، آگهی یا پیام..."
                    class="profile-glass-field min-w-0 flex-1 rounded-xl px-4 py-3 text-sm">
                <button class="rounded-xl bg-primary px-4 text-sm font-bold text-white transition hover:bg-primary-600">جست‌وجو</button>
            </form>
        </header>

        @if ($joinedChannels->isNotEmpty() || config('store_channels.enabled'))
            <section class="space-y-3" aria-labelledby="joined-channels-title">
                <div class="flex items-center justify-between">
                    <h2 id="joined-channels-title" class="text-lg font-black text-neutral dark:text-white">کانال‌های عضو شده</h2>
                    <a href="{{ route('channels.index') }}" class="text-xs font-bold text-primary">کشف کانال‌ها</a>
                </div>
                @if ($joinedChannels->isNotEmpty())
                    <div class="flex gap-3 overflow-x-auto pb-2">
                        @foreach ($joinedChannels as $channel)
                            <a href="{{ route('channels.show', $channel->slug) }}" class="chat-glass flex min-w-48 items-center gap-3 rounded-xl p-3">
                                <span class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-primary/10 text-primary">
                                    @if ($channel->image_path)
                                        <img src="{{ asset('storage/'.$channel->image_path) }}" alt="" class="h-full w-full object-cover">
                                    @else
                                        <x-heroicon-o-megaphone class="h-5 w-5" />
                                    @endif
                                </span>
                                <span class="min-w-0 flex-1"><span class="block truncate text-sm font-black text-neutral dark:text-white">{{ $channel->name }}</span><span class="block truncate text-[11px] text-slate-500">{{ $channel->storefront?->name }}</span></span>
                                @if ($channel->unread_posts_count > 0)<span class="flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-primary px-1.5 text-[9px] font-black text-white">{{ \App\Support\PersianNumber::digits($channel->unread_posts_count) }}</span>@endif
                            </a>
                        @endforeach
                    </div>
                @else
                    <a href="{{ route('channels.index') }}" class="chat-glass block rounded-xl px-4 py-3 text-sm font-bold text-primary">کانال فروشگاه‌ها را پیدا و دنبال کنید</a>
                @endif
            </section>
        @endif

        @if ($joinedGroups->isNotEmpty())
            <section class="space-y-3" aria-labelledby="joined-store-groups-title">
                <h2 id="joined-store-groups-title" class="text-lg font-black text-neutral dark:text-white">گروه‌های فروشگاه</h2>
                <div class="chat-glass overflow-hidden rounded-2xl">
                    @foreach ($joinedGroups as $groupMembership)
                        @php
                            $group = $groupMembership->group;
                        @endphp
                        <a href="{{ route('channels.groups.show', $group->channel->slug) }}" class="flex min-w-0 items-center gap-3 border-b border-white/60 p-4 transition last:border-b-0 hover:bg-primary/5 dark:border-white/10 dark:hover:bg-white/5">
                            <span class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-primary/10 text-primary">
                                @if ($group->image_path)
                                    <img src="{{ asset('storage/'.$group->image_path) }}" alt="" class="h-full w-full object-cover">
                                @else
                                    <x-heroicon-o-user-group class="h-5 w-5" />
                                @endif
                            </span>
                            <span class="min-w-0 flex-1"><span class="block truncate text-sm font-black text-neutral dark:text-white">{{ $group->name }}</span><span class="block truncate text-xs text-slate-500">{{ $group->channel->storefront?->name }}</span></span>
                            @if ($groupMembership->unread_messages_count > 0)
                                <span class="flex h-6 min-w-6 shrink-0 items-center justify-center rounded-full bg-primary px-2 text-[10px] font-black text-white">{{ \App\Support\PersianNumber::digits($groupMembership->unread_messages_count) }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="space-y-3" aria-labelledby="private-chats-title">
            <div class="flex items-center justify-between gap-3">
                <h2 id="private-chats-title" class="text-lg font-black text-neutral dark:text-white">گفتگوهای خصوصی</h2>
                <span class="text-xs text-slate-500 dark:text-slate-400">{{ \App\Support\PersianNumber::digits($conversations->total()) }} گفتگو</span>
            </div>
            <div class="chat-glass overflow-hidden rounded-2xl">
                @forelse ($conversations as $conversation)
                    @php
                        $listing = $conversation->listing;
                        $other = $conversation->buyer_id === auth()->id() ? $conversation->seller : $conversation->buyer;
                        $imageRecord = $listing?->primaryImage ?: $listing?->images?->first();
                        $image = $imageRecord?->displayUrl(true);
                    @endphp
                    <a href="{{ route('chats.show', $conversation) }}" class="flex min-w-0 items-center gap-3 border-b border-white/60 p-4 transition last:border-b-0 hover:bg-primary/5 dark:border-white/10 dark:hover:bg-white/5">
                        <div class="h-14 w-14 shrink-0 overflow-hidden rounded-xl bg-slate-100 dark:bg-slate-800">
                            <img src="{{ $image ?: asset('images/listing-placeholder.svg') }}" alt="" class="h-full w-full object-cover" loading="lazy">
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="truncate font-black text-neutral dark:text-white">{{ $other?->storefront?->name ?: ($other?->name ?: ($listing?->title ?? 'گفتگو')) }}</h3>
                                @if ($conversation->latestMessage)
                                    <time class="shrink-0 text-[10px] text-slate-500" datetime="{{ $conversation->latestMessage->created_at->toIso8601String() }}">{{ \App\Support\PersianNumber::digits(\App\Support\PersianDate::format($conversation->latestMessage->created_at, 'H:i')) }}</time>
                                @endif
                            </div>
                            <p class="mt-1 truncate text-xs text-slate-500 dark:text-slate-400">{{ $listing?->title ?? 'آگهی حذف‌شده' }}</p>
                            <p class="mt-1 truncate text-sm text-slate-600 dark:text-slate-300">{{ $conversation->latestMessage?->body ?: ($conversation->latestMessage ? 'تصویر ارسال شد' : 'شروع گفتگو') }}</p>
                        </div>
                        @if ($conversation->unread_count > 0)
                            <span class="flex h-6 min-w-6 shrink-0 items-center justify-center rounded-full bg-primary px-2 text-[10px] font-black text-white">{{ \App\Support\PersianNumber::digits($conversation->unread_count) }}</span>
                        @else
                            <x-heroicon-o-chevron-left class="h-5 w-5 shrink-0 text-slate-400" />
                        @endif
                    </a>
                @empty
                    <div class="flex flex-col items-center justify-center px-6 py-16 text-center">
                        <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-primary/10 text-primary"><x-heroicon-o-chat-bubble-left-right class="h-7 w-7" /></span>
                        <h3 class="mt-4 font-black text-neutral dark:text-white">{{ $term !== '' ? 'گفتگویی با این جست‌وجو پیدا نشد' : 'هنوز گفتگویی ندارید' }}</h3>
                        <p class="mt-2 text-sm leading-6 text-slate-500 dark:text-slate-400">از صفحهٔ آگهی می‌توانید گفتگوی خصوصی را آغاز کنید.</p>
                    </div>
                @endforelse
            </div>
            @if ($conversations->hasPages())<div>{{ $conversations->links() }}</div>@endif
        </section>
    </section>
</x-app-layout>
