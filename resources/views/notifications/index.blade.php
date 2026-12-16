<x-app-layout title="اعلان‌ها">
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <p class="text-xs font-bold text-primary">به‌روزرسانی‌ها</p>
                <h1 class="mt-1 break-words text-xl font-black text-neutral">اعلان‌ها</h1>
            </div>
            <div class="grid w-full grid-cols-1 gap-2 sm:flex sm:w-auto sm:flex-wrap sm:items-center">
                @if (auth()->user()->unreadNotifications()->exists())
                    <form method="POST" action="{{ route('notifications.read-all') }}" data-notifications-read-all class="w-full sm:w-auto">@csrf
                        @method('PATCH')<button
                            class="inline-flex w-full items-center justify-center gap-1.5 rounded-lg bg-primary/10 px-3 py-2 text-xs font-bold text-primary sm:w-auto"><x-heroicon-o-check
                                class="h-4 w-4" />خواندن همه</button></form>
                @endif
                @if (auth()->user()->notifications()->exists())
                    <form method="POST" action="{{ route('notifications.destroy-all') }}" data-notifications-delete-all class="w-full sm:w-auto">@csrf
                        @method('DELETE')<button
                            class="inline-flex w-full items-center justify-center gap-1.5 rounded-lg bg-error/10 px-3 py-2 text-xs font-bold text-error sm:w-auto"
                            onclick="return confirm('همه اعلان‌ها حذف شوند؟')"><x-heroicon-o-trash class="h-4 w-4" />حذف همه</button>
                    </form>
                @endif
            </div>
        </div>
    </x-slot>
    <section class="space-y-3 px-3 py-4 sm:px-4 sm:py-6">
        @if (session('status'))
            <x-flowbite-alert type="success">{{ session('status') }}</x-flowbite-alert>
        @endif
        @forelse ($notifications as $notification)
            @php($data = $notification->data)
            <article data-notification-id="{{ $notification->id }}"
                class="rounded-lg {{ $notification->read_at ? 'bg-white border border-slate-200' : 'border border-primary/20 bg-primary-50' }} p-3 shadow-sm sm:p-4">
                <div class="flex items-start gap-3"><span
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg {{ $notification->read_at ? 'bg-slate-100 text-slate-400' : 'bg-primary text-white' }}"><x-heroicon-o-bell
                            class="h-5 w-5" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-start justify-between gap-2">
                            <h2 class="min-w-0 break-words font-black text-neutral">{{ $data['title'] ?? 'اعلان سیستم' }}</h2>
                            @if (!$notification->read_at)
                                <span data-notification-unread
                                    class="rounded-full bg-primary px-2 py-1 text-[10px] font-black text-white">جدید</span>
                            @endif
                        </div>
                        <p class="mt-1 break-words text-sm leading-6 text-slate-600">{{ $data['message'] ?? '' }}</p>
                        @if (!empty($data['reason']))
                            <p class="mt-2 rounded-lg bg-white/70 p-2 text-xs text-slate-500">دلیل:
                                {{ $data['reason'] }}</p>
                        @endif
                        <p class="mt-2 text-[11px] text-slate-400">
                            {{ \App\Support\PersianDate::human($notification->created_at) }}
                            ({{ \App\Support\PersianDate::format($notification->created_at) }})</p>
                    </div>
                </div>
                <div class="mt-3 grid grid-cols-1 gap-2 sm:flex sm:flex-wrap sm:items-center">
                    @if (!empty($data['listing_id']) && !empty($data['url']) && ($data['listing_available'] ?? true))
                        <a href="{{ $data['url'] }}"
                            class="w-full rounded-lg bg-neutral px-3 py-2 text-center text-xs font-bold text-white sm:w-auto">مشاهده آگهی</a>
                        @if (($data['status'] ?? null) === 'rejected' && !empty($data['listing_id']))
                            <a href="{{ route('listings.edit', ['listing' => $data['listing_id']]) }}"
                                class="w-full rounded-lg bg-primary px-3 py-2 text-center text-xs font-bold text-white sm:w-auto">ویرایش و ارسال مجدد</a>
                        @endif
                    @elseif (!empty($data['store_id']) && !empty($data['url']))
                        <a href="{{ $data['url'] }}"
                            class="w-full rounded-lg bg-primary px-3 py-2 text-center text-xs font-bold text-white sm:w-auto">
                            {{ ($data['status'] ?? null) === 'rejected' ? 'ویرایش درخواست فروشگاه' : 'مشاهده درخواست فروشگاه' }}
                        </a>
                    @elseif (array_key_exists('listing_available', $data) && !$data['listing_available'])
                        <span class="w-full rounded-lg bg-slate-100 px-3 py-2 text-center text-xs font-bold text-slate-500 sm:w-auto">آگهی دیگر در دسترس نیست</span>
                        @endif @if (!$notification->read_at)
                            <form method="POST" action="{{ route('notifications.read', $notification->id) }}"
                                data-notification-read>@csrf @method('PATCH')<button
                                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-center text-xs font-bold text-slate-600 sm:w-auto">علامت
                                    خوانده‌شده</button></form>
                        @endif
                </div>
            </article>
        @empty
            <div class="rounded-lg border border-dashed border-slate-200 bg-white p-6 text-center shadow-sm sm:p-10"><span
                    class="mx-auto flex h-14 w-14 items-center justify-center rounded-lg bg-primary-50 text-primary"><x-heroicon-o-bell
                        class="h-7 w-7" /></span>
                <h2 class="mt-4 font-black text-neutral">هنوز اعلانی ندارید</h2>
                <p class="mt-2 text-sm leading-6 text-slate-500">وضعیت آگهی‌ها و پیام‌های مهم اینجا نمایش داده می‌شود.
                </p>
            </div>
        @endforelse
        <div class="max-w-full overflow-x-auto">{{ $notifications->links('vendor.pagination.flowbite') }}</div>
    </section>
</x-app-layout>
