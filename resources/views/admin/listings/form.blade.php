@php($editing = isset($listing) && $listing)
<x-admin-layout :title="$editing ? 'ویرایش آگهی' : 'افزودن آگهی'">
    <x-slot name="header">
        <div class="flex items-center gap-3"><a href="{{ route('admin.listings.index') }}"
                class="rounded-xl bg-slate-100 p-2 text-slate-500 transition hover:bg-primary-50 hover:text-primary"><x-heroicon-o-arrow-right
                    class="h-5 w-5" /></a>
            <div>
                <p class="text-xs font-bold text-primary">مدیریت آگهی‌ها</p>
                <h1 class="mt-1 text-xl font-black text-slate-900">{{ $editing ? 'ویرایش آگهی' : 'افزودن آگهی جدید' }}
                </h1>
            </div>
        </div>
    </x-slot>
    <section x-data="listingAdminWithMedia(@js($maxImageUploadMb), {{ $editing ? max(0, $maxImageUploadCount - $listing->images->count()) : $maxImageUploadCount }}, @js($listing?->images?->firstWhere('is_primary', true)?->id), @js(route('admin.listings.media.index')), @js($listing?->user_id ?? old('user_id', '')))" data-title-language="{{ app(\App\Services\SystemOptions::class)->listingTitleLanguage() }}" data-models-endpoint="{{ url('/listings/models') }}"
        data-cities-endpoint="{{ url('/locations/provinces') }}" data-users-endpoint="{{ route('admin.users.search') }}"
        data-initial-brand-id="{{ old('brand_id', $listing->brand_id ?? '') }}"
        data-initial-model-id="{{ old('phone_model_id', $listing->phone_model_id ?? '') }}"
        data-initial-province-id="{{ old('province_id', $listing->province_id ?? '') }}"
        data-initial-city-id="{{ old('city_id', $listing->city_id ?? '') }}"
        data-initial-user-id="{{ old('user_id', $listing->user_id ?? '') }}"
        data-initial-user-query="{{ old('user_search', $listing?->user?->name ?? '') }}"
        data-initial-user-label="{{ $listing?->user?->name ?? '' }}" class="mx-auto max-w-5xl space-y-6">
        <script type="application/json" data-admin-initial-attributes>@json($initialModelAttributes)</script>
        <script type="application/json" data-admin-initial-values>@json(old('attributes', $initialValues))</script>
        @if ($errors->any())
            <div class="rounded-2xl border border-error/20 bg-error/10 p-4 text-sm font-bold text-error">
                <ul class="space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <form method="POST"
            action="{{ $editing ? route('admin.listings.update', $listing) : route('admin.listings.store') }}"
            enctype="multipart/form-data" class="admin-card space-y-7 p-6">
            @csrf @if ($editing)
                @method('PUT')
            @endif
            <div>
                <h2 class="text-base font-black text-slate-900">ثبت‌کننده و مدل گوشی</h2>
                <p class="mt-1 text-xs text-slate-400">مدیر می‌تواند آگهی را برای هر کاربر ثبت یا ویرایش کند.</p>
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="relative"><label class="mb-2 block text-sm font-bold text-slate-700">کاربر
                        آگهی</label><input type="hidden" name="user_id" x-model="userId"><input x-model="userQuery"
                        value="{{ old('user_search', $listing?->user?->name ?? '') }}"
                        @input.debounce.300ms="searchUsers" @focus="userQuery.length >= 2 && searchUsers()" required
                        autocomplete="off" placeholder="جستجو با نام یا شماره موبایل"
                        class="w-full rounded-xl border-slate-200 text-sm focus:border-primary focus:ring-primary">
                    <div x-show="userResults.length" x-cloak
                        class="absolute inset-x-0 top-full z-20 mt-1 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl">
                        <template x-for="user in userResults" :key="user.id"><button type="button"
                                @click="selectUser(user)"
                                class="flex w-full items-center justify-between border-b border-slate-100 px-4 py-3 text-right text-sm hover:bg-primary-50"><span
                                    class="font-bold text-slate-700" x-text="user.label"></span><span
                                    class="text-xs text-slate-400"
                                    x-text="user.mobile || user.email"></span></button></template></div>
                    <p x-show="selectedUserLabel" x-text="`کاربر انتخاب‌شده: ${selectedUserLabel}`"
                        class="mt-2 text-xs font-bold text-primary"></p>
                </div>
                <div><label class="mb-2 block text-sm font-bold text-slate-700">برند</label><select name="brand_id"
                        data-listing-brand-picker data-model-target="#admin-listing-model"
                        data-models-endpoint="{{ url('/listings/models') }}" x-model="brandId" @change="markTitleAutomatic(); loadModels()"
                        required
                        class="w-full rounded-xl border-slate-200 text-sm focus:border-primary focus:ring-primary">
                        <option value="">انتخاب برند</option>
                        @foreach ($brands as $brand)
                            <option value="{{ $brand->id }}" data-name-en="{{ $brand->name_en }}" @selected((string) old('brand_id', $listing->brand_id ?? '') === (string) $brand->id)>{{ $brand->name }}
                                ({{ $brand->name_en }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-2"><label class="mb-2 block text-sm font-bold text-slate-700">مدل
                        گوشی</label><select id="admin-listing-model" name="phone_model_id" x-model="modelId"
                        @change="markTitleAutomatic(); loadAttributes" required :disabled="!brandId || modelsLoading"
                        class="w-full rounded-xl border-slate-200 text-sm focus:border-primary focus:ring-primary">
                        <option value="" x-text="modelsLoading ? 'در حال بارگذاری مدل‌ها...' : 'انتخاب مدل'">
                        </option><template x-for="model in models" :key="model.id">
                            <option :value="model.id"
                                x-text="`${model.label || model.name_fa || model.name} — ${model.secondary || model.name_en || model.name}`">
                            </option>
                        </template>
                    </select>
                    <p class="mt-1 text-xs text-slate-400">پس از انتخاب برند، فقط مدل‌های همان برند نمایش داده می‌شوند.
                    </p>
                </div>
            </div>
            <div class="border-t border-slate-100 pt-6">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-black text-slate-900">مشخصات فنی</h2>
                        <p class="mt-1 text-xs text-slate-400">هر ویژگی را جداگانه انتخاب کنید و مقدار آن را وارد کنید.
                        </p>
                    </div><span x-show="attributesLoading" class="text-xs text-slate-400">در حال بارگذاری...</span>
                </div><x-listing-attribute-repeater :attribute-definitions="$initialModelAttributes" :values="old('attributes', $initialValues)" />
            </div>
            <div class="border-t border-slate-100 pt-6">
                <h2 class="text-base font-black text-slate-900">اطلاعات آگهی</h2>
                <div class="mt-4 grid gap-4 md:grid-cols-2">
                    <div><label class="mb-2 block text-sm font-bold text-slate-700">پارت نامبر (اختیاری)</label><input name="part_number" dir="ltr" value="{{ old('part_number', $listing->part_number ?? '') }}" class="w-full rounded-xl border-slate-200 text-sm"></div>
                    <div class="md:col-span-2"><label class="mb-2 block text-sm font-bold text-slate-700">عنوان
                            آگهی</label><input name="title" data-auto-listing-title="{{ old('title', $listing->title ?? '') === '' ? 'true' : 'false' }}" value="{{ old('title', $listing->title ?? '') }}"
                            required
                            class="w-full rounded-xl border-slate-200 text-sm focus:border-primary focus:ring-primary">
                    </div>
                    <div x-data="{ priceOnRequest: @js((bool) old('price_on_request', $listing->price_on_request ?? false)) }"><label class="mb-2 block text-sm font-bold text-slate-700">قیمت
                            (تومان)</label><div x-data="moneyInput(@js(old('price', $listing->price ?? '')))" x-show="!priceOnRequest"><input
                                x-model="display" @input="formatInput($event)" :required="!priceOnRequest" type="text"
                                inputmode="numeric" autocomplete="off" dir="ltr" placeholder="مثلاً ۳۲٬۰۰۰٬۰۰۰"
                                class="w-full rounded-xl border-slate-200 text-left text-sm focus:border-primary focus:ring-primary"><input
                                type="hidden" name="price" :value="raw"></div>
                        @if ($allowContactPrice)
                            <label
                                class="mt-3 flex cursor-pointer items-center gap-2 text-sm font-bold text-slate-700"><input
                                    type="checkbox" name="price_on_request" value="1" x-model="priceOnRequest"
                                    @checked(old('price_on_request', $listing->price_on_request ?? false))
                                    class="rounded border-slate-300 text-primary focus:ring-primary"> قیمت را اعلام
                                نمی‌کنم؛ تماس بگیرید</label>
                        @endif
                    </div>
                    <label
                        class="flex items-center gap-2 self-end rounded-xl bg-slate-50 p-3 text-sm font-bold text-slate-700"><input
                            type="checkbox" name="is_negotiable" value="1" @checked(old('is_negotiable', $listing->is_negotiable ?? false))
                            class="rounded border-slate-300 text-primary focus:ring-primary"> قیمت قابل مذاکره
                        است</label>
                    <div><label class="mb-2 block text-sm font-bold text-slate-700">وضعیت آگهی</label><select
                            name="status" @disabled(!$editing)
                            class="w-full rounded-xl border-slate-200 text-sm focus:border-primary focus:ring-primary">
                            <option value="pending" @selected(old('status', $listing->status->value ?? 'pending') === 'pending')>در انتظار بررسی</option>
                            <option value="approved" @selected(old('status', $listing->status->value ?? '') === 'approved')>منتشرشده</option>
                            <option value="rejected" @selected(old('status', $listing->status->value ?? '') === 'rejected')>ردشده</option>
                            <option value="sold" @selected(old('status', $listing->status->value ?? '') === 'sold')>فروخته‌شده</option>
                            <option value="expired" @selected(old('status', $listing->status->value ?? '') === 'expired')>منقضی‌شده</option>
                        </select></div>
                    <div><label class="mb-2 block text-sm font-bold text-slate-700">استان</label><select
                            name="province_id" x-model="provinceId" @change="loadCities"
                            class="w-full rounded-xl border-slate-200 text-sm">
                            <option value="">انتخاب استان</option>
                            @foreach ($provinces as $province)
                                <option value="{{ $province->id }}">{{ $province->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div x-data="{ cityQuery: '' }" x-init="$watch('provinceId', () => cityQuery = '')">
                        <label class="mb-2 block text-sm font-bold text-slate-700">شهر</label>
                        <input type="search" x-model="cityQuery" autocomplete="off" aria-label="جستجوی شهر" placeholder="نام شهر"
                            :disabled="!provinceId || citiesLoading" class="mb-2 w-full rounded-xl border-slate-200 text-sm">
                        @include('admin.catalog._city-suggestions')
                        <select name="city_id"
                            x-model="cityId" :disabled="!provinceId || citiesLoading"
                            class="w-full rounded-xl border-slate-200 text-sm">
                            <option value="">انتخاب شهر</option><template x-for="city in cities"
                                :key="city.id">
                                <option :value="city.id" x-text="city.name"></option>
                            </template>
                        </select></div>
                    <div class="md:col-span-2"><label
                            class="mb-2 block text-sm font-bold text-slate-700">توضیحات</label>
                        <textarea name="description" rows="5"
                            class="w-full rounded-xl border-slate-200 text-sm focus:border-primary focus:ring-primary">{{ old('description', $listing->description ?? '') }}</textarea>
                    </div>
                </div>
            </div>
            <div class="border-t border-slate-100 pt-6">
                <h2 class="text-base font-black text-slate-900">تصاویر</h2>
                <p class="mt-1 text-xs text-slate-400">حداکثر {{ $maxImageUploadCount }} تصویر، هر تصویر
                    {{ $maxImageUploadMb }} مگابایت.</p>
                <div class="mt-4"><label
                        class="flex cursor-pointer items-center justify-center rounded-2xl border-2 border-dashed border-primary/20 bg-primary-50/40 p-6 text-sm font-bold text-primary"><x-heroicon-o-photo
                            class="ml-2 h-6 w-6" />انتخاب تصاویر جدید<input @change="select($event)" type="file"
                            name="images[]" multiple accept=".jpg,.jpeg,.png,.webp,.heic,.heif" class="sr-only"></label>
                    <div class="flex items-center justify-between gap-2">
                        <button type="button" @click.prevent.stop="openMedia()"
                            class="inline-flex items-center gap-2 rounded-lg border border-primary/20 bg-white px-3 py-2 text-xs font-bold text-primary shadow-sm hover:bg-primary-50">
                            <x-heroicon-o-photo class="h-4 w-4" /> انتخاب از تصاویر قبلی
                        </button>
                        <span class="text-[10px] text-slate-400" x-text="mediaCount() + ' تصویر انتخاب شده'"></span>
                    </div>
                    <div x-show="mediaOpen" x-cloak class="rounded-lg border border-slate-200 bg-white p-3 shadow-sm">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-xs font-black text-neutral">رسانه‌های قبلی شما</p>
                            <button type="button" @click="mediaOpen = false" class="text-xs font-bold text-slate-400">بستن</button>
                        </div>
                        <p x-show="mediaLoading" class="mt-3 text-xs text-slate-400">در حال بارگذاری تصاویر...</p>
                        <p x-show="!mediaLoading && !mediaItems.length" class="mt-3 text-xs text-slate-400">هنوز تصویر قبلی‌ای برای انتخاب وجود ندارد.</p>
                        <p x-show="mediaMessage" x-text="mediaMessage" class="mt-2 rounded-lg bg-error/10 px-3 py-2 text-xs font-bold text-error"></p>
                        <div x-show="!mediaLoading && mediaItems.length" class="mt-3 grid grid-cols-4 gap-2">
                            <template x-for="media in mediaItems" :key="media.id">
                                <button type="button" @click="toggleMedia(media)"
                                    class="relative overflow-hidden rounded-lg border-2 bg-slate-50 text-right"
                                    :class="selectedMedia.some(item => String(item.id) === String(media.id)) ? 'border-primary ring-2 ring-primary/20' : 'border-slate-200'">
                                    <img :src="media.thumbnail_url || media.url" :alt="media.name" class="h-20 w-full object-cover">
                                    <span class="block truncate px-1 py-1 text-[9px] text-slate-500" x-text="media.name"></span>
                                    <span x-show="selectedMedia.some(item => String(item.id) === String(media.id))"
                                        class="absolute right-1 top-1 flex h-5 w-5 items-center justify-center rounded-full bg-primary text-white">✓</span>
                                </button>
                            </template>
                        </div>
                    </div>
                    <div x-show="selectedMedia.length" x-cloak class="grid grid-cols-4 gap-2">
                        <template x-for="media in selectedMedia" :key="'selected-media-' + media.id">
                            <div class="relative overflow-hidden rounded-lg border-2 bg-slate-50"
                                :class="String(mediaPrimaryId) === String(media.id) ? 'border-success ring-2 ring-success/20' : 'border-slate-200'">
                                <button type="button" @click="setMediaPrimary(media.id)" class="block w-full">
                                    <img :src="media.thumbnail_url || media.url" :alt="media.name" class="h-20 w-full object-cover">
                                </button>
                                <button type="button" @click.stop="toggleMedia(media)"
                                    class="absolute right-1 top-1 flex h-6 w-6 items-center justify-center rounded-full bg-error text-white shadow-lg"
                                    aria-label="حذف تصویر انتخاب‌شده"><x-heroicon-o-x-mark class="h-4 w-4" /></button>
                                <span x-show="String(mediaPrimaryId) === String(media.id)"
                                    class="absolute bottom-1 right-1 flex h-6 w-6 items-center justify-center rounded-full bg-success text-white shadow-lg">✓</span>
                            </div>
                        </template>
                    </div>
                    <template x-for="media in selectedMedia" :key="'media-input-' + media.id">
                        <input type="hidden" name="media_ids[]" :value="media.id">
                    </template>
                    <input type="hidden" name="media_primary_id" x-model="mediaPrimaryId">
                    <div x-show="previews.length" x-cloak class="mt-3 grid grid-cols-4 gap-2"><template
                            x-for="(preview, index) in previews" :key="preview.url">
                            <div role="button" tabindex="0" @click="setPrimary(index)"
                                @keydown.enter.prevent="setPrimary(index)" @keydown.space.prevent="setPrimary(index)"
                                class="relative overflow-hidden rounded-xl border-2 bg-slate-50 text-right transition"
                                :class="primaryImageId === '' && String(primaryIndex) === String(index) ? 'border-success ring-2 ring-success/20' : 'border-slate-200 hover:border-primary/50'"
                                :aria-label="`انتخاب ${preview.name} به‌عنوان تصویر اصلی`">
                                <button type="button" @click.stop="removePreview(index)"
                                    class="absolute right-1 top-1 z-10 flex h-6 w-6 items-center justify-center rounded-full bg-error text-white shadow-lg transition hover:bg-error/80"
                                    :aria-label="`حذف ${preview.name}`">
                                    <x-heroicon-o-x-mark class="h-4 w-4" />
                                </button>
                                <img :src="preview.url" :alt="preview.name" class="h-20 w-full object-cover">
                                <span x-show="primaryImageId === '' && String(primaryIndex) === String(index)"
                                    class="absolute bottom-1 right-1 flex h-6 w-6 items-center justify-center rounded-full bg-success text-white shadow-lg">✓</span>
                                <p x-text="preview.name" class="truncate px-1.5 py-1 text-[9px] text-slate-500"></p>
                            </div>
                        </template></div>
                    <input type="hidden" name="primary_image_index" x-model="primaryIndex">
                    <input type="hidden" name="primary_image_id" x-model="primaryImageId">
                    <p x-show="previews.length || primaryImageId" class="mt-2 text-[10px] text-slate-400">برای تعیین تصویر اصلی روی همان تصویر کلیک کنید.</p>
                </div>
            </div>
            <div class="flex flex-col-reverse gap-3 border-t border-slate-100 pt-5 sm:flex-row sm:justify-end"><a
                    href="{{ route('admin.listings.index') }}"
                    class="rounded-xl bg-slate-100 px-5 py-3 text-center text-sm font-bold text-slate-600">انصراف</a><button
                    class="rounded-xl bg-primary px-5 py-3 text-sm font-black text-white transition hover:bg-primary/90">{{ $editing ? 'ذخیره تغییرات' : 'ثبت آگهی' }}</button>
            </div>
        </form>
        @if ($editing && $listing->images->isNotEmpty())
            <div class="admin-card p-6">
                <h2 class="text-base font-black text-slate-900">تصاویر فعلی</h2>
                <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach ($listing->images as $image)
                        <div class="relative overflow-hidden rounded-2xl bg-slate-100">
                            <button type="button" @click="setPrimary('', '{{ $image->id }}')"
                                class="relative block w-full overflow-hidden border-2 transition"
                                :class="String(primaryImageId) === '{{ $image->id }}' ? 'border-success ring-2 ring-success/20' : 'border-transparent hover:border-primary/50'"
                                aria-label="انتخاب تصویر اصلی">
                                <img src="{{ $image->displayUrl(true) }}" alt="{{ $listing->title }}"
                                    class="h-32 w-full object-cover" loading="lazy" decoding="async">
                                <span x-show="String(primaryImageId) === '{{ $image->id }}'"
                                    class="absolute bottom-2 right-2 flex h-7 w-7 items-center justify-center rounded-full bg-success text-white shadow-lg">✓</span>
                            </button>
                            <div class="absolute inset-x-2 bottom-2 flex items-center justify-start gap-2"><span
                                    class="rounded-full bg-black/60 px-2 py-1 text-[10px] font-bold text-white">{{ $image->is_primary ? 'تصویر اصلی' : 'تصویر' }}</span>
                            </div>
                            <form method="POST"
                                action="{{ route('admin.listings.images.destroy', [$listing, $image]) }}"
                                class="absolute right-2 top-2 z-10" onsubmit="return confirm('این تصویر حذف شود؟')">@csrf @method('DELETE')<button type="submit"
                                    class="flex h-7 w-7 items-center justify-center rounded-full bg-error text-white shadow-lg transition hover:bg-error/80"
                                    aria-label="حذف تصویر">
                                    <x-heroicon-o-x-mark class="h-4 w-4" />
                                </button>
                                </form>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
        </div>
    </section>
    <script>
        window.adminListingForm = (modelsEndpoint, citiesEndpoint, usersEndpoint, initialBrandId = '', initialModelId = '',
                initialAttributes = [], initialValues = {}, initialProvinceId = '', initialCityId = '', initialUserId = ''
                ) => ({
                modelsEndpoint,
                attributesEndpoint: modelsEndpoint,
                citiesEndpoint,
                usersEndpoint,
                brandId: initialBrandId,
                modelId: initialModelId,
                models: [],
                attributes: initialAttributes,
                values: initialValues || {},
                modelsLoading: false,
                attributesLoading: false,
                provinceId: initialProvinceId,
                cityId: initialCityId,
                cities: [],
                citiesLoading: false,
                userId: initialUserId,
                userQuery: @js($listing?->user?->name ?? ''),
                selectedUserLabel: @js($listing?->user?->name ?? ''),
                userResults: [],
                modelsController: null,
                attributesController: null,
                citiesController: null,
                usersController: null,
                init() {
                    this.$watch('brandId', (value, previous) => {
                        if (value && value !== previous) this.loadModels();
                    });
                    if (this.brandId) this.loadModels(false);
                    if (this.provinceId) this.loadCities(false);
                },
                async loadModels(resetModel = true) {
                    this.modelsController?.abort();
                    this.modelsController = null;
                    if (resetModel) {
                        this.modelId = '';
                        this.attributes = [];
                        this.values = {};
                        window.dispatchEvent(new CustomEvent('listing-attributes-loaded', {
                            detail: {
                                attributes: [],
                                values: {}
                            }
                        }));
                    }
                    this.models = [];
                    if (!this.brandId) return;
                    const controller = new AbortController();
                    this.modelsController = controller;
                    this.modelsLoading = true;
                    try {
                        const response = await fetch(
                            `${this.modelsEndpoint}?brand_id=${encodeURIComponent(this.brandId)}`, {
                                signal: controller.signal,
                                headers: {
                                    Accept: 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest'
                                }
                            });
                        if (!response.ok) throw new Error('Model request failed');
                        this.models = await response.json();
                    } catch (error) {
                        if (error.name !== 'AbortError') this.models = [];
                    } finally {
                        if (this.modelsController === controller) {
                            this.modelsController = null;
                            this.modelsLoading = false;
                        }
                    }
                },
                async loadAttributes() {
                    this.attributesController?.abort();
                    this.attributesController = null;
                    if (!this.modelId) {
                        this.attributes = [];
                        this.attributesLoading = false;
                        return;
                    }
                    const controller = new AbortController();
                    this.attributesController = controller;
                    this.attributesLoading = true;
                    try {
                        const response = await fetch(
                        `${this.attributesEndpoint}/${this.modelId}/attributes?all=1`, {
                            signal: controller.signal
                        });
                        if (!response.ok) throw new Error('Attribute request failed');
                        this.attributes = await response.json();
                        window.dispatchEvent(new CustomEvent('listing-attributes-loaded', {
                            detail: {
                                attributes: this.attributes,
                                values: this.values
                            }
                        }));
                    } catch (error) {
                        if (error.name !== 'AbortError') {
                            this.attributes = [];
                            window.dispatchEvent(new CustomEvent('listing-attributes-loaded', {
                                detail: {
                                    attributes: [],
                                    values: this.values
                                }
                            }));
                        }
                    } finally {
                        if (this.attributesController === controller) {
                            this.attributesController = null;
                            this.attributesLoading = false;
                        }
                    }
                },
                async loadCities(resetCity = true) {
                    this.citiesController?.abort();
                    this.citiesController = null;
                    if (resetCity) this.cityId = '';
                    this.cities = [];
                    if (!this.provinceId) {
                        this.citiesLoading = false;
                        return;
                    }
                    const controller = new AbortController();
                    this.citiesController = controller;
                    this.citiesLoading = true;
                    try {
                        const response = await fetch(`${this.citiesEndpoint}/${this.provinceId}/cities`, {
                            signal: controller.signal
                        });
                        if (!response.ok) throw new Error('City request failed');
                        this.cities = await response.json();
                    } catch (error) {
                        if (error.name !== 'AbortError') this.cities = [];
                    } finally {
                        if (this.citiesController === controller) {
                            this.citiesController = null;
                            this.citiesLoading = false;
                        }
                    }
                },
                async searchUsers() {
                    this.usersController?.abort();
                    this.usersController = null;
                    if (this.userQuery.trim().length < 2) {
                        this.userResults = [];
                        return;
                    }
                    const controller = new AbortController();
                    this.usersController = controller;
                    try {
                        const response = await fetch(
                            `${this.usersEndpoint}?q=${encodeURIComponent(this.userQuery)}`, {
                                signal: controller.signal
                            });
                        if (!response.ok) throw new Error('User request failed');
                        this.userResults = await response.json();
                    } catch (error) {
                        if (error.name !== 'AbortError') this.userResults = [];
                    } finally {
                        if (this.usersController === controller) this.usersController = null;
                    }
                },
                selectUser(user) {
                    this.userId = user.id;
                    this.userQuery = user.label;
                    this.selectedUserLabel = `${user.label} · ${user.mobile || user.email || ''}`;
                    this.userResults = [];
                    window.dispatchEvent(new CustomEvent('listing-media-user-changed', { detail: { userId: user.id } }));
                },
            });

        const adminListingRoot = document.querySelector('[x-data^="adminListingForm"]');
        if (adminListingRoot && window.Alpine) {
            if (adminListingRoot._x_dataStack) window.Alpine.destroyTree(adminListingRoot);
            window.Alpine.initTree(adminListingRoot);
        }
    </script>
</x-admin-layout>
