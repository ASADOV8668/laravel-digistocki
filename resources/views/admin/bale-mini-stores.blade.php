@extends('admin.bale-mini-layout')

@section('content')
    <h2 class="text-lg font-black text-slate-900 dark:text-white">درخواست‌های فروشگاه در انتظار بررسی</h2>
    @forelse ($stores as $store)
        <article class="admin-card space-y-3 break-words p-4">
            <h3 class="font-black text-slate-900">{{ $store->name }}</h3>
            <a class="font-bold text-primary" href="{{ route('admin.storefronts.show', $store) }}">مشاهده و بررسی در پنل</a>
        </article>
    @empty
        <p class="admin-card p-4 text-slate-600">درخواست فروشگاهی در انتظار بررسی نیست.</p>
    @endforelse
    @include('admin.partials.bale-mini-pagination', ['items' => $stores])
@endsection
