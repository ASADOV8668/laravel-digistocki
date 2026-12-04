@if ($errors->any())
    <ul role="alert" class="space-y-1 rounded-lg bg-red-50 p-4 text-sm text-red-800">
        @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif
@if ((!request()->routeIs('admin.support.*') || !auth()->user()?->isAdmin()) && session('status'))
    <p role="status" class="rounded-lg bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('status') }}</p>
@endif
