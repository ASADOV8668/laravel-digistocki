<x-admin-layout :title="$article->title">
    <section class="space-y-4">
        <a class="font-bold text-primary" href="{{ route('admin.support.content.edit', ['articles', $article->id]) }}">ویرایش مقاله و تغییر وضعیت انتشار</a>
        @include('support.article-content', ['preview' => true])
    </section>
</x-admin-layout>
