<x-admin-layout title="مدیریت کاربران">
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
                <span
                    class="flex h-12 w-12 items-center justify-center rounded-2xl bg-info/10 text-info"><x-heroicon-o-users
                        class="h-6 w-6" /></span>
                <div>
                    <h2 class="text-xl font-black text-slate-900">مدیریت کاربران</h2>
                    <p class="mt-1 text-xs text-slate-400">مدیریت نقش و وضعیت حساب</p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <div class="rounded-2xl bg-slate-100 px-4 py-3 text-center"><strong
                        class="block text-lg font-black text-slate-900">{{ number_format($users->total()) }}</strong><span
                        class="text-[11px] font-bold text-slate-500">کاربر در نتایج</span></div><a
                    href="{{ route('admin.users.create') }}"
                    class="inline-flex items-center gap-2 rounded-2xl bg-info px-4 py-3 text-sm font-black text-white shadow-sm transition hover:bg-info/90"><x-heroicon-o-plus
                        class="h-5 w-5" />افزودن کاربر</a>
            </div>
        </div>
    </x-slot>

    <section class="space-y-6">
        @if (session('status'))
            <div class="flex items-center gap-2 rounded-2xl border border-success/15 bg-success/10 px-4 py-3 text-sm font-bold text-success"
                role="status"><x-heroicon-o-check-circle class="h-5 w-5 shrink-0" />{{ session('status') }}</div>
        @endif
        @php
            $userSortLink = static function (string $column) use ($sort, $direction): string {
                $nextDirection = $sort === $column && $direction === 'asc' ? 'desc' : 'asc';

                return route('admin.users.index', array_merge(request()->except('page'), [
                    'sort' => $column,
                    'direction' => $nextDirection,
                ]));
            };
        @endphp
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-3 2xl:grid-cols-6">
            <a href="{{ route('admin.users.index', $cardQuery) }}"
                @if (! $activeOnly && $role === null && $filter === null) aria-current="true" @endif
                @class(['admin-card flex items-center gap-3 p-4 transition hover:ring-2 hover:ring-info/30 focus-visible:ring-2 focus-visible:ring-info', 'ring-2 ring-info' => ! $activeOnly && $role === null && $filter === null])><span
                    class="flex h-10 w-10 items-center justify-center rounded-2xl bg-info/10 text-info"><x-heroicon-o-users
                        class="h-5 w-5" /></span><span><strong
                        class="block text-lg font-black text-slate-900">{{ number_format($userStats['total']) }}</strong><span
                        class="text-[11px] font-bold text-slate-500">کل کاربران</span></span></a>
            <a href="{{ $cardQuery ? route('admin.users.index', $cardQuery + ['active' => '1']) : route('admin.users.index', ['active' => '1']) }}"
                @if ($activeOnly && $role === null) aria-current="true" @endif
                @class(['admin-card flex items-center gap-3 p-4 transition hover:ring-2 hover:ring-success/30 focus-visible:ring-2 focus-visible:ring-success', 'ring-2 ring-success' => $activeOnly && $role === null])><span
                    class="flex h-10 w-10 items-center justify-center rounded-2xl bg-success/10 text-success"><x-heroicon-o-check-circle
                        class="h-5 w-5" /></span><span><strong
                        class="block text-lg font-black text-slate-900">{{ number_format($userStats['active']) }}</strong><span
                        class="text-[11px] font-bold text-slate-500">حساب فعال</span></span></a>
            <a href="{{ $cardQuery ? route('admin.users.index', $cardQuery + ['role' => 'admin']) : route('admin.users.index', ['role' => 'admin']) }}"
                @if ($role === 'admin' || $filter === 'admins') aria-current="true" @endif
                @class(['admin-card flex items-center gap-3 p-4 transition hover:ring-2 hover:ring-accent/30 focus-visible:ring-2 focus-visible:ring-accent', 'ring-2 ring-accent' => $role === 'admin' || $filter === 'admins'])><span
                    class="flex h-10 w-10 items-center justify-center rounded-2xl bg-accent/10 text-accent"><x-heroicon-o-shield-check
                        class="h-5 w-5" /></span><span><strong
                        class="block text-lg font-black text-slate-900">{{ number_format($userStats['admins']) }}</strong><span
                        class="text-[11px] font-bold text-slate-500">مدیر سیستم</span></span></a>
            <a href="{{ $cardQuery ? route('admin.users.index', $cardQuery + ['filter' => 'can_post']) : route('admin.users.index', ['filter' => 'can_post']) }}"
                @if ($filter === 'can_post') aria-current="true" @endif
                @class(['admin-card flex items-center gap-3 p-4 transition hover:ring-2 hover:ring-primary/30 focus-visible:ring-2 focus-visible:ring-primary', 'ring-2 ring-primary' => $filter === 'can_post'])><span
                    class="flex h-10 w-10 items-center justify-center rounded-2xl bg-primary/10 text-primary"><x-heroicon-o-pencil-square
                        class="h-5 w-5" /></span><span><strong
                        class="block text-lg font-black text-slate-900">{{ number_format($userStats['can_post']) }}</strong><span
                        class="text-[11px] font-bold text-slate-500">مجاز به ثبت آگهی</span></span></a>
            <a href="{{ route('admin.users.index', $cardQuery + ['filter' => 'sellers']) }}"
                @if ($filter === 'sellers') aria-current="true" @endif
                @class(['admin-card flex items-center gap-3 p-4 transition hover:ring-2 hover:ring-info/30 focus-visible:ring-2 focus-visible:ring-info', 'ring-2 ring-info' => $filter === 'sellers'])>
                <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-info/10 text-info"><x-heroicon-o-building-storefront class="h-5 w-5" /></span>
                <span><strong class="block text-lg font-black text-slate-900">{{ number_format($userStats['sellers']) }}</strong>
                    <span class="text-[11px] font-bold text-slate-500">کاربران فروشگاهی</span></span>
            </a>
            <a href="{{ route('admin.users.index', $cardQuery + ['filter' => 'regular']) }}"
                @if ($filter === 'regular') aria-current="true" @endif
                @class(['admin-card flex items-center gap-3 p-4 transition hover:ring-2 hover:ring-success/30 focus-visible:ring-2 focus-visible:ring-success', 'ring-2 ring-success' => $filter === 'regular'])>
                <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-success/10 text-success"><x-heroicon-o-user class="h-5 w-5" /></span>
                <span><strong class="block text-lg font-black text-slate-900">{{ number_format($userStats['regular']) }}</strong>
                    <span class="text-[11px] font-bold text-slate-500">کاربران عادی</span></span>
            </a>
        </div>

        <div class="admin-card p-5">
            <div class="mb-4 flex items-center gap-2"><x-heroicon-o-funnel class="h-5 w-5 text-info" />
                <div>
                    <h3 class="text-sm font-black text-slate-900">جستجوی کاربران</h3>
                    <p class="mt-1 text-[11px] text-slate-400">نام، موبایل یا ایمیل را جستجو کنید و نقش موردنظر را فیلتر
                        کنید.</p>
                </div>
            </div>
            <form method="GET" class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_220px_auto]">
                @if ($activeOnly)
                    <input type="hidden" name="active" value="1">
                @endif
                @if ($filter)<input type="hidden" name="filter" value="{{ $filter }}">@endif
                <div class="relative"><x-heroicon-o-magnifying-glass
                        class="pointer-events-none absolute right-3 top-3 h-5 w-5 text-slate-400" /><input
                        name="q" value="{{ request('q') }}" placeholder="نام، موبایل یا ایمیل"
                        class="w-full rounded-xl border-slate-200 py-3 pr-10 text-sm focus:border-info focus:ring-info">
                </div><select name="role"
                    class="rounded-xl border-slate-200 py-3 text-sm focus:border-info focus:ring-info">
                    <option value="">همه نقش‌ها</option>
                    @foreach (\App\Models\User::ADMINISTRABLE_ROLES as $value => $label)
                        <option value="{{ $value }}" @selected(request('role') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <div class="flex gap-2"><button
                        class="flex-1 rounded-xl bg-slate-900 px-5 py-3 text-sm font-bold text-white transition hover:bg-info">اعمال
                        فیلتر</button>
                    @if (request()->hasAny(['q', 'role', 'active', 'filter']))
                        <a href="{{ route('admin.users.index') }}"
                            class="inline-flex items-center justify-center rounded-xl bg-slate-100 px-4 py-3 text-sm font-bold text-slate-600 transition hover:bg-slate-200">پاک‌کردن</a>
                    @endif
                </div>
            </form>
        </div>

        <div class="admin-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-right text-sm">
                    <thead class="border-b border-slate-100 bg-slate-50 text-xs font-black text-slate-500">
                        <tr>
                            <th class="px-5 py-4" aria-sort="{{ $sort === 'name' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                <a href="{{ $userSortLink('name') }}" class="inline-flex items-center gap-1 hover:text-info">کاربر <span aria-hidden="true">{{ $sort === 'name' ? ($direction === 'asc' ? '↑' : '↓') : '↕' }}</span></a>
                            </th>
                            <th class="px-5 py-4" aria-sort="{{ $sort === 'created_at' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                <a href="{{ $userSortLink('created_at') }}" class="inline-flex items-center gap-1 hover:text-info">تاریخ ثبت‌نام <span aria-hidden="true">{{ $sort === 'created_at' ? ($direction === 'asc' ? '↑' : '↓') : '↕' }}</span></a>
                            </th>
                            <th class="px-5 py-4">نقش و وضعیت</th>
                            <th class="px-5 py-4" aria-sort="{{ $sort === 'listings' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                <a href="{{ $userSortLink('listings') }}" class="inline-flex items-center gap-1 hover:text-info">آگهی‌ها <span aria-hidden="true">{{ $sort === 'listings' ? ($direction === 'asc' ? '↑' : '↓') : '↕' }}</span></a>
                            </th>
                            <th class="px-5 py-4 text-left">عملیات</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($users as $user)
                            <tr class="transition hover:bg-slate-50">
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3"><span
                                            class="flex h-11 w-11 items-center justify-center rounded-full bg-info/10 font-black text-info">{{ mb_substr($user->personalDisplayName(), 0, 1) }}</span>
                                        <div>
                                            <p class="font-black text-slate-800">
                                                @if ($user->isSeniorAdmin())
                                                    <x-user-name :user="$user" />
                                                @else
                                                    <a href="{{ route('admin.users.edit', $user) }}" class="transition hover:text-info"><x-user-name :user="$user" /></a>
                                                @endif
                                            </p>
                                            <p class="mt-1 text-xs text-slate-400">
                                                {{ $user->mobile ?: $user->email ?: 'بدون اطلاعات تماس' }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4">
                                    <p class="font-bold text-slate-700">{{ \App\Support\PersianNumber::digits(\App\Support\PersianDate::format($user->created_at)) }}</p>
                                    <p class="mt-1 text-[11px] text-slate-400">{{ \App\Support\PersianNumber::digits(\App\Support\PersianDate::human($user->created_at)) }}</p>
                                </td>
                                <td class="px-5 py-4">
                                    <div class="flex max-w-[190px] flex-wrap gap-1.5"><span
                                            class="rounded-full px-2.5 py-1 text-[10px] font-black {{ $user->isAdmin() ? 'bg-accent/10 text-accent' : 'bg-slate-100 text-slate-600' }}">{{ $user->isSeniorAdmin() ? 'مدیر ارشد' : \App\Models\User::ADMINISTRABLE_ROLES[$user->administrationRole()] }}</span><span
                                            class="rounded-full px-2.5 py-1 text-[10px] font-black {{ $user->is_active ? 'bg-success/10 text-success' : 'bg-error/10 text-error' }}">{{ $user->is_active ? 'فعال' : 'غیرفعال' }}</span><span
                                            class="rounded-full px-2.5 py-1 text-[10px] font-black {{ $user->can_post_listings ? 'bg-info/10 text-info' : 'bg-warning/10 text-warning' }}">{{ $user->can_post_listings ? 'ثبت آگهی مجاز' : 'ثبت آگهی مسدود' }}</span>
                                    </div>
                                </td>
                                <td class="px-5 py-4">
                                    <a href="{{ route('admin.listings.index', ['user_id' => $user->id]) }}"
                                        class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-primary"
                                        title="نمایش آگهی‌های {{ $user->personalDisplayName() }}">
                                        <strong class="text-lg font-black">{{ number_format($user->listings_count) }}</strong>
                                        <span class="text-xs">آگهی</span>
                                    </a>
                                </td>
                                <td class="px-5 py-4">
                                    <div class="flex min-w-[330px] flex-wrap justify-end gap-2"><a
                                            href="{{ route('admin.storefronts.edit', $user) }}"
                                            class="rounded-lg bg-primary/10 px-3 py-2 text-xs font-bold text-primary transition hover:bg-primary/20">فروشگاه</a>
                                        @if (! $user->isSeniorAdmin() && ($user->administrationRole() === 'user' || auth()->user()->isSeniorAdmin()))
                                            <form method="POST" action="{{ route('admin.users.toggle-active', $user) }}">
                                                @csrf @method('PATCH')<button
                                                    class="rounded-lg bg-slate-100 px-3 py-2 text-xs font-bold text-slate-700 transition hover:bg-slate-200">{{ $user->is_active ? 'غیرفعال‌سازی' : 'فعال‌سازی' }}</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.users.toggle-listing-permission', $user) }}">
                                                @csrf @method('PATCH')<button
                                                    class="rounded-lg bg-info/10 px-3 py-2 text-xs font-bold text-info transition hover:bg-info/20">{{ $user->can_post_listings ? 'بستن ثبت آگهی' : 'اجازه ثبت آگهی' }}</button>
                                            </form>
                                            @if (auth()->user()->isSuperAdmin() && $user->isTechnicalAdmin())
                                                <form method="POST" action="{{ route('admin.users.toggle-attribute-delete-permission', $user) }}">
                                                    @csrf @method('PATCH')<button
                                                        class="rounded-lg bg-warning/10 px-3 py-2 text-xs font-bold text-warning transition hover:bg-warning/20">{{ $user->can_delete_attributes ? 'بستن حذف ویژگی' : 'اجازه حذف ویژگی' }}</button>
                                                </form>
                                            @endif
                                            @if (auth()->user()->isSeniorAdmin())
                                                <form method="POST" action="{{ route('admin.users.role.update', $user) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <select name="role" aria-label="نقش {{ $user->personalDisplayName() }}" class="rounded-lg border-slate-200 py-2 text-xs">
                                                        @foreach (\App\Models\User::ADMINISTRABLE_ROLES as $value => $label)
                                                            <option value="{{ $value }}" @selected($user->administrationRole() === $value)>{{ $label }}</option>
                                                        @endforeach
                                                    </select>
                                                    <button class="rounded-lg bg-accent/10 px-3 py-2 text-xs font-bold text-accent">ذخیره نقش</button>
                                                </form>
                                            @endif
                                            @if ($user->listings_count === 0 && ! auth()->user()->is($user))
                                                <form method="POST" action="{{ route('admin.users.destroy', $user) }}"
                                                    onsubmit="return confirm('این کاربر بدون آگهی به‌طور کامل حذف شود؟')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button
                                                        class="rounded-lg bg-error/10 px-3 py-2 text-xs font-bold text-error transition hover:bg-error/20">
                                                        <x-heroicon-o-trash class="inline-block h-4 w-4 align-text-bottom" />
                                                        حذف کاربر
                                                    </button>
                                                </form>
                                            @elseif ($user->listings_count > 0)
                                                <span class="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-3 py-2 text-xs font-bold text-slate-400"
                                                    title="کاربر دارای آگهی است">
                                                    <x-heroicon-o-lock-closed class="h-4 w-4" />
                                                    دارای آگهی
                                                </span>
                                            @endif
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-14 text-center text-sm text-slate-400">کاربری پیدا
                                    نشد.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <x-admin.pagination :paginator="$users" route="admin.users.index" :per-page-options="$perPageOptions" />
    </section>
</x-admin-layout>
