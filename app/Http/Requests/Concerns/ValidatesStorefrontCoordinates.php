<?php

namespace App\Http\Requests\Concerns;

use App\Services\IranBoundary;
use Illuminate\Contracts\Validation\Validator;
use Throwable;

trait ValidatesStorefrontCoordinates
{
    protected function storefrontCoordinateRules(): array
    {
        return [
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'remove_location' => ['sometimes', 'boolean'],
        ];
    }

    protected function validateStorefrontCoordinates(Validator $validator): void
    {
        $hasLatitude = $this->exists('latitude');
        $hasLongitude = $this->exists('longitude');
        $latitude = $this->input('latitude');
        $longitude = $this->input('longitude');

        if ($hasLatitude !== $hasLongitude) {
            $validator->errors()->add('latitude', 'عرض و طول جغرافیایی باید با هم ارسال شوند.');

            return;
        }

        if (! filled($latitude) && ! filled($longitude)) {
            return;
        }

        if (! filled($latitude) || ! filled($longitude)) {
            $validator->errors()->add('latitude', 'ذخیره مختصات ناقص مجاز نیست. هر دو مختصات را انتخاب کنید.');

            return;
        }

        if ($validator->errors()->has('latitude') || $validator->errors()->has('longitude')) {
            return;
        }

        try {
            if (! app(IranBoundary::class)->contains((float) $latitude, (float) $longitude)) {
                $validator->errors()->add('latitude', 'موقعیت انتخاب‌شده خارج از محدوده ایران است. لطفاً محل فروشگاه را داخل ایران انتخاب کنید.');
            }
        } catch (Throwable) {
            $validator->errors()->add('latitude', 'اعتبارسنجی مرز ایران موقتاً در دسترس نیست؛ موقعیت فروشگاه ذخیره نشد.');
        }
    }
}
