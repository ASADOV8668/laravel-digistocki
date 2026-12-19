<x-admin-layout title="بایگانی آگهی‌ها">
    <x-slot name="header"><h2 class="text-xl font-black">بایگانی آگهی‌ها</h2></x-slot>
    <section class="space-y-3">
        <a href="{{ route('admin.listings.index') }}" class="text-primary font-bold">بازگشت به آگهی‌ها</a>
        @forelse ($listings as $listing)
            <article class="admin-card flex flex-wrap items-center justify-between gap-3 p-4">
                <div><p class="font-bold">{{ $listing->title }}</p>
                    <p class="text-xs text-slate-500">{{ $listing->user?->name ?? 'حساب مالک حذف شده' }} · {{ \App\Support\PersianDate::format($listing->deleted_at) }}</p></div>
                    <form method="POST" action="{{ route('admin.listings.restore', $listing->id) }}" class="flex flex-wrap gap-2">@csrf
                        @unless ($listing->user)
                            <input name="user_id" type="number" min="1" required placeholder="شناسه کاربر جدید" class="rounded-lg border px-2 py-1">
                        @endunless
                        <button class="rounded-lg bg-primary px-3 py-2 text-white">بازگردانی برای بررسی</button>
                    </form>
            </article>
        @empty
            <p>آگهی بایگانی‌شده‌ای وجود ندارد.</p>
        @endforelse
        {{ $listings->links() }}
    </section>
</x-admin-layout>
