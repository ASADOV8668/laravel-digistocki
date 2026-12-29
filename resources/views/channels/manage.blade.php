<x-app-layout title="مدیریت کانال فروشگاه">
    <section class="chat-page mx-auto w-full max-w-3xl space-y-5 px-4 pb-28 pt-5 sm:px-6">
        <header class="chat-glass rounded-2xl p-5">
            <p class="text-xs font-bold text-primary">{{ $store->name }}</p>
            <h1 class="mt-1 text-2xl font-black text-neutral dark:text-white">مدیریت کانال فروشگاه</h1>
            <p class="mt-2 text-sm leading-7 text-slate-600 dark:text-slate-300">کانال به فروشگاه تأییدشدهٔ شما متصل است. فقط مدیران مجاز می‌توانند پست منتشر یا مدیریت کنند.</p>
        </header>

        @if ($isChannelOwner)
        <form method="POST" action="{{ route('channels.save') }}" enctype="multipart/form-data" class="chat-glass space-y-4 rounded-2xl p-4 sm:p-5">
            @csrf
            <h2 class="font-black text-neutral dark:text-white">اطلاعات کانال</h2>
            <label class="block text-xs font-bold text-slate-600 dark:text-slate-300">نام کانال<input required name="name" maxlength="120" value="{{ old('name', $channel?->name ?? $store->name) }}" class="profile-glass-field mt-2 rounded-xl"></label>
            <label class="block text-xs font-bold text-slate-600 dark:text-slate-300">شناسهٔ قابل جست‌وجو<input required name="slug" minlength="3" maxlength="80" pattern="[a-z0-9][a-z0-9_-]*" value="{{ old('slug', $channel?->slug ?? $store->slug) }}" class="profile-glass-field mt-2 rounded-xl" dir="ltr"></label>
            <label class="block text-xs font-bold text-slate-600 dark:text-slate-300">توضیحات<textarea name="description" maxlength="1000" rows="3" class="profile-glass-field mt-2 rounded-xl">{{ old('description', $channel?->description) }}</textarea></label>
            <label class="block text-xs font-bold text-slate-600 dark:text-slate-300">تصویر کانال<input name="image" type="file" accept="image/jpeg,image/png,image/webp" class="public-file mt-2"></label>
            <input type="hidden" name="is_public" value="0"><label class="flex items-center gap-2 text-sm font-bold text-neutral dark:text-white"><input type="checkbox" name="is_public" value="1" @checked(old('is_public', $channel?->is_public ?? true)) class="public-check"> کانال عمومی و قابل کشف باشد</label>
            <input type="hidden" name="auto_listing_updates" value="0"><label class="flex items-center gap-2 text-sm font-bold text-neutral dark:text-white"><input type="checkbox" name="auto_listing_updates" value="1" @checked(old('auto_listing_updates', $channel?->auto_listing_updates ?? false)) class="public-check"> اطلاعیهٔ تغییر قیمت یا موجودی آگهی‌های فعال خودکار منتشر شود</label>
            <p class="text-xs leading-6 text-slate-500">برای هر تغییر فقط یک اعلان ساخته می‌شود. اعلان خودکار به آگهی فعال همین فروشگاه و وضعیت/قیمت ثبت‌شده در لحظهٔ انتشار متصل است.</p>
            @error('name')<p class="text-xs font-bold text-error">{{ $message }}</p>@enderror @error('slug')<p class="text-xs font-bold text-error">{{ $message }}</p>@enderror @error('image')<p class="text-xs font-bold text-error">{{ $message }}</p>@enderror
            <button class="rounded-xl bg-primary px-5 py-3 text-sm font-black text-white">{{ $channel ? 'ذخیرهٔ تغییرات' : 'ایجاد کانال' }}</button>
        </form>
        @endif

        @if ($channel)
            @php($group = $channel->group)
            <section class="chat-glass space-y-3 rounded-2xl p-4">
                <h2 class="font-black text-neutral dark:text-white">آمار بازدید کانال</h2>
                <p class="text-xs leading-6 text-slate-500">بازدیدکنندهٔ یکتا برای هر روز شمرده می‌شود. بازدید مالک و مدیران کانال در آمار وارد نمی‌شود و نشانی IP ذخیره نمی‌شود.</p>
                <div class="grid grid-cols-2 gap-3">
                    <div class="rounded-xl bg-white/45 p-3 dark:bg-slate-950/25"><p class="text-xs text-slate-500">بازدیدکننده‌روز ثبت‌شده</p><p class="mt-1 text-xl font-black text-neutral dark:text-white">{{ \App\Support\PersianNumber::digits(number_format($channel->views_count)) }}</p></div>
                    <div class="rounded-xl bg-white/45 p-3 dark:bg-slate-950/25"><p class="text-xs text-slate-500">امروز</p><p class="mt-1 text-xl font-black text-neutral dark:text-white">{{ \App\Support\PersianNumber::digits(number_format($viewsToday)) }}</p></div>
                </div>
                @if ($viewsLast7Days->isNotEmpty())
                    <div class="space-y-1 border-t border-slate-200/50 pt-3 dark:border-slate-700/50">
                        <p class="mb-2 text-xs font-bold text-slate-500">۷ روز اخیر</p>
                        @foreach ($viewsLast7Days as $day)
                            <div class="flex items-center justify-between text-xs"><time datetime="{{ $day->viewed_on }}" class="text-slate-500">{{ \App\Support\PersianNumber::digits(\App\Support\PersianDate::format(\Illuminate\Support\Carbon::parse($day->viewed_on), 'Y/m/d')) }}</time><span class="font-bold text-neutral dark:text-white">{{ \App\Support\PersianNumber::digits(number_format($day->total)) }}</span></div>
                        @endforeach
                    </div>
                @endif
            </section>

            <form method="POST" action="{{ route('channels.groups.save', $channel->slug) }}" enctype="multipart/form-data" class="chat-glass space-y-4 rounded-2xl p-4 sm:p-5">
                @csrf
                <h2 class="font-black text-neutral dark:text-white">گروه گفت‌وگوی فروشگاه</h2>
                <p class="text-xs leading-6 text-slate-500">اعضای گروه می‌توانند پیام بفرستند. مدیران کانال می‌توانند پیام‌ها را سنجاق کنند یا دسترسی اعضا را محدود کنند.</p>
                <label class="block text-xs font-bold text-slate-600 dark:text-slate-300">نام گروه<input required name="name" maxlength="120" value="{{ old('name', $group?->name ?? $channel->name.' · گفت‌وگو') }}" class="profile-glass-field mt-2 rounded-xl"></label>
                <label class="block text-xs font-bold text-slate-600 dark:text-slate-300">توضیحات<textarea name="description" maxlength="1000" rows="2" class="profile-glass-field mt-2 rounded-xl">{{ old('description', $group?->description) }}</textarea></label>
                <label class="block text-xs font-bold text-slate-600 dark:text-slate-300">قوانین گروه<textarea name="rules" maxlength="3000" rows="3" class="profile-glass-field mt-2 rounded-xl">{{ old('rules', $group?->rules) }}</textarea></label>
                <label class="block text-xs font-bold text-slate-600 dark:text-slate-300">تصویر گروه<input name="image" type="file" accept="image/jpeg,image/png,image/webp" class="public-file mt-2"></label>
                <input type="hidden" name="is_active" value="0"><label class="flex items-center gap-2 text-sm font-bold text-neutral dark:text-white"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $group?->is_active ?? false)) class="public-check"> گروه فعال و قابل استفاده باشد</label>
                <button class="rounded-xl bg-primary px-5 py-3 text-sm font-black text-white">ذخیرهٔ تنظیمات گروه</button>
            </form>
            @if ($group?->is_active)
                <section class="chat-glass space-y-3 rounded-2xl p-4">
                    <a href="{{ route('channels.groups.show', $channel->slug) }}" class="inline-flex rounded-xl bg-primary/10 px-4 py-3 text-sm font-bold text-primary">بازکردن گروه · {{ \App\Support\PersianNumber::digits($group->memberships->count()) }} عضو</a>
                    @if ($group->memberships->isNotEmpty())
                        <div class="space-y-2 border-t border-slate-200/50 pt-3 dark:border-slate-700/50">
                            <h3 class="text-xs font-black text-slate-600 dark:text-slate-300">مدیریت دسترسی اعضا</h3>
                            @foreach ($group->memberships as $groupMembership)
                                <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-white/45 p-3 dark:bg-slate-950/25">
                                    <span class="text-sm font-bold text-neutral dark:text-white">{{ $groupMembership->user?->name ?? 'کاربر حذف‌شده' }}</span>
                                    <div class="flex gap-2">
                                        @if ($groupMembership->is_banned)
                                            <form method="POST" action="{{ route('channels.groups.members.moderate', [$channel->slug, $groupMembership->user_id]) }}">@csrf @method('PATCH')<input type="hidden" name="action" value="unban"><button class="rounded-lg bg-primary/10 px-3 py-2 text-xs font-bold text-primary">رفع مسدودی</button></form>
                                        @else
                                            <form method="POST" action="{{ route('channels.groups.members.moderate', [$channel->slug, $groupMembership->user_id]) }}">@csrf @method('PATCH')<input type="hidden" name="action" value="{{ $groupMembership->is_restricted ? 'unrestrict' : 'restrict' }}"><button class="rounded-lg bg-amber-500/10 px-3 py-2 text-xs font-bold text-amber-700 dark:text-amber-300">{{ $groupMembership->is_restricted ? 'رفع محدودیت' : 'محدودکردن پیام' }}</button></form>
                                            <form method="POST" action="{{ route('channels.groups.members.moderate', [$channel->slug, $groupMembership->user_id]) }}" onsubmit="return confirm('عضویت این کاربر در گروه مسدود شود؟')">@csrf @method('PATCH')<input type="hidden" name="action" value="ban"><button class="rounded-lg bg-error/10 px-3 py-2 text-xs font-bold text-error">مسدودکردن</button></form>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </section>
            @endif

            @if ($isChannelOwner && ! $channel->is_public && $channel->invite_code)
                <aside class="chat-glass rounded-2xl p-4">
                    <p class="text-sm font-black text-neutral dark:text-white">لینک دعوت کانال خصوصی</p>
                    <a dir="ltr" class="mt-2 block break-all text-sm font-bold text-primary" href="{{ route('channels.invite', $channel->invite_code) }}">{{ route('channels.invite', $channel->invite_code) }}</a>
                    <p class="mt-2 text-xs leading-6 text-slate-500">این لینک امکان عضویت می‌دهد. آن را فقط با افراد موردنظر به اشتراک بگذارید.</p>
                </aside>
            @endif

            @if ($isChannelOwner)
                <section class="chat-glass space-y-3 rounded-2xl p-4">
                    <h2 class="font-black text-neutral dark:text-white">مدیران مجاز کانال</h2>
                    <form method="POST" action="{{ route('channels.managers.store') }}" class="flex flex-col gap-2 sm:flex-row">@csrf
                        <label class="sr-only" for="channel-manager-identifier">نام کاربری یا شماره تلفن مدیر</label>
                        <input id="channel-manager-identifier" name="manager_identifier" required maxlength="120" placeholder="نام کاربری یا شمارهٔ ثبت‌شده" class="profile-glass-field min-w-0 flex-1 rounded-xl" dir="auto">
                        <button class="rounded-xl bg-primary px-4 py-3 text-xs font-bold text-white">افزودن مدیر</button>
                    </form>
                    <div class="space-y-2">
                        @forelse ($channel->managers as $manager)
                            <div class="flex items-center justify-between gap-3 rounded-xl bg-white/40 p-3 dark:bg-slate-950/20"><span class="truncate text-sm font-bold text-neutral dark:text-white">{{ $manager->name }}</span>
                                <form method="POST" action="{{ route('channels.managers.destroy', [$channel->slug, $manager->id]) }}">@csrf @method('DELETE')<button class="text-xs font-bold text-error">حذف دسترسی</button></form>
                            </div>
                        @empty<p class="text-xs text-slate-500">مدیر دیگری اضافه نشده است.</p>@endforelse
                    </div>
                </section>
            @endif

            <form method="POST" action="{{ route('channels.posts.publish') }}" enctype="multipart/form-data" class="chat-glass space-y-4 rounded-2xl p-4 sm:p-5">
                @csrf
                <h2 class="font-black text-neutral dark:text-white">انتشار پست یا لیست قیمت</h2>
                <label class="block text-xs font-bold text-slate-600 dark:text-slate-300">نوع پست<select name="type" class="public-select mt-2 rounded-xl px-3 py-3"><option value="text">اطلاعیه متنی</option><option value="product_list">لیست قیمت</option><option value="stock">اعلام موجودی</option><option value="price_change">تغییر قیمت</option><option value="discount">تخفیف</option></select></label>
                <label class="block text-xs font-bold text-slate-600 dark:text-slate-300">توضیح<textarea name="body" maxlength="5000" rows="4" class="profile-glass-field mt-2 rounded-xl" placeholder="متن اطلاعیه یا توضیح لیست قیمت"></textarea></label>
                <label class="block text-xs font-bold text-slate-600 dark:text-slate-300">تصویر اختیاری<input name="image" type="file" accept="image/jpeg,image/png,image/webp" class="public-file mt-2"></label>
                <fieldset class="space-y-2"><legend class="text-xs font-bold text-slate-600 dark:text-slate-300">آگهی‌های فعال فروشگاه برای پیوست</legend>
                    <div class="max-h-72 space-y-2 overflow-y-auto rounded-xl border border-white/50 p-2 dark:border-white/10">
                        @forelse ($listings as $listing)
                            <label class="flex items-center gap-3 rounded-xl bg-white/40 p-3 text-sm dark:bg-slate-950/20"><input type="checkbox" name="listing_ids[]" value="{{ $listing->id }}" class="public-check"><span class="min-w-0 flex-1 truncate font-bold text-neutral dark:text-white">{{ $listing->title }}</span><span class="shrink-0 text-xs text-slate-500">{{ $listing->price_on_request ? 'تماس' : \App\Support\PersianNumber::digits(number_format((int) $listing->price)).' تومان' }}</span></label>
                        @empty<p class="p-3 text-xs text-slate-500">آگهی فعال برای پیوست وجود ندارد.</p>@endforelse
                    </div>
                </fieldset>
                @if ($errors->any())<div class="space-y-1 text-xs font-bold text-error">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
                <button class="rounded-xl bg-primary px-5 py-3 text-sm font-black text-white">انتشار در کانال</button>
            </form>

            <section class="space-y-3"><h2 class="text-lg font-black text-neutral dark:text-white">پست‌های اخیر · {{ \App\Support\PersianNumber::digits($channel->members_count) }} عضو</h2>
                @forelse ($channel->posts as $post)
                    <article class="chat-glass rounded-2xl p-4">
                        <form method="POST" action="{{ route('channels.posts.update', [$channel->slug, $post->id]) }}">@csrf @method('PATCH')
                            <label class="sr-only" for="post-body-{{ $post->id }}">ویرایش متن پست</label>
                            <textarea id="post-body-{{ $post->id }}" name="body" maxlength="5000" rows="3" class="profile-glass-field w-full rounded-xl">{{ $post->body }}</textarea>
                            <button class="mt-2 rounded-lg bg-primary/10 px-3 py-2 text-xs font-bold text-primary">ذخیرهٔ متن</button>
                        </form>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <form method="POST" action="{{ route('channels.posts.pin', [$channel->slug, $post->id]) }}">@csrf @method('PATCH')<button class="rounded-lg bg-primary/10 px-3 py-2 text-xs font-bold text-primary">{{ $post->is_pinned ? 'برداشتن سنجاق' : 'سنجاق' }}</button></form>
                            <form method="POST" action="{{ route('channels.posts.destroy', [$channel->slug, $post->id]) }}" onsubmit="return confirm('این پست حذف شود؟')">@csrf @method('DELETE')<button class="rounded-lg bg-error/10 px-3 py-2 text-xs font-bold text-error">حذف پست</button></form>
                        </div>
                    </article>
                @empty<div class="chat-glass rounded-xl p-5 text-sm text-slate-500">هنوز پستی منتشر نشده است.</div>@endforelse
            </section>
        @endif
    </section>
</x-app-layout>
