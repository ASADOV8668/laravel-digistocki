@push('scripts')
    <script>
        (() => {
            const room = document.querySelector('[data-chat-room]');
            if (!room) return;

            const messages = document.getElementById('chat-messages');
            const form = document.getElementById('chat-send-form');
            const error = document.getElementById('chat-error');
            const image = document.getElementById('chat-image');
            const imageName = document.getElementById('chat-image-name');
            const body = document.getElementById('chat-body');
            const conversationsPanel = document.getElementById('chat-conversations-panel');
            const conversationsBackdrop = document.getElementById('chat-conversations-backdrop');
            const conversationsToggle = document.getElementById('chat-toggle-conversations');
            const conversationsClose = document.getElementById('chat-close-conversations');
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
            const visualViewport = window.visualViewport;
            const initialViewportHeight = window.innerHeight;
            let polling = true;
            const initialMessages = messages.querySelectorAll('[data-message-id]');
            let lastMessageId = Number(initialMessages.length ? initialMessages[initialMessages.length - 1].dataset.messageId : 0);

            const syncChatViewport = () => {
                const visibleHeight = visualViewport?.height ?? window.innerHeight;
                room.style.setProperty('--chat-viewport-height', `${visibleHeight}px`);
                document.body.style.setProperty('--chat-viewport-height', `${visibleHeight}px`);
                const keyboardOpen = document.activeElement === body && (visualViewport
                    ? window.innerHeight - visibleHeight > 120
                    : initialViewportHeight - window.innerHeight > 120);
                document.body.classList.toggle('chat-keyboard-open', keyboardOpen);
            };

            const syncSendButton = () => {
                const button = form.querySelector('button[type="submit"]');
                if (button && !button.dataset.submitting) button.disabled = !body.value.trim() && !image.files.length;
            };

            const scrollToBottom = () => {
                messages.scrollTop = messages.scrollHeight;
                document.getElementById('chat-new-messages')?.classList.add('hidden');
            };

            const updateReadReceipts = (readThroughId) => {
                const lastReadMessageId = Number(readThroughId || 0);
                if (!lastReadMessageId) return;

                messages.querySelectorAll('[data-message-read-receipt]').forEach((receipt) => {
                    const messageId = Number(receipt.closest('[data-message-id]')?.dataset.messageId || 0);
                    if (messageId > 0 && messageId <= lastReadMessageId) {
                        receipt.textContent = '✓✓';
                        receipt.setAttribute('aria-label', 'خوانده شده');
                        receipt.classList.remove('text-white/70');
                        receipt.classList.add('text-sky-200');
                    }
                });
            };

            const showError = (message) => {
                error.textContent = message;
                error.classList.remove('hidden');
            };

            const setConversationsOpen = (open) => {
                conversationsPanel?.classList.toggle('hidden', !open);
                conversationsBackdrop?.classList.toggle('hidden', !open);
                conversationsPanel?.setAttribute('aria-hidden', String(!open));
                conversationsToggle?.setAttribute('aria-expanded', String(open));
                document.body.classList.toggle('overflow-hidden', open);
            };

            const refresh = async () => {
                if (!polling || document.hidden) return;
                try {
                    const url = new URL(room.dataset.chatMessagesUrl, window.location.origin);
                    url.searchParams.set('after_id', String(lastMessageId));
                    const response = await fetch(url, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    });
                    if (!response.ok) return;
                    const payload = await response.json();
                    updateReadReceipts(payload.read_through_id);
                    if (payload.html) {
                        const wasNearBottom = messages.scrollHeight - messages.scrollTop - messages.clientHeight < 120;
                        const incoming = document.createElement('template');
                        incoming.innerHTML = payload.html;
                        messages.querySelector('[data-chat-empty-state]')?.remove();
                        messages.insertBefore(incoming.content, document.getElementById('chat-new-messages'));
                        lastMessageId = Number(payload.last_message_id || lastMessageId);
                        if (wasNearBottom) scrollToBottom();
                        else document.getElementById('chat-new-messages')?.classList.remove('hidden');
                    }
                } catch (_) {}
            };

            image.addEventListener('change', () => {
                imageName.textContent = image.files[0]?.name || '';
                imageName.classList.toggle('hidden', !image.files.length);
                syncSendButton();
            });
            body.addEventListener('input', syncSendButton);
            body.addEventListener('focus', syncChatViewport);
            body.addEventListener('blur', () => window.requestAnimationFrame(syncChatViewport));
            visualViewport?.addEventListener('resize', syncChatViewport);
            visualViewport?.addEventListener('scroll', syncChatViewport);
            window.addEventListener('resize', syncChatViewport);
            conversationsToggle?.addEventListener('click', () => {
                setConversationsOpen(conversationsPanel?.classList.contains('hidden'));
            });
            conversationsClose?.addEventListener('click', () => setConversationsOpen(false));
            conversationsBackdrop?.addEventListener('click', () => setConversationsOpen(false));
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') setConversationsOpen(false);
            });

            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                error.classList.add('hidden');
                const button = form.querySelector('button[type="submit"]');
                if (button.disabled) return;
                button.dataset.submitting = '1';
                button.disabled = true;
                try {
                    const response = await fetch(form.action, {
                        method: 'POST',
                        body: new FormData(form),
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
                        credentials: 'same-origin',
                    });
                    const payload = await response.json();
                    if (!response.ok) {
                        showError(payload.message || Object.values(payload.errors || {}).flat()[0] || 'ارسال پیام انجام نشد.');
                        return;
                    }
                    messages.innerHTML = payload.html;
                    lastMessageId = Number(payload.last_message_id || lastMessageId);
                    updateReadReceipts(payload.read_through_id);
                    form.reset();
                    imageName.classList.add('hidden');
                    scrollToBottom();
                } catch (_) {
                    showError('ارتباط با سامانه برقرار نشد. دوباره تلاش کنید.');
                } finally {
                    delete button.dataset.submitting;
                    button.disabled = false;
                    syncSendButton();
                }
            });

            scrollToBottom();
            syncSendButton();
            syncChatViewport();
            document.getElementById('chat-new-messages')?.addEventListener('click', scrollToBottom);
            const timer = window.setInterval(refresh, 5000);
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) refresh();
            });
            window.addEventListener('pagehide', () => {
                polling = false;
                window.clearInterval(timer);
                document.body.classList.remove('chat-keyboard-open');
            }, { once: true });
        })();
    </script>
@endpush

<x-app-layout title="چت با فروشنده">
    <section class="chat-page relative mx-auto grid min-h-0 w-full max-w-md grid-cols-1 gap-0 p-0" dir="rtl"
        data-chat-room
        data-chat-messages-url="{{ route('chats.messages.index', $conversation) }}"
        data-chat-send-url="{{ route('chats.messages.store', $conversation) }}">
        @php
            $listing = $conversation->listing;
            $imageRecord = $listing?->primaryImage ?: $listing?->images?->first();
            $image = $imageRecord?->displayUrl(true);
            $otherUser = (int) $currentUserId === (int) $conversation->buyer_id
                ? $conversation->seller
                : $conversation->buyer;
        @endphp
        <div class="chat-glass flex min-h-0 flex-1 flex-col overflow-hidden rounded-none border-0 bg-transparent shadow-none backdrop-blur-none">
            <div class="chat-glass flex items-center gap-3 rounded-none border-x-0 border-t-0 border-b border-slate-200 bg-white/70 px-4 py-3 dark:border-slate-800 dark:bg-slate-900/70 lg:px-6">
                <button id="chat-toggle-conversations" type="button" aria-label="فهرست گفتگوها" aria-controls="chat-conversations-panel" aria-expanded="false"
                    class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-600 transition hover:bg-primary-50 hover:text-primary dark:bg-slate-800 dark:text-slate-300">
                    <x-heroicon-o-bars-3 class="h-5 w-5" />
                </button>
                <a href="{{ $listing ? route('listings.show', $listing) : route('chats.index') }}"
                    class="flex min-w-0 flex-1 items-center gap-3 rounded-xl p-1 transition hover:bg-slate-50 dark:hover:bg-slate-800">
                    <div class="h-14 w-14 shrink-0 overflow-hidden rounded-xl bg-slate-100 dark:bg-slate-800">
                        <img src="{{ $image ?: asset('images/listing-placeholder.svg') }}"
                            alt="" class="h-full w-full object-cover">
                    </div>
                    <div class="min-w-0">
                        <p class="text-[11px] font-bold text-primary">موضوع گفت‌وگو</p>
                        <h1 class="truncate text-base font-black text-neutral dark:text-white">{{ $listing?->title ?? 'آگهی حذف‌شده' }}</h1>
                        <p class="mt-1 truncate text-xs text-slate-500 dark:text-slate-400">{{ $otherUser?->storefront?->name ?: ($otherUser?->name ?: 'کاربر') }}</p>
                    </div>
                </a>
            </div>

            <div id="chat-messages" class="relative min-h-0 flex-1 space-y-3 overflow-y-auto bg-white/25 px-4 py-5 dark:bg-slate-950/20 lg:px-8 lg:py-6">
                @include('chats.partials.messages', ['messages' => $messages, 'currentUserId' => $currentUserId])
                <button id="chat-new-messages" type="button" class="hidden sticky bottom-3 left-1/2 z-10 mx-auto -translate-x-1/2 rounded-full bg-primary px-4 py-2 text-xs font-bold text-white shadow-lg">
                    پیام جدید · رفتن به آخر گفتگو
                </button>
            </div>

            <form id="chat-send-form" method="POST" action="{{ route('chats.messages.store', $conversation) }}" enctype="multipart/form-data"
                class="chat-composer chat-glass bottom-0 mt-0 rounded-none border-x-0 border-b-0 px-3 py-2 lg:px-4 lg:py-2.5">
                @csrf
                <div class="flex items-end gap-1.5">
                    <label for="chat-image" aria-label="ارسال تصویر"
                        class="inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-xl bg-slate-100 text-slate-600 transition hover:bg-primary-50 hover:text-primary dark:bg-slate-800 dark:text-slate-300">
                        <x-heroicon-o-photo class="h-[18px] w-[18px]" />
                        <input id="chat-image" name="image" type="file" accept="image/jpeg,image/png,image/webp,image/heic,image/heif" class="hidden">
                    </label>
                    <div class="min-w-0 flex-1">
                        <label for="chat-body" class="sr-only">متن پیام</label>
                        <textarea id="chat-body" name="body" rows="1" maxlength="5000" placeholder="پیام خود را بنویسید..."
                            class="profile-glass-field block max-h-32 min-h-11 w-full resize-none overflow-y-auto rounded-xl px-3 py-2 text-sm leading-5"
                            dir="rtl"></textarea>
                        <p id="chat-image-name" class="mt-1 hidden text-[10px] text-slate-400"></p>
                    </div>
                    <button type="submit" aria-label="ارسال پیام"
                        class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary text-white shadow-sm transition hover:bg-primary-600 focus:outline-none focus:ring-4 focus:ring-primary/20">
                        <x-heroicon-o-paper-airplane class="h-[18px] w-[18px] rotate-180" />
                    </button>
                </div>
                <p class="mt-1 text-[9px] leading-4 text-slate-400">ارسال تصویر تا حداکثر {{ \App\Support\PersianNumber::digits(app(\App\Services\SystemOptions::class)->maxImageUploadMb()) }} مگابایت مجاز است.</p>
                <p id="chat-error" class="mt-1 hidden text-xs font-bold text-error"></p>
            </form>
        </div>
        <div id="chat-conversations-backdrop" class="absolute inset-0 z-40 hidden bg-slate-950/35 backdrop-blur-sm" aria-hidden="true"></div>
        <aside id="chat-conversations-panel" class="chat-glass absolute inset-y-0 right-0 z-50 hidden w-[min(88vw,22rem)] min-h-0 overflow-hidden border-0 border-l border-slate-200 bg-slate-50/95 shadow-xl backdrop-blur-xl dark:border-slate-800 dark:bg-slate-900/95" aria-label="فهرست گفتگوهای خصوصی" aria-hidden="false">
            <header class="border-b border-white/50 p-4 dark:border-white/10">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-black text-neutral dark:text-white">گفتگوهای خصوصی</h2>
                    <div class="flex items-center gap-3">
                        <a href="{{ route('chats.index') }}" class="text-xs font-bold text-primary">همهٔ گفتگوها</a>
                        <button id="chat-close-conversations" type="button" aria-label="بستن فهرست گفتگوها" class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-white/80 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                            <x-heroicon-o-x-mark class="h-5 w-5" />
                        </button>
                    </div>
                </div>
                <form method="GET" action="{{ route('chats.index') }}" class="mt-3">
                    <label for="chat-desktop-search" class="sr-only">جست‌وجوی گفتگو</label>
                    <input id="chat-desktop-search" name="q" type="search" maxlength="120" placeholder="جست‌وجوی گفتگو..."
                        class="profile-glass-field w-full rounded-xl px-3 py-2 text-sm">
                </form>
            </header>
            <div class="min-h-0 flex-1 overflow-y-auto">
                @forelse ($conversationList as $listedConversation)
                    @php
                        $listed = $listedConversation->listing;
                        $other = $listedConversation->buyer_id === $currentUserId ? $listedConversation->seller : $listedConversation->buyer;
                        $listedImage = ($listed?->primaryImage ?: $listed?->images?->first())?->displayUrl(true);
                    @endphp
                    <a href="{{ route('chats.show', $listedConversation) }}" @class([
                        'flex min-w-0 items-center gap-3 border-b border-white/50 p-3 transition hover:bg-primary/5 dark:border-white/10 dark:hover:bg-white/5',
                        'bg-primary/10' => $listedConversation->is($conversation),
                    ])>
                        <img src="{{ $listedImage ?: asset('images/listing-placeholder.svg') }}" alt="" class="h-11 w-11 shrink-0 rounded-xl object-cover" loading="lazy">
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-black text-neutral dark:text-white">{{ $other?->storefront?->name ?: ($other?->name ?: 'کاربر') }}</span>
                            <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ $listed?->title ?? 'آگهی حذف‌شده' }}</span>
                            <span class="mt-1 block truncate text-xs text-slate-500 dark:text-slate-400">{{ $listedConversation->latestMessage?->body ?: ($listedConversation->latestMessage ? 'تصویر ارسال شد' : 'شروع گفتگو') }}</span>
                        </span>
                        @if ($listedConversation->unread_count > 0)
                            <span class="flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-primary px-1.5 text-[10px] font-bold text-white">{{ \App\Support\PersianNumber::digits($listedConversation->unread_count) }}</span>
                        @endif
                    </a>
                @empty
                    <p class="p-5 text-center text-sm text-slate-500">هنوز گفتگویی ندارید.</p>
                @endforelse
            </div>
        </aside>
    </section>
</x-app-layout>
