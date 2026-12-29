<?php

namespace App\Services\PriceLists;

use App\Models\Attribute;
use App\Models\PhoneModel;
use App\Models\SellerStore;
use App\Models\User;
use App\Services\ListingImport\ListingImportParserRegistry;
use Illuminate\Validation\ValidationException;

class PriceListImportService
{
    public function __construct(private readonly ListingImportParserRegistry $parsers) {}

    /** @return array{items: array<int, array<string, mixed>>, title: string} */
    public function analyze(User $seller, SellerStore $store, string $text, ?string $title): array
    {
        if ($store->user_id !== $seller->id || ! $store->isPubliclyEnabled()) {
            throw ValidationException::withMessages(['store_id' => 'فروشگاه انتخاب‌شده برای انتشار مجاز نیست.']);
        }

        $parserModel = $store->listingImportParser;
        if (! $parserModel?->is_active) {
            throw ValidationException::withMessages(['text' => 'قالب ایمپورت این فروشگاه فعال نیست.']);
        }

        $result = $this->parsers->make($parserModel, $store->listing_import_price_unit)->parse($text);
        $items = $result['items'] ?? [];
        if ($items === []) {
            throw ValidationException::withMessages(['text' => 'از این متن محصول قابل تشخیصی پیدا نشد.']);
        }
        if (count($items) > max(1, (int) config('price_lists.max_rows', 100))) {
            throw ValidationException::withMessages(['text' => 'تعداد ردیف‌ها بیشتر از سقف مجاز این لیست است.']);
        }

        $attributeIds = collect($items)->flatMap(fn (array $item) => array_keys((array) ($item['attributes'] ?? [])))
            ->map(fn ($id) => (int) $id)->filter()->unique()->values();
        $attributes = $attributeIds->isEmpty()
            ? collect()
            : Attribute::query()->whereIn('id', $attributeIds)->get(['id', 'slug', 'name'])->keyBy('id');

        foreach ($items as $index => &$item) {
            $modelId = filter_var($item['phone_model_id'] ?? null, FILTER_VALIDATE_INT);
            $model = $modelId ? PhoneModel::query()->with('brand')->whereKey($modelId)->where('is_active', true)->first() : null;
            $item['phone_model_id'] = $model?->id;
            $item['brand_id'] = $model?->brand_id;
            $item['model_name'] = $model?->name_en ?: $model?->name_fa ?: $model?->name ?: (string) ($item['model_name'] ?? $item['model'] ?? '');
            $item['brand_name'] = $model?->brand?->name_en ?: $model?->brand?->name ?: ($item['brand_name'] ?? null);
            $item['price_toman'] = isset($item['price']) && is_numeric($item['price']) ? max(0, (int) $item['price']) : null;
            $item['price_confirmation_required'] = $item['price_toman'] !== null
                && ! preg_match('/(?:میلیارد|میلیون|هزار|تومان|تومن|ریال|\b(?:m|million|rial)\b)/iu', (string) ($item['raw'] ?? ''))
                && ! $store->listing_import_price_unit;

            $mapped = [];
            foreach ((array) ($item['attributes'] ?? []) as $attributeId => $value) {
                $attribute = $attributes->get((int) $attributeId);
                if ($attribute) {
                    $mapped[$attribute->slug ?: 'attribute_'.$attribute->id] = $value;
                }
            }
            $item['structured_attributes'] = $mapped;
            $item['color_value'] = $item['color'] ?? $mapped['color'] ?? null;
            $item['storage_value'] = $this->capacityLabel($mapped['storage'] ?? null);
            $item['ram_value'] = $this->capacityLabel($mapped['ram'] ?? null);
            $item['battery_value'] = $mapped['battery_health'] ?? $mapped['battery'] ?? null;
            $item['source_index'] = $index;
        }
        unset($item);

        $resolvedTitle = trim((string) $title);
        if ($resolvedTitle === '') {
            $resolvedTitle = 'لیست قیمت '.now('Asia/Tehran')->format('Y/m/d');
        }

        return ['items' => $items, 'title' => mb_substr($resolvedTitle, 0, 160)];
    }

    /** @param array<string, mixed> $source @param array<string, mixed> $submitted @return array<string, mixed> */
    public function validatedItem(array $source, array $submitted): array
    {
        $enabled = filter_var($submitted['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
        if (! $enabled) {
            return [];
        }

        $modelId = filter_var($submitted['model_id'] ?? $source['phone_model_id'] ?? null, FILTER_VALIDATE_INT);
        $candidateIds = collect($source['model_candidates'] ?? [])->pluck('phone_model_id')->map(fn ($id) => (int) $id);
        $manual = filter_var($submitted['manual'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($modelId && ! $manual && (int) ($source['phone_model_id'] ?? 0) !== $modelId && ! $candidateIds->contains($modelId)) {
            throw ValidationException::withMessages(['rows' => 'مدل انتخاب‌شده در پیشنهادهای همین ردیف نیست. پیش‌نمایش را دوباره بسازید.']);
        }

        $model = $modelId ? PhoneModel::query()->with('brand')->whereKey($modelId)->where('is_active', true)->first() : null;
        if (! $model) {
            throw ValidationException::withMessages(['rows' => 'برای همه ردیف‌های فعال باید یک مدل معتبر از کاتالوگ انتخاب کنید.']);
        }
        $price = isset($submitted['price_toman']) && $submitted['price_toman'] !== '' ? (int) $submitted['price_toman'] : null;
        if ($price === null || $price <= 0) {
            throw ValidationException::withMessages(['rows' => 'مبلغ هر ردیف باید بیشتر از صفر باشد.']);
        }
        if (($source['price_confirmation_required'] ?? false) && ! filter_var($submitted['price_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw ValidationException::withMessages(['rows' => 'واحد مبلغ مبهم است. مبلغ نمایش‌داده‌شده را بررسی و تأیید کنید یا آن را ویرایش کنید.']);
        }

        return [
            'phone_model_id' => $model->id,
            'brand_id' => $model->brand_id,
            'model_name' => (string) ($model->name_en ?: $model->name_fa ?: $model->name),
            'brand_name' => $model->brand?->name_en ?: $model->brand?->name,
            'color' => $this->nullableText($submitted['color'] ?? null, 100),
            'storage' => $this->nullableText($submitted['storage'] ?? null, 32),
            'ram' => $this->nullableText($submitted['ram'] ?? null, 32),
            'battery_health' => isset($submitted['battery_health']) && $submitted['battery_health'] !== '' ? (int) $submitted['battery_health'] : null,
            'condition' => in_array($submitted['condition'] ?? null, ['new', 'used'], true) ? $submitted['condition'] : null,
            'price_toman' => $price,
            'price_unit_confirmed' => $price === null || ! ($source['price_confirmation_required'] ?? false)
                || filter_var($submitted['price_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'availability' => match ($submitted['availability'] ?? 'unknown') {
                'available' => true, 'unavailable' => false, default => null,
            },
            'description' => $this->nullableText($submitted['description'] ?? null, 1000),
            'attributes' => (array) ($source['structured_attributes'] ?? []),
            'source_text' => mb_substr((string) ($source['raw'] ?? ''), 0, 5000),
        ];
    }

    private function nullableText(mixed $value, int $limit): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : mb_substr(strip_tags($text), 0, $limit);
    }

    private function capacityLabel(mixed $value): ?string
    {
        if ($value === null || $value === '') return null;
        $text = trim((string) $value);
        if (! is_numeric($text) || preg_match('/(?:gb|tb|گیگ|ترابایت)/iu', $text)) return $text;
        $gigabytes = (int) $text;

        return $gigabytes === 1024 ? '1TB' : $gigabytes.'GB';
    }
}
