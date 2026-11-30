<nav class="admin-card flex flex-wrap gap-3 p-4 text-sm font-bold text-primary" aria-label="صندوق کار مدیران">
    <a href="{{ route('admin.bale.mini.queue') }}" @if (request()->routeIs('admin.bale.mini.queue')) aria-current="page" @endif>
        آگهی‌ها ({{ $inbox['listings'] }})
    </a>
    <a href="{{ route('admin.bale.mini.reports') }}" @if (request()->routeIs('admin.bale.mini.reports')) aria-current="page" @endif>
        گزارش‌ها ({{ $inbox['reports'] }})
    </a>
    <a href="{{ route('admin.bale.mini.stores') }}" @if (request()->routeIs('admin.bale.mini.stores')) aria-current="page" @endif>
        فروشگاه‌ها ({{ $inbox['stores'] }})
    </a>
</nav>
