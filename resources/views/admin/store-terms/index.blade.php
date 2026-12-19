<x-admin-layout title="شرایط و قوانین فروشگاه‌ها">
    <x-slot name="header"><h1 class="text-xl font-black text-neutral">شرایط و قوانین فروشگاه‌ها</h1></x-slot>
    <section class="mx-auto max-w-4xl space-y-5">
        <x-admin.feedback />
        @php($editable = $draft ?? $current)
        <div class="admin-card space-y-4 p-5">
            <h2 class="font-black">پیش‌نویس قوانین</h2>
            <form method="POST" action="{{ route('admin.storefronts.terms.draft') }}" class="space-y-3">
                @csrf @method('PUT')
                <label class="block text-sm">عنوان <input name="title" required maxlength="255" class="public-input mt-1" value="{{ old('title', $editable?->title) }}"></label>
                <label class="block text-sm">متن قوانین <textarea name="body" required rows="12" maxlength="60000" class="public-input mt-1">{{ old('body', $editable?->body) }}</textarea></label>
                <input type="hidden" name="reaccept_required" value="0">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="reaccept_required" value="1" class="public-check" @checked(old('reaccept_required', $editable?->reaccept_required))> پذیرش مجدد برای فروشگاه‌های موجود لازم باشد</label>
                <button class="mobile-button bg-primary text-white">ذخیره پیش‌نویس</button>
            </form>
            @if ($draft)
                <form method="POST" action="{{ route('admin.storefronts.terms.publish') }}" class="space-y-2 border-t pt-4">
                    @csrf
                    <input type="hidden" name="version_id" value="{{ $draft->id }}">
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="confirm" value="1" required class="public-check"> انتشار نسخه {{ $draft->version }} را تأیید می‌کنم</label>
                    <button class="mobile-button bg-primary text-white">انتشار قوانین</button>
                </form>
            @endif
            @if ($errors->any())
                <ul class="text-sm text-error" role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            @endif
        </div>
        <div class="admin-card space-y-3 p-5">
            <h2 class="font-black">تاریخچه نسخه‌ها</h2>
            @foreach ($versions as $version)
                <details class="rounded-lg border p-3">
                    <summary class="cursor-pointer">نسخه {{ $version->version }} · {{ $version->published_at ? $version->published_at->format('Y/m/d H:i') : 'پیش‌نویس' }} · {{ $version->title }}</summary>
                    <p class="mt-3 whitespace-pre-line text-sm">{{ $version->body }}</p>
                </details>
            @endforeach
        </div>
        <div class="admin-card space-y-3 p-5">
            <h2 class="font-black">سوابق پذیرش</h2>
            @forelse ($acceptances as $acceptance)
                <p class="text-sm">{{ $acceptance->user?->name }} · نسخه {{ $acceptance->version?->version }} · {{ $acceptance->accepted_at->format('Y/m/d H:i') }}</p>
            @empty
                <p class="text-sm text-slate-500">هنوز پذیرشی ثبت نشده است.</p>
            @endforelse
            {{ $acceptances->links() }}
        </div>
    </section>
</x-admin-layout>
