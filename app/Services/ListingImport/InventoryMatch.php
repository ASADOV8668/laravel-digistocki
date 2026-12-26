<?php

namespace App\Services\ListingImport;

use App\Models\Attribute;
use App\Models\Listing;
use App\Models\PhoneModel;
use App\Models\User;
use App\Support\PersianDigits;
use App\Support\StorageCapacity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Compares catalog attributes by ID, including attributes added after deployment.
 * Missing values never establish an exact match.
 */
class InventoryMatch
{
    private ?array $definitions = null;
    private array $types = [];
    private array $names = [];
    private array $coreByModel = [];

    public function preview(User $user, array $rows): array
    {
        $this->loadModelCores(array_filter(array_column($rows, 'phone_model_id')));
        $inventory = $this->inventory($user)->whereIn('phone_model_id', array_filter(array_column($rows, 'phone_model_id')))
            ->with('attributeValues')->get()->groupBy('phone_model_id');
        $seen = [];
        foreach ($rows as $index => &$row) {
            if (! ($row['supported'] ?? false)) {
                $row['inventory_state'] = 'unsupported';
                continue;
            }

            $result = $this->match($inventory->get($row['phone_model_id'], collect()), $row);
            $row = array_merge($row, $result);
            $key = $this->key($row);
            if ($key !== null) {
                $seen[$key][] = $index;
            }
        }
        unset($row);
        foreach ($seen as $indices) {
            if (count($indices) > 1) {
                foreach ($indices as $index) {
                    $rows[$index]['inventory_state'] = 'review';
                    unset($rows[$index]['inventory_match']);
                }
            }
        }

        return $rows;
    }

    public function find(User $user, array $row): array
    {
        $listings = $this->inventory($user)
            ->where('brand_id', $row['brand_id'])
            ->where('phone_model_id', $row['phone_model_id'])
            ->with('attributeValues')->get();

        return $this->match($listings, $row);
    }

    public function updatePrice(User $user, array $source, array $row, string $errorKey): Listing
    {
        $match = $source['inventory_match'] ?? null;
        $listing = $match ? $this->inventory($user)->where('brand_id', $row['brand_id'])
            ->where('phone_model_id', $row['phone_model_id'])->whereKey($match['id'])
            ->lockForUpdate()->with('attributeValues')->first() : null;
        $key = $this->key($row);
        if (! $listing || $key === null || $this->key($this->listingRow($listing)) !== $key
            || $listing->price !== $match['price'] || $listing->price_on_request !== $match['price_on_request']) {
            throw ValidationException::withMessages([$errorKey => 'آگهی مشابه یا مشخصات آن تغییر کرده است. پیش‌نمایش را دوباره بسازید.']);
        }

        $listing->update(['price' => $row['price_on_request'] ? null : $row['price'], 'price_on_request' => $row['price_on_request']]);

        return $listing;
    }

    public function listingRow(Listing $listing): array
    {
        return [
            'brand_id' => $listing->brand_id,
            'phone_model_id' => $listing->phone_model_id,
            'part_number' => $listing->part_number,
            'attributes' => $listing->attributeValues->mapWithKeys(fn ($value) => [
                $value->attribute_id => $value->value_json ?? $value->value_boolean
                    ?? $value->value_integer ?? $value->value_decimal ?? $value->value_string,
            ])->all(),
        ];
    }

    public function sameIdentity(Listing $listing, array $row): bool
    {
        $key = $this->key($row);

        return $key !== null && $key === $this->key($this->listingRow($listing->loadMissing('attributeValues')));
    }

    private function inventory(User $user): Builder
    {
        return Listing::query()->where('user_id', $user->id)->active()->where('is_user_disabled', false);
    }

    private function match($listings, array $row): array
    {
        $key = $this->key($row);
        $exact = collect();
        $candidates = [];
        $ambiguous = false;
        foreach ($listings as $listing) {
            if ((int) $listing->brand_id !== (int) $row['brand_id']) {
                continue;
            }
            $other = $this->listingRow($listing);
            $otherKey = $this->key($other);
            if ($key !== null && $key === $otherKey) {
                $exact->push($listing);
                continue;
            }
            $part = $this->partNumber($row);
            $otherPart = $this->partNumber($other);
            if ($part !== null && $otherPart !== null && $part !== $otherPart) {
                continue;
            }
            $a = $this->normalized($row['attributes'] ?? []);
            $b = $this->normalized($other['attributes']);
            $common = array_intersect_key($a, $b);
            $different = false;
            $knownDifference = false;
            $differences = [];
            foreach ($common as $id => $value) {
                if ($value !== $b[$id]) {
                    if (in_array($this->definitions[$id] ?? '', ['storage', 'color'], true)) {
                        $different = true;
                        break;
                    }
                    $knownDifference = true;
                    $differences[] = $this->names[$id] ?? $this->definitions[$id];
                }
            }
            if (! $different) {
                $ambiguous = $ambiguous || ! $knownDifference;
                if ($part !== $otherPart) {
                    $differences[] = 'پارت نامبر';
                }
                foreach (array_keys(array_diff_key($a, $b) + array_diff_key($b, $a)) as $id) {
                    $differences[] = $this->names[$id] ?? $this->definitions[$id];
                }
                $candidates[] = ['id' => $listing->id, 'title' => $listing->title,
                    'differences' => array_values(array_unique($differences))];
            }
        }

        if ($exact->count() === 1 && ! $ambiguous) {
            $listing = $exact->first();
            $samePrice = (bool) ($row['price_on_request'] ?? false) === $listing->price_on_request
                && (($row['price_on_request'] ?? false) || ($row['price'] ?? null) === $listing->price);
            return ['inventory_state' => $samePrice ? 'unchanged' : 'price_change',
                'inventory_match' => ['id' => $listing->id, 'title' => $listing->title,
                    'description' => $listing->description, 'price' => $listing->price,
                    'price_on_request' => $listing->price_on_request]];
        }

        if ($exact->isNotEmpty()) {
            foreach ($exact as $listing) {
                $candidates[] = ['id' => $listing->id, 'title' => $listing->title, 'differences' => []];
            }
        }

        return ['inventory_state' => $candidates !== [] ? 'review' : 'new',
            'inventory_candidates' => array_slice($candidates, 0, 5)];
    }

    private function key(array $row): ?string
    {
        $this->loadDefinitions();
        $values = $this->normalized($row['attributes'] ?? []);
        $slugs = array_intersect_key($this->definitions, $values);
        if (empty($row['brand_id']) || empty($row['phone_model_id'])) {
            return null;
        }
        $modelId = (int) $row['phone_model_id'];
        $this->coreByModel[$modelId] ??= PhoneModel::query()->find($modelId)?->attributes()
            ->whereIn('attributes.slug', ['storage', 'color'])->pluck('attributes.slug')->all() ?? ['storage', 'color'];
        foreach ($this->coreByModel[$modelId] as $required) {
            if (! in_array($required, $slugs, true)) {
                return null;
            }
        }
        if ($values === [] && $this->partNumber($row) === null) {
            return null;
        }

        return json_encode([(int) $row['brand_id'], (int) $row['phone_model_id'], $this->partNumber($row), $values], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function partNumber(array $row): ?string
    {
        $this->loadDefinitions();
        $id = array_search('part_number', $this->definitions, true);
        $value = $row['part_number'] ?? ($id !== false ? ($row['attributes'][$id] ?? null) : null);

        return is_scalar($value) && trim((string) $value) !== '' ? mb_strtoupper(trim((string) $value)) : null;
    }

    private function normalized(array $values): array
    {
        $this->loadDefinitions();
        $result = [];
        foreach ($values as $id => $value) {
            if (! isset($this->definitions[(int) $id]) || $this->definitions[(int) $id] === 'part_number' || $value === null || $value === '' || $value === []) {
                continue;
            }
            $slug = $this->definitions[(int) $id];
            $type = $this->types[(int) $id] ?? null;
            $normalize = static function ($item) use ($slug, $type): string {
                $text = mb_strtolower(trim((string) $item));
                $text = str_replace(['ي', 'ك', "\u{200C}"], ['ی', 'ک', ' '], $text);
                $text = preg_replace('/\s+/u', ' ', PersianDigits::toEnglish($text)) ?? $text;
                if ($slug === 'storage') {
                    return (string) (StorageCapacity::gigabytes($text) ?? $text);
                }
                if ($type === 'boolean' && in_array($text, ['true', 'false', '1', '0'], true)) {
                    return in_array($text, ['true', '1'], true) ? '1' : '0';
                }
                if (in_array($type, ['integer', 'decimal'], true) && is_numeric($text)) {
                    return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
                }
                return $text;
            };
            if (is_array($value)) {
                $value = array_map($normalize, $value);
                sort($value, SORT_STRING);
                $result[(int) $id] = $value;
            } elseif (is_scalar($value)) {
                $result[(int) $id] = $normalize(is_bool($value) ? (int) $value : $value);
            }
        }
        ksort($result);

        return $result;
    }

    private function loadDefinitions(): void
    {
        if ($this->definitions !== null) {
            return;
        }
        $attributes = Attribute::query()->get(['id', 'slug', 'type', 'name']);
        $this->definitions = $attributes->pluck('slug', 'id')->all();
        $this->names = $attributes->pluck('name', 'id')->all();
        $this->types = $attributes->mapWithKeys(fn (Attribute $attribute) => [$attribute->id => $attribute->type->value])->all();
    }

    private function loadModelCores(array $ids): void
    {
        $models = PhoneModel::query()->whereKey(array_unique($ids))
            ->with(['attributes' => fn ($query) => $query->whereIn('attributes.slug', ['storage', 'color'])])->get();
        foreach ($models as $model) {
            $this->coreByModel[$model->id] = $model->attributes->pluck('slug')->all();
        }
    }
}
