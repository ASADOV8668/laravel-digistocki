<x-app-layout title="پذیرش قوانین فروشگاه">
    <section class="mx-auto max-w-xl space-y-4 p-4">
        <h1 class="text-xl font-black">{{ $terms->title }}</h1>
        <p class="text-sm text-slate-500">نسخه {{ $terms->version }} · لطفاً قوانین جدید را بررسی کنید.</p>
        <div class="whitespace-pre-line rounded-lg border p-4 text-sm leading-7">{{ $terms->body }}</div>
        <form method="POST" action="{{ route('store-terms.accept') }}" class="space-y-3">
            @csrf
            <input type="hidden" name="version_id" value="{{ $terms->id }}">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="accept_terms" value="1" required class="public-check"> شرایط و قوانین را خوانده‌ام و می‌پذیرم.</label>
            @error('accept_terms')<p class="text-sm text-error">{{ $message }}</p>@enderror
            <button class="mobile-button bg-primary text-white">ثبت پذیرش</button>
        </form>
    </section>
</x-app-layout>
