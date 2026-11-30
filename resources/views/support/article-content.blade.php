@php
    $fileRoute = $preview ? 'admin.support.articles.file' : 'support.articles.file';
    $cover = $article->cover ? route($fileRoute, [$article, 'cover']) : null;
    $inline = $article->inline_image ? route($fileRoute, [$article, 'inline_image']) : null;
    $attachment = $article->attachment ? route($fileRoute, [$article, 'attachment']) : null;
    $videoPath = $article->video_url ? parse_url($article->video_url, PHP_URL_PATH) : null;
    $body = strtr($article->body, array_filter([
        '(support-inline-image)' => $inline ? '('.$inline.')' : null,
        '(support-attachment)' => $attachment ? '('.$attachment.')' : null,
        '(support-video)' => $article->video_url ? '(<'.str_replace(['<', '>'], ['%3C', '%3E'], $article->video_url).'>)' : null,
    ]));
@endphp
<article class="space-y-4 rounded-lg border bg-white p-5 dark:border-slate-700 dark:bg-slate-900">
    <h1 class="text-2xl font-black">{{ $article->title }}</h1>
    <p class="text-sm text-slate-500">
        ایجاد {{ \App\Support\PersianDate::format($article->created_at) }}
        · ویرایش {{ \App\Support\PersianDate::format($article->updated_at) }}
    </p>
    @if ($article->description)
        <p>{{ $article->description }}</p>
    @endif
    @if ($cover)
        <img src="{{ $cover }}" alt="{{ $article->title }}" class="max-h-96 w-full rounded-lg object-contain">
    @endif
    <div class="space-y-3 overflow-x-auto break-words leading-8 [&_a]:text-primary [&_a]:underline [&_h2]:text-xl [&_h2]:font-bold [&_img]:max-w-full [&_ol]:list-decimal [&_ul]:list-disc [&_ul]:ps-5 [&_table]:border-collapse [&_td]:border [&_td]:p-2 [&_th]:border [&_th]:p-2">
        {!! \Illuminate\Support\Str::markdown($body, ['html_input' => 'strip', 'allow_unsafe_links' => false], [new \League\CommonMark\Extension\Table\TableExtension]) !!}
    </div>
    @if ($article->video_url)
        @if ($videoPath && preg_match('/\.(mp4|webm|ogv)$/i', $videoPath))
            <video controls preload="none" class="max-h-96 w-full rounded-lg" src="{{ $article->video_url }}"></video>
        @endif
        <a class="block font-bold text-primary" href="{{ $article->video_url }}" rel="noreferrer">تماشای ویدئوی آموزشی</a>
    @endif
    @if ($attachment)
        <a class="block font-bold text-primary" href="{{ $attachment }}">دانلود فایل پیوست</a>
    @endif
</article>
