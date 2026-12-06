<div x-data="{ supportOpen: @js(request()->routeIs('admin.support.*')) }">
    <button type="button" @click="supportOpen = sidebarCollapsed || !supportOpen; sidebarCollapsed = false" :aria-expanded="supportOpen"
        title="مدیریت راهنما و پشتیبانی" aria-label="مدیریت راهنما و پشتیبانی" aria-controls="admin-support-menu"
        class="menu-item w-full {{ request()->routeIs('admin.support.*') ? 'menu-item-active' : 'menu-item-inactive' }}">
        <x-heroicon-o-lifebuoy class="h-5 w-5 shrink-0" />
        <span x-show="!sidebarCollapsed">مدیریت راهنما و پشتیبانی</span>
    </button>
    <div id="admin-support-menu" x-cloak x-show="supportOpen && !sidebarCollapsed" class="space-y-1 pe-2 ps-4">
        @foreach (\App\Http\Controllers\Admin\SupportController::SECTIONS as $key => $label)
            @php
                $routeName = match ($key) {
                    'tickets' => 'admin.support.tickets.index',
                    'reports', 'settings' => 'admin.support.'.$key,
                    default => 'admin.support.content.index',
                };
                $active = $routeName === 'admin.support.content.index'
                    ? request()->route('section') === $key || ($key === 'articles' && request()->routeIs('admin.support.articles.*'))
                    : request()->routeIs('admin.support.'.$key, 'admin.support.'.$key.'.*');
            @endphp
            <a href="{{ route($routeName, $routeName === 'admin.support.content.index' ? ['section' => $key] : []) }}"
                class="menu-item {{ $active ? 'menu-item-active' : 'menu-item-inactive' }}" @if ($active) aria-current="page" @endif>
                {{ $label }}
            </a>
        @endforeach
    </div>
</div>
