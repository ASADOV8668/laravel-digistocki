<x-app-layout title="دعوت به کانال خصوصی">
    <section class="chat-page mx-auto w-full max-w-xl px-4 pb-20 pt-8 sm:px-6">
        <article class="chat-glass space-y-4 rounded-2xl p-5 text-center sm:p-7">
            @if ($channel->image_path)
                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($channel->image_path) }}" alt="تصویر {{ $channel->name }}" class="mx-auto h-20 w-20 rounded-2xl object-cover">
            @endif
            <p class="text-xs font-bold text-primary">دعوت به کانال خصوصی فروشگاه</p>
            <h1 class="text-2xl font-black text-neutral dark:text-white">{{ $channel->name }}</h1>
            <p class="text-sm leading-7 text-slate-600 dark:text-slate-300">{{ $channel->description ?: 'با تأیید عضویت، پست‌ها و اطلاعیه‌های این کانال برای شما قابل مشاهده می‌شود.' }}</p>
            <form method="POST" action="{{ route('channels.invite.join', $inviteCode) }}">
                @csrf
                <button class="rounded-xl bg-primary px-6 py-3 text-sm font-black text-white">پذیرفتن دعوت و عضویت</button>
            </form>
        </article>
    </section>
</x-app-layout>
