<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\ValidatesStorefrontCoordinates;
use App\Models\SellerStore;
use App\Services\SystemOptions;
use App\Support\PersianDate;
use App\Support\PersianDigits;
use App\Support\SocialHandle;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

class UpdateStorefrontRequest extends FormRequest
{
    use ValidatesStorefrontCoordinates;

    public function authorize(): bool
    {
        return $this->user()?->canAccessAdminArea('storefronts') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $expiry = PersianDate::fromParts(
            $this->input('business_license_expires_at_year'),
            $this->input('business_license_expires_at_month'),
            $this->input('business_license_expires_at_day'),
        ) ?? $this->englishDigits($this->input('business_license_expires_at'));

        $this->merge([
            'slug' => $this->normalizeSlug($this->input('slug')),
            'store_enabled' => $this->boolean('store_enabled'),
            'admin_disabled' => $this->boolean('admin_disabled'),
            'remove_location' => $this->boolean('remove_location'),
            'national_id' => $this->englishDigits($this->input('national_id')),
            'contact_phone' => $this->englishDigits($this->input('contact_phone')),
            'business_license_expires_at' => $expiry,
            'approval_status' => $this->input('approval_status') ?: ($this->route('user')?->storefront?->approval_status ?? 'pending'),
            'listing_approval_mode' => $this->input('listing_approval_mode') ?: ($this->route('user')?->storefront?->listing_approval_mode ?? SellerStore::LISTING_APPROVAL_MANUAL),
            'instagram_url' => SocialHandle::normalize($this->input('instagram_url')),
            'telegram_url' => SocialHandle::normalize($this->input('telegram_url')),
            ...($this->exists('telegram_channel') ? ['telegram_channel' => $this->normalizeTelegramChannel($this->input('telegram_channel'))] : []),
            'whatsapp_url' => SocialHandle::normalize($this->input('whatsapp_url')),
            'bale_url' => SocialHandle::normalize($this->input('bale_url')),
            'rubika_url' => SocialHandle::normalize($this->input('rubika_url')),
            'remove_logo' => $this->boolean('remove_logo'),
            'remove_business_license' => $this->boolean('remove_business_license'),
            'remove_exterior_image' => $this->boolean('remove_exterior_image'),
        ]);
        foreach (['latitude', 'longitude'] as $coordinate) {
            if ($this->exists($coordinate)) {
                $this->merge([$coordinate => $this->englishDigits($this->input($coordinate))]);
            }
        }
    }

    public function rules(): array
    {
        $user = $this->route('user');
        $store = $user?->storefront;
        $currentYear = (int) PersianDate::format(now(), 'Y');

        return [
            'store_enabled' => ['boolean'],
            'admin_disabled' => ['boolean'],
            'telegram_bot_authorized' => ['sometimes', 'boolean'],
            'approval_status' => ['required', 'in:pending,approved,rejected'],
            'listing_approval_mode' => ['required', 'in:manual,free'],
            'can_post_listings' => ['sometimes', 'boolean'],
            'price_list_publishing_enabled' => ['sometimes', 'boolean'],
            'listing_import_parser_id' => [
                'sometimes', 'nullable', 'integer',
                Rule::exists('listing_import_parsers', 'id')->where(fn ($query) => $query
                    ->where(fn ($allowed) => $allowed->where('is_active', true)->orWhere('id', $user?->storefront?->listing_import_parser_id))),
            ],
            'listing_import_price_unit' => ['nullable', Rule::in(['toman', 'thousand_toman', 'million_toman', 'rial'])],
            'rejection_reason' => ['nullable', 'string', 'max:1000'],
            'first_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'national_id' => ['nullable', 'string', 'regex:/^\d{10}$/'],
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required', 'string', 'min:3', 'max:80', 'regex:/^[a-z0-9]+(?:[_.][a-z0-9]+)*\z/',
                ...($this->input('approval_status') === 'rejected' ? [] : [Rule::unique('seller_stores', 'slug')->ignore($store?->id)]),
            ],
            'business_license_number' => ['nullable', 'string', 'max:80'],
            'business_license_expires_at' => ['nullable', 'string', 'max:10'],
            'business_license_expires_at_year' => ['nullable', 'integer', 'between:'.$currentYear.','.($currentYear + 10)],
            'business_license_expires_at_month' => ['nullable', 'integer', 'between:1,12'],
            'business_license_expires_at_day' => ['nullable', 'integer', 'between:1,31'],
            'province_id' => ['nullable', 'integer', 'exists:provinces,id'],
            'city_id' => ['nullable', 'integer', Rule::exists('cities', 'id')->where(fn ($query) => $query->where('province_id', $this->input('province_id')))],
            'logo' => [Rule::requiredIf(fn (): bool => (! $store?->logo_path || $this->boolean('remove_logo')) && ! $this->hasFile('logo_camera')), 'file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:'.(app(SystemOptions::class)->maxImageUploadMb() * 1024)],
            'logo_camera' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:'.(app(SystemOptions::class)->maxImageUploadMb() * 1024)],
            'business_license' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:'.(app(SystemOptions::class)->maxImageUploadMb() * 1024)],
            'business_license_camera' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:'.(app(SystemOptions::class)->maxImageUploadMb() * 1024)],
            'exterior_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:'.(app(SystemOptions::class)->maxImageUploadMb() * 1024)],
            'exterior_image_camera' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:'.(app(SystemOptions::class)->maxImageUploadMb() * 1024)],
            'remove_logo' => ['nullable', 'boolean'],
            'remove_business_license' => ['nullable', 'boolean'],
            'remove_exterior_image' => ['nullable', 'boolean'],
            'address' => ['nullable', 'string', 'max:1000'],
            ...$this->storefrontCoordinateRules(),
            'contact_phone' => ['nullable', 'string', 'regex:/^09\d{9}$/'],
            'instagram_url' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9._+\-]+$/'],
            'telegram_url' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9._+\-]+$/'],
            'telegram_channel' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z][A-Za-z0-9_]{4,31}$/', Rule::unique('seller_stores', 'telegram_channel')->ignore($store?->id)],
            'whatsapp_url' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9._+\-]+$/'],
            'bale_url' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9._+\-]+$/'],
            'rubika_url' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9._+\-]+$/'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999999'],
        ];
    }

    protected function withValidator(Validator $validator): void
    {
        if ($this->input('approval_status') === 'rejected' && ! filled($this->input('rejection_reason'))) {
            $validator->errors()->add('rejection_reason', 'برای وضعیت ردشده، علت رد را وارد کنید.');
        }

        $validator->after(function (Validator $validator): void {
            $this->validateStorefrontCoordinates($validator);
            $this->validateDistinctImages($validator);

            $nationalId = (string) $this->input('national_id');
            if (preg_match('/^\d{10}$/', $nationalId) === 1 && ! $this->isValidNationalId($nationalId)) {
                $validator->errors()->add('national_id', 'کد ملی واردشده معتبر نیست.');
            }

            $dateParts = array_filter([
                $this->input('business_license_expires_at_year'),
                $this->input('business_license_expires_at_month'),
                $this->input('business_license_expires_at_day'),
            ], static fn (mixed $part): bool => filled($part));

            if ($dateParts !== [] && count($dateParts) !== 3) {
                $validator->errors()->add('business_license_expires_at', 'روز، ماه و سال تاریخ اتمام اعتبار جواز کسب را کامل انتخاب کنید.');
            } elseif (filled($this->input('business_license_expires_at'))) {
                $expiry = PersianDate::parseDate($this->input('business_license_expires_at'));
                if (! $expiry) {
                    $validator->errors()->add('business_license_expires_at', 'تاریخ اتمام اعتبار جواز کسب معتبر نیست.');
                } elseif ($expiry->lt(now()->startOfDay())) {
                    $validator->errors()->add('business_license_expires_at', 'تاریخ اتمام اعتبار جواز کسب باید از امروز به بعد باشد.');
                }
            }
        });
    }

    private function validateDistinctImages(Validator $validator): void
    {
        $seen = [];
        foreach (['logo', 'business_license', 'exterior_image'] as $field) {
            $input = $this->hasFile($field.'_camera') ? $field.'_camera' : $field;
            $file = $this->file($input);
            if (! $file instanceof UploadedFile || ! $file->isValid() || $validator->errors()->has($input)) {
                continue;
            }

            $hash = hash_file('sha256', $file->getPathname());
            if ($hash === false) {
                continue;
            }
            if (isset($seen[$hash])) {
                $validator->errors()->add($input, 'برای لوگو، جواز کسب و سردر فروشگاه تصویر جداگانه انتخاب کنید. یک تصویر در چند بخش انتخاب شده است.');

                return;
            }

            $seen[$hash] = true;
        }
    }

    public function messages(): array
    {
        return [
            'slug.regex' => 'شناسه اینترنتی فروشگاه فقط می‌تواند شامل حروف انگلیسی کوچک، عدد، زیرخط (_) و نقطه (.) باشد؛ آدرس دقیق فروشگاه می‌تواند فارسی باشد.',
            'contact_phone.regex' => 'شماره تماس باید دقیقاً ۱۱ رقم و با ۰۹ شروع شود.',
            'national_id.regex' => 'کد ملی باید دقیقاً ۱۰ رقم باشد.',
            'instagram_url.regex' => 'نام کاربری اینستاگرام باید فقط شامل حروف انگلیسی، عدد، نقطه، زیرخط یا خط تیره باشد.',
            'telegram_url.regex' => 'نام کاربری تلگرام باید فقط شامل حروف انگلیسی، عدد، نقطه، زیرخط یا خط تیره باشد.',
            'telegram_channel.regex' => 'شناسه کانال تلگرام باید ۵ تا ۳۲ حرف انگلیسی، عدد یا زیرخط باشد و با حرف انگلیسی شروع شود.',
            'telegram_channel.unique' => 'این کانال تلگرام قبلاً برای فروشگاه دیگری ثبت شده است.',
            'whatsapp_url.regex' => 'شناسه واتساپ باید فقط شامل حروف انگلیسی، عدد، نقطه، زیرخط یا خط تیره باشد.',
            'bale_url.regex' => 'نام کاربری بله باید فقط شامل حروف انگلیسی، عدد، نقطه، زیرخط یا خط تیره باشد.',
            'rubika_url.regex' => 'نام کاربری روبیکا باید فقط شامل حروف انگلیسی، عدد، نقطه، زیرخط یا خط تیره باشد.',
            'logo.required' => 'تصویر لوگوی فروشگاه الزامی است؛ برای حذف لوگوی قبلی، تصویر جدید را انتخاب کنید.',
            'logo.max' => 'حجم لوگوی فروشگاه نباید بیشتر از '.app(SystemOptions::class)->maxImageUploadMb().' مگابایت باشد.',
            'logo_camera.max' => 'حجم لوگوی فروشگاه نباید بیشتر از '.app(SystemOptions::class)->maxImageUploadMb().' مگابایت باشد.',
            'business_license.max' => 'حجم تصویر جواز کسب نباید بیشتر از '.app(SystemOptions::class)->maxImageUploadMb().' مگابایت باشد.',
            'business_license_camera.max' => 'حجم تصویر جواز کسب نباید بیشتر از '.app(SystemOptions::class)->maxImageUploadMb().' مگابایت باشد.',
            'exterior_image.max' => 'حجم تصویر نمای بیرونی فروشگاه نباید بیشتر از '.app(SystemOptions::class)->maxImageUploadMb().' مگابایت باشد.',
            'exterior_image_camera.max' => 'حجم تصویر نمای بیرونی فروشگاه نباید بیشتر از '.app(SystemOptions::class)->maxImageUploadMb().' مگابایت باشد.',
        ];
    }

    private function isValidNationalId(string $value): bool
    {
        if (count(array_unique(str_split($value))) === 1) {
            return false;
        }
        $sum = 0;
        for ($index = 0; $index < 9; $index++) {
            $sum += (int) $value[$index] * (10 - $index);
        }
        $remainder = $sum % 11;
        $control = (int) $value[9];

        return $remainder < 2 ? $control === $remainder : $control === 11 - $remainder;
    }

    private function englishDigits(mixed $value): ?string
    {
        return $value === null ? null : PersianDigits::toEnglish((string) $value);
    }

    private function normalizeTelegramChannel(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $value = preg_replace('#^https?://(?:www\\.)?t\\.me/#i', '', $value) ?? $value;
        $value = preg_replace('#^t\\.me/#i', '', $value) ?? $value;

        return strtolower(trim($value, "@/ \t\n\r\0\x0B"));
    }

    private function normalizeSlug(mixed $value): ?string
    {
        return $value === null ? null : strtolower(trim((string) $value));
    }
}
