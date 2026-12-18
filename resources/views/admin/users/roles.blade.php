<x-admin-layout title="تعریف نقش کاربران">
    <x-slot name="header">
        <h2 class="text-xl font-black text-slate-900 dark:text-white">تعریف نقش کاربران</h2>
    </x-slot>

    <section class="space-y-6">
        <x-admin.feedback />
        <div class="grid gap-4 xl:grid-cols-2">
            @foreach ($departments as $key => $label)
                <form method="POST" action="{{ route('admin.roles.update', $key) }}" class="admin-card space-y-4 p-5">
                    @csrf
                    @method('PUT')
                    <fieldset>
                        <legend class="mb-3 font-bold text-slate-900 dark:text-white">دسترسی‌های {{ $label }}</legend>
                        <div class="grid gap-3 sm:grid-cols-2">
                            @foreach ($areas as $area => $name)
                                <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                                    <input type="checkbox" name="permissions[]" value="{{ $area }}"
                                        @checked(in_array($area, $permissions->forDepartment($key), true))
                                        class="rounded border-slate-300 text-accent focus:ring-accent">
                                    {{ $name }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <button class="rounded-lg bg-accent px-4 py-2 text-sm font-bold text-white">ذخیره دسترسی‌ها</button>
                </form>
            @endforeach
        </div>

        <div class="admin-card space-y-4 p-5">
            <h3 class="font-bold text-slate-900 dark:text-white">تعیین نقش حساب</h3>
            <form method="GET" action="{{ route('admin.roles.index') }}" class="flex flex-wrap gap-2">
                <input type="search" name="q" value="{{ request('q') }}" aria-label="نام یا شماره موبایل"
                    placeholder="نام یا شماره موبایل" class="rounded-lg border-slate-300 text-sm dark:bg-slate-800">
                <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white">جستجو</button>
            </form>
            <div class="divide-y divide-slate-200 dark:divide-slate-700">
                @forelse ($users as $account)
                    <form method="POST" action="{{ route('admin.users.role.update', $account) }}"
                        class="flex flex-wrap items-center justify-between gap-3 py-3">
                        @csrf
                        @method('PATCH')
                        <div class="min-w-0 text-sm text-slate-900 dark:text-white">
                            <x-user-name :user="$account" class="font-bold" />
                            <span class="mr-2 text-slate-500" dir="ltr">{{ $account->mobile }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <a href="{{ route('admin.users.edit', $account) }}"
                                class="rounded-lg border border-primary px-3 py-2 text-sm font-bold text-primary transition hover:bg-primary/10"
                                aria-label="ویرایش کاربر {{ $account->personalDisplayName() }}">ویرایش کاربر</a>
                            <select name="role" aria-label="نقش {{ $account->personalDisplayName() }}" class="rounded-lg border-slate-300 text-sm dark:bg-slate-800">
                                @foreach (\App\Models\User::ADMINISTRABLE_ROLES as $key => $label)
                                    <option value="{{ $key }}" @selected($account->administrationRole() === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <button class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-bold text-white">ذخیره نقش</button>
                        </div>
                    </form>
                @empty
                    <p class="py-3 text-sm text-slate-500">کاربری پیدا نشد.</p>
                @endforelse
            </div>
            {{ $users->links() }}
        </div>
    </section>
</x-admin-layout>
