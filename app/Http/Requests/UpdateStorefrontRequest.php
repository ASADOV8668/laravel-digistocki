<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesStorefrontCoordinates;
use App\Models\StoreTermsVersion;
use App\Services\SystemOptions;
use App\Support\PersianDate;
use App\Support\PersianDigits;
use App\Support\SocialHandle;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStorefrontRequest extends FormRequest
{
    use ValidatesStorefrontCoordinates;

    public function authorize(): bool
    {
        return $this->user()?->is_active ?? false;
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
            'national_id' => $this->englishDigits($this->input('national_id')),
            'contact_phone' => $this->englishDigits($this->user()?->mobile),
            'business_license_expires_at' => $expiry,
            'store_enabled' => $this->boolean('store_enabled'),
            'remove_location' => $this->boolean('remove_location'),
            'instagram_url' => SocialHandle::normalize($this->input('instagram_url')),
            'telegram_url' => SocialHandle::normalize($this->input('telegram_url')),
            ...($this->exists('telegram_channel') ? ['telegram_channel' => $this->normalizeTelegramChannel($this->input('telegram_channel'))] : []),
            'whatsapp_url' => SocialHandle::normalize($this->input('whatsapp_url')),
            'bale_url' => SocialHandle::normalize($this->input('bale_url')),
            'rubika_url' => SocialHandle::normalize($this->input('rubika_url')),
            'website_url' => $this->normalizeWebsiteUrl($this->input('website_url')),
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
        $store = $this->user()?->storefront;
        $needsTerms = ! $store || $store->isRejected();
        $terms = $needsTerms ? StoreTermsVersion::current() : null;
        $currentYear = (int) PersianDate::format(now(), 'Y');
        $slugRules = ['string', 'min:3', 'max:80', 'regex:/^[a-z0-9]+(?:[_.][a-z0-9]+)*\z/'];

        if ($store) {
            $slugRules[] = $store->isRejected() ? 'required' : 'nullable';
            $slugRules[] = Rule::unique('seller_stores', 'slug')->ignore($store->id);
        } else {
            $slugRules[] = 'required';
            $slugRules[] = Rule::unique('seller_stores', 'slug');
        }

        return [
            'accept_terms' => $needsTerms ? ['required', 'accepted'] : ['nullable'],
            'terms_version_id' => $needsTerms ? ['required', 'integer', Rule::in($terms ? [$terms->id] : [])] : ['nullable'],
            'store_enabled' => ['nullable', 'boolean'],
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:100'],
            'national_id' => ['required', 'string', 'regex:/^\d{10}$/', Rule::unique('users', 'national_id')->ignore($this->user()?->id)],
            'name' => ['required', 'string', 'max:120'],
            'slug' => $slugRules,
            'business_license_number' => ['required', 'string', 'max:80'],
            'business_license_expires_at' => ['required', 'string', 'max:10'],
            'business_license_expires_at_year' => ['nullable', 'integer', 'between:'.$currentYear.','.($currentYear + 10)],
            'business_license_expires_at_month' => ['nullable', 'integer', 'between:1,12'],
            'business_license_expires_at_day' => ['nullable', 'integer', 'between:1,31'],
            'province_id' => ['required', 'integer', 'exists:provinces,id'],
            'city_id' => ['required', 'integer', Rule::exists('cities', 'id')->where(fn ($query) => $query->where('province_id', $this->input('province_id')))],
            'address' => ['required', 'string', 'max:1000'],
            ...$this->storefrontCoordinateRules(),
            'logo' => [Rule::requiredIf(fn (): bool => (! $store?->logo_path || $this->boolean('remove_logo')) && ! $this->hasFile('logo_camera')), 'file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:'.(app(SystemOptions::class)->maxImageUploadMb() * 1024)],
            'logo_camera' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:'.(app(SystemOptions::class)->maxImageUploadMb() * 1024)],
            'business_license' => [Rule::requiredIf(fn (): bool => (! $store?->business_license_path || $this->boolean('remove_business_license')) && ! $this->hasFile('business_license_camera')), 'file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:'.(app(SystemOptions::class)->maxImageUploadMb() * 1024)],
            'business_license_camera' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:'.(app(SystemOptions::class)->maxImageUploadMb() * 1024)],
            'exterior_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:'.(app(SystemOptions::class)->maxImageUploadMb() * 1024)],
            'exterior_image_camera' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:'.(app(SystemOptions::class)->maxImageUploadMb() * 1024)],
            'remove_logo' => ['nullable', 'boolean'],
            'remove_business_license' => ['nullable', 'boolean'],
            'remove_exterior_image' => ['nullable', 'boolean'],
            'contact_phone' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'instagram_url' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9._+\-]+$/'],
            'telegram_url' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9._+\-]+$/'],
            'telegram_channel' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z][A-Za-z0-9_]{4,31}$/', Rule::unique('seller_stores', 'telegram_channel')->ignore($store?->id)],
            'whatsapp_url' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9._+\-]+$/'],
            'bale_url' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9._+\-]+$/'],
            'rubika_url' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9._+\-]+$/'],
            'website_url' => ['nullable', 'url:http,https', 'max:255'],
        ];
    }

    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateStorefrontCoordinates($validator);
            $store = $this->user()?->storefront;
            if ($store && ! $store->isRejected() && filled($this->input('slug')) && $this->input('slug') !== $store->slug) {
                $validator->errors()->add('slug', 'آدرس فروشگاه پس از ایجاد قابل تغییر نیست و فقط مدیریت می‌تواند آن را تغییر دهد.');
            }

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

    public function messages(): array
    {
        return [
            'accept_terms.accepted' => 'پذیرش شرایط و قوانین فروشگاه الزامی است.',
            'accept_terms.required' => 'پذیرش شرایط و قوانین فروشگاه الزامی است.',
            'terms_version_id.in' => 'نسخه قوانین تغییر کرده است. صفحه را تازه‌سازی و قوانین را دوباره بررسی کنید.',
            'slug.regex' => 'شناسه اینترنتی فروشگاه فقط می‌تواند شامل حروف انگلیسی کوچک، عدد، زیرخط (_) و نقطه (.) باشد؛ آدرس دقیق فروشگاه می‌تواند فارسی باشد.',
            'contact_phone.regex' => 'شماره تماس باید دقیقاً ۱۱ رقم و با ۰۹ شروع شود.',
            'national_id.regex' => 'کد ملی باید دقیقاً ۱۰ رقم باشد.',
            'national_id.unique' => 'این کد ملی قبلاً برای کاربر دیگری ثبت شده است.',
            'instagram_url.regex' => 'نام کاربری اینستاگرام باید فقط شامل حروف انگلیسی، عدد، نقطه، زیرخط یا خط تیره باشد.',
            'telegram_url.regex' => 'نام کاربری تلگرام باید فقط شامل حروف انگلیسی، عدد، نقطه، زیرخط یا خط تیره باشد.',
            'telegram_channel.regex' => 'شناسه کانال تلگرام باید ۵ تا ۳۲ حرف انگلیسی، عدد یا زیرخط باشد و با حرف انگلیسی شروع شود.',
            'telegram_channel.unique' => 'این کانال تلگرام قبلاً برای فروشگاه دیگری ثبت شده است.',
            'whatsapp_url.regex' => 'شناسه واتساپ باید فقط شامل حروف انگلیسی، عدد، نقطه، زیرخط یا خط تیره باشد.',
            'bale_url.regex' => 'نام کاربری بله باید فقط شامل حروف انگلیسی، عدد، نقطه، زیرخط یا خط تیره باشد.',
            'rubika_url.regex' => 'نام کاربری روبیکا باید فقط شامل حروف انگلیسی، عدد، نقطه، زیرخط یا خط تیره باشد.',
            'business_license.image' => 'تصویر جواز کسب باید یک فایل تصویری معتبر باشد.',
            'business_license.max' => 'حجم تصویر جواز کسب نباید بیشتر از '.app(SystemOptions::class)->maxImageUploadMb().' مگابایت باشد.',
            'business_license_camera.max' => 'حجم تصویر جواز کسب نباید بیشتر از '.app(SystemOptions::class)->maxImageUploadMb().' مگابایت باشد.',
            'logo.max' => 'حجم لوگوی فروشگاه نباید بیشتر از '.app(SystemOptions::class)->maxImageUploadMb().' مگابایت باشد.',
            'logo_camera.max' => 'حجم لوگوی فروشگاه نباید بیشتر از '.app(SystemOptions::class)->maxImageUploadMb().' مگابایت باشد.',
            'exterior_image.max' => 'حجم تصویر نمای بیرونی فروشگاه نباید بیشتر از '.app(SystemOptions::class)->maxImageUploadMb().' مگابایت باشد.',
            'exterior_image_camera.max' => 'حجم تصویر نمای بیرونی فروشگاه نباید بیشتر از '.app(SystemOptions::class)->maxImageUploadMb().' مگابایت باشد.',
            'business_license.required' => 'برای حذف تصویر قبلی جواز کسب، تصویر جدید را انتخاب کنید.',
            'logo.required' => 'تصویر لوگوی فروشگاه الزامی است؛ برای حذف لوگوی قبلی، تصویر جدید را انتخاب کنید.',
            'exterior_image.image' => 'تصویر نمای بیرونی فروشگاه باید یک فایل تصویری معتبر باشد.',
        ];
    }

    private function englishDigits(mixed $value): ?string
    {
        return $value === null ? null : PersianDigits::toEnglish((string) $value);
    }

    private function normalizeSlug(mixed $value): ?string
    {
        return $value === null ? null : strtolower(trim((string) $value));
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

    private function normalizeWebsiteUrl(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return preg_match('#^https?://#i', $value) === 1 ? $value : 'https://'.$value;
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
}
