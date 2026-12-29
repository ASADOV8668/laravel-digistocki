<x-app-layout :title="$group->name">
    <section class="chat-page mx-auto flex w-full max-w-3xl flex-col gap-4 px-4 pb-8 pt-5 sm:px-6">
        <header class="chat-glass space-y-3 rounded-2xl p-4 sm:p-5">
            <div class="flex items-center gap-3">
                <a href="{{ route('channels.show', $channel->slug) }}" class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/70 text-slate-600 dark:bg-slate-900/60 dark:text-slate-200" aria-label="بازگشت به کانال"><x-heroicon-o-arrow-right class="h-5 w-5" /></a>
                <span class="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-primary/10 text-primary">@if ($group->image_path)<img src="{{ asset('storage/'.$group->image_path) }}" alt="تصویر {{ $group->name }}" class="h-full w-full object-cover">@else<x-heroicon-o-user-group class="h-6 w-6" />@endif</span>
                <div class="min-w-0 flex-1"><h1 class="truncate text-lg font-black text-neutral dark:text-white">{{ $group->name }}</h1><p class="truncate text-xs text-slate-500">{{ $channel->storefront->name }} · {{ \App\Support\PersianNumber::digits($group->memberships()->count()) }} عضو</p></div>
            </div>
            @if ($group->description)<p class="text-sm leading-7 text-slate-600 dark:text-slate-300">{{ $group->description }}</p>@endif
            @if ($group->rules)
                <details class="rounded-xl border border-white/50 bg-white/35 p-3 text-xs dark:border-white/10 dark:bg-slate-950/20">
                    <summary class="cursor-pointer font-bold text-slate-600 dark:text-slate-300">قوانین گروه</summary>
                    <p class="mt-2 whitespace-pre-line leading-6 text-slate-500">{{ $group->rules }}</p>
                </details>
            @endif
            @if ($membership)
                <div class="flex flex-wrap gap-2">
                    @unless ($membership->pivot->is_banned)
                        <form method="POST" action="{{ route('channels.groups.notifications.toggle', $channel->slug) }}">@csrf @method('PATCH')<button class="rounded-xl bg-primary/10 px-4 py-2 text-xs font-bold text-primary">{{ $membership->pivot->notifications_muted ? 'فعال‌کردن اعلان گروه' : 'بی‌صداکردن گروه' }}</button></form>
                        <form method="POST" action="{{ route('channels.groups.leave', $channel->slug) }}">@csrf @method('DELETE')<button class="rounded-xl border border-slate-300 px-4 py-2 text-xs font-bold text-slate-600 dark:border-slate-700 dark:text-slate-300">خروج از گروه</button></form>
                    @endunless
                </div>
                @if ($membership->pivot->is_banned)<p class="rounded-xl bg-error/10 p-3 text-xs font-bold text-error">عضویت شما در این گروه مسدود شده است.</p>@elseif ($membership->pivot->is_restricted)<p class="rounded-xl bg-amber-500/10 p-3 text-xs font-bold text-amber-700 dark:text-amber-300">ارسال پیام برای شما در این گروه محدود شده است.</p>@endif
            @else
                <form method="POST" action="{{ route('channels.groups.join', $channel->slug) }}">@csrf<button class="rounded-xl bg-primary px-4 py-2 text-xs font-bold text-white">عضویت در گروه گفت‌وگو</button></form>
            @endif
        </header>

        <div class="flex flex-col gap-3">
            @forelse ($messages as $message)
                <article class="chat-glass rounded-2xl p-4">
                    <div class="flex items-center justify-between gap-3">
                        <span class="truncate text-xs font-black text-neutral dark:text-white">{{ $message->user?->name ?? 'کاربر حذف‌شده' }} @if ($message->is_pinned)<span class="text-primary">· سنجاق‌شده</span>@endif</span>
                        <time class="shrink-0 text-[10px] text-slate-500" datetime="{{ $message->created_at->toIso8601String() }}">{{ \App\Support\PersianNumber::digits(\App\Support\PersianDate::format($message->created_at, 'Y/m/d H:i')) }}</time>
                    </div>
                    @if ($message->body)<p class="mt-2 whitespace-pre-line break-words text-sm leading-7 text-slate-800 dark:text-slate-100">{{ $message->body }}</p>@endif
                    @if ($message->image_path)<img src="{{ asset('storage/'.$message->image_path) }}" alt="تصویر ارسال‌شده در گروه" loading="lazy" class="mt-3 max-h-[34rem] w-full rounded-xl bg-slate-100 object-contain">@endif
                    @if (auth()->id() === $message->user_id || $channel->isManagedBy(auth()->user()))
                        <div class="mt-3 flex flex-wrap gap-2 border-t border-slate-200/50 pt-3 dark:border-slate-700/50">
                            @if ($channel->isManagedBy(auth()->user()))<form method="POST" action="{{ route('channels.groups.messages.pin', [$channel->slug, $message->id]) }}">@csrf @method('PATCH')<button class="rounded-lg bg-primary/10 px-3 py-2 text-[11px] font-bold text-primary">{{ $message->is_pinned ? 'برداشتن سنجاق' : 'سنجاق پیام' }}</button></form>@endif
                            <form method="POST" action="{{ route('channels.groups.messages.destroy', [$channel->slug, $message->id]) }}" onsubmit="return confirm('این پیام حذف شود؟')">@csrf @method('DELETE')<button class="rounded-lg bg-error/10 px-3 py-2 text-[11px] font-bold text-error">حذف پیام</button></form>
                        </div>
                    @endif
                </article>
            @empty
                <div class="chat-glass rounded-2xl p-10 text-center text-sm text-slate-500">گفت‌وگو را شروع کنید.</div>
            @endforelse
        </div>
        @if ($messages->hasPages())<div>{{ $messages->links() }}</div>@endif

        @if ($membership && ! $membership->pivot->is_banned && ! $membership->pivot->is_restricted)
            <form method="POST" action="{{ route('channels.groups.messages.store', $channel->slug) }}" enctype="multipart/form-data" class="chat-composer chat-glass space-y-3 rounded-2xl p-3">@csrf
                <label for="group-message-body" class="sr-only">پیام گروه</label>
                <textarea id="group-message-body" name="body" rows="2" maxlength="3000" class="profile-glass-field block min-h-14 w-full resize-y rounded-xl px-4 py-3 text-sm leading-6" placeholder="پیام خود را بنویسید..."></textarea>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label class="cursor-pointer rounded-lg bg-white/50 px-3 py-2 text-xs font-bold text-slate-600 dark:bg-slate-900/50 dark:text-slate-300">پیوست تصویر<input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="sr-only"></label>
                    <button class="rounded-xl bg-primary px-5 py-2.5 text-xs font-black text-white">ارسال پیام</button>
                </div>
            </form>
        @endif
    </section>
</x-app-layout>
