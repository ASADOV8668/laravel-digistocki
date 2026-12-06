<x-admin-layout title="صندوق کار مدیران">
    <section class="space-y-4">
        @include('admin.partials.bale-mini-inbox')
        @if (session('status'))
            <p class="admin-card p-4 font-bold text-success" role="status">{{ session('status') }}</p>
        @endif
        @yield('content')
    </section>
</x-admin-layout>
