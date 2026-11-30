<?php

namespace App\Http\Requests;

use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Listing;
use App\Models\PhoneModel;
use App\Services\DefaultListingImage;
use App\Services\ListingAttributeValidator;
use App\Services\ListingRules;
use App\Services\SystemOptions;
use App\Support\ListingTitle;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class StoreListingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $store = $this->user()?->storefront;
        $location = [];

        if ($store) {
            $location = [
                'province_id' => $store->province_id,
                'city_id' => $store->city_id,
            ];
        }

        $title = trim((string) $this->input('title'));
        if ($this->boolean('camera_listing') && $this->filled('device_type')) {
            $title = ListingTitle::generateForCamera(
                $this->integer('brand_id'),
                $this->integer('phone_model_id'),
                (array) $this->input('attributes', []),
            ) ?? '';
        } elseif ($title === '') {
            $title = ListingTitle::generate(
                $this->integer('brand_id'),
                $this->integer('phone_model_id'),
                (array) $this->input('attributes', []),
            );
        }

        $this->merge(array_filter([
            ...$location,
            'title' => $title,
        ], static fn (mixed $value): bool => $value !== null));
    }

    public function authorize(): bool
    {
        return $this->user()?->is_active ?? false;
    }

    protected function failedValidation(Validator $validator): void
    {
        if ($this->user() && ! app(ListingRules::class)->canCreate($this->user())) {
            throw new HttpResponseException(
                redirect()->route('home')->with('status', 'ثبت آگهی برای این حساب در حال حاضر فعال نیست. اعتبار فروشگاه، وضعیت دسترسی کاربر و محدودیت ثبت آگهی را بررسی کنید.')
            );
        }

        parent::failedValidation($validator);
    }

    public function rules(): array
    {
        $store = $this->user()?->storefront;
        $locationRequirement = ! $this->user()?->isAdmin() && $store?->province_id && $store?->city_id
            ? 'required'
            : 'nullable';
        $imageRules = ['nullable', 'array', 'max:'.app(SystemOptions::class)->maxImageUploadCount()];
        $mediaCount = count(array_filter((array) $this->input('media_ids', []), static fn ($id) => filled($id)));
        $cloneHasImages = $this->integer('clone') > 0
            && Listing::query()
                ->where('user_id', $this->user()?->id)
                ->whereKey($this->integer('clone'))
                ->whereHas('images')
                ->exists();
        if (! $this->user()?->isAdmin() && $store?->province_id && $store?->city_id && ! $cloneHasImages && $mediaCount === 0
            && ! $this->hasGalleryImage()) {
            $imageRules = ['required', 'array', 'min:1', 'max:'.app(SystemOptions::class)->maxImageUploadCount()];
        }
        if ($this->boolean('camera_listing')) {
            $imageRules = ['required', 'array', 'min:1', 'max:'.app(SystemOptions::class)->maxImageUploadCount()];
        }
        $priceRules = ['nullable', 'integer', 'min:0'];
        if (app(SystemOptions::class)->allowContactPrice()) {
            $priceRules[] = 'required_unless:price_on_request,1';
        } else {
            $priceRules[] = 'required';
        }

        return [
            'camera_listing' => ['sometimes', 'boolean'],
            'device_type' => ['sometimes', 'required', Rule::in(array_keys(PhoneModel::DEVICE_TYPES))],
            'brand_id' => ['required', 'integer', 'exists:brands,id'],
            'phone_model_id' => ['required', 'integer', 'exists:phone_models,id'],
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => $priceRules,
            'price_on_request' => ['nullable', 'boolean'],
            'is_negotiable' => ['nullable', 'boolean'],
            'province_id' => [$locationRequirement, 'integer', 'exists:provinces,id'],
            'city_id' => [$locationRequirement, 'integer', Rule::exists('cities', 'id')->where(fn ($query) => $query->where('province_id', $this->input('province_id')))],
            'attributes' => ['nullable', 'array'],
            'attributes.*' => ['nullable'],
            'images' => $imageRules,
            'images.*' => ['file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:'.(app(SystemOptions::class)->maxImageUploadMb() * 1024)],
            'primary_image_index' => ['nullable', 'integer', 'min:0'],
            'primary_image_id' => ['nullable', 'integer', 'min:1'],
            'media_ids' => ['nullable', 'array', 'max:'.app(SystemOptions::class)->maxImageUploadCount()],
            'media_ids.*' => ['integer', 'distinct', 'exists:media,id'],
            'media_primary_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    private function hasGalleryImage(): bool
    {
        $model = PhoneModel::query()->find($this->integer('phone_model_id'));
        $colorId = Attribute::query()->where('slug', 'color')->value('id');
        $attributes = (array) $this->input('attributes', []);
        $color = $colorId ? ($attributes[$colorId] ?? null) : null;

        return $model && app(DefaultListingImage::class)
            ->forModel($model->id, $model->slug, is_string($color) ? $color : null) !== null;
    }

    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->user()?->isAdmin()) {
                $brand = Brand::query()->find($this->integer('brand_id'));
                if (! $brand?->is_active || ! $brand?->can_post_listings) {
                    $validator->errors()->add('brand_id', 'ثبت آگهی برای این برند در حال حاضر فعال نیست.');
                }
            }

            $totalImages = count(array_filter((array) $this->file('images', [])))
                + count(array_filter((array) $this->input('media_ids', []), static fn ($id) => filled($id)));
            if ($totalImages > app(SystemOptions::class)->maxImageUploadCount()) {
                $validator->errors()->add('images', 'تعداد تصاویر انتخاب‌شده بیشتر از حد مجاز تنظیمات است.');
            }

            if ($this->boolean('price_on_request') && ! app(SystemOptions::class)->allowContactPrice()) {
                $validator->errors()->add('price_on_request', 'امکان انتخاب «تماس بگیرید» در تنظیمات سیستم فعال نیست.');
            }

            $model = PhoneModel::query()->find($this->integer('phone_model_id'));
            if (! $model || $model->brand_id !== $this->integer('brand_id')) {
                return;
            }

            if ($this->boolean('camera_listing') && $this->filled('device_type')) {
                if ($model->device_type !== $this->input('device_type')) {
                    $validator->errors()->add('device_type', 'مدل انتخاب‌شده با نوع کالا مطابقت ندارد.');
                }

                $choices = Attribute::query()->where('is_active', true)->visibleForModel($model->id)
                    ->whereIn('slug', ['storage', 'color'])->with('optionRestrictions')->get();
                foreach ($choices as $attribute) {
                    $options = $attribute->optionsForModel($model->id);
                    $value = $this->input('attributes.'.$attribute->id);
                    if ($options !== [] && (! is_scalar($value) || ! in_array((string) $value, $options, true))) {
                        $validator->errors()->add('attributes.'.$attribute->id, 'یکی از گزینه‌های تعریف‌شده برای این مدل را انتخاب کنید.');
                    }
                }
            }

            $errors = app(ListingAttributeValidator::class)->errors($model, (array) $this->input('attributes', []));

            foreach ($errors as $field => $message) {
                $validator->errors()->add($field, $message);
            }
        });
    }

    public function messages(): array
    {
        return [
            'brand_id.required' => 'انتخاب برند الزامی است.',
            'phone_model_id.required' => 'انتخاب مدل الزامی است.',
            'title.required' => 'عنوان آگهی را وارد کنید.',
            'price.required' => 'قیمت را وارد کنید یا گزینه «تماس بگیرید» را انتخاب کنید.',
            'images.required' => 'حداقل یک تصویر برای آگهی انتخاب کنید.',
            'images.min' => 'حداقل یک تصویر برای آگهی انتخاب کنید.',
            'images.max' => 'تعداد تصاویر انتخاب‌شده بیشتر از حد مجاز تنظیمات است.',
            'images.*.max' => 'حجم هر تصویر نباید بیشتر از '.app(SystemOptions::class)->maxImageUploadMb().' مگابایت باشد.',
            'city_id.exists' => 'شهر انتخاب‌شده با استان انتخابی مطابقت ندارد.',
            'media_ids.*.exists' => 'یکی از تصاویر انتخاب‌شده از رسانه‌های شما نیست.',
        ];
    }
}
