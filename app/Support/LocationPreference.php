<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Sadegh19b\LaravelIranCities\Models\City;
use Sadegh19b\LaravelIranCities\Models\Province;

final class LocationPreference
{
    public const COOKIE = 'digistocki_location';

    /** @return array{province_id:?int,city_ids:array<int,int>} */
    public static function resolve(Request $request): array
    {
        $source = $request->hasAny(['province_id', 'city_id', 'city_ids'])
            ? $request->all()
            : self::cookiePayload($request);

        $provinceId = self::positiveInt($source['province_id'] ?? null);
        if ($provinceId && ! Province::query()->whereKey($provinceId)->exists()) {
            $provinceId = null;
        }

        $cityIds = collect((array) ($source['city_ids'] ?? []))
            ->push($source['city_id'] ?? null)
            ->map(fn ($id): ?int => self::positiveInt($id))
            ->filter()
            ->unique()
            ->values();

        $cities = $cityIds->isNotEmpty()
            ? City::query()->whereIn('id', $cityIds->all())->get(['id', 'province_id'])
            : collect();

        if ($cities->count() !== $cityIds->count()) {
            $cityIds = $cityIds->intersect($cities->modelKeys())->values();
        }

        if ($provinceId) {
            $cityIds = $cityIds->filter(fn (int $cityId): bool => (int) $cities->firstWhere('id', $cityId)?->province_id === $provinceId)->values();
        } elseif ($cities->isNotEmpty() && $cities->pluck('province_id')->unique()->count() === 1) {
            $provinceId = (int) $cities->first()->province_id;
        } else {
            $cityIds = collect();
        }

        return [
            'province_id' => $provinceId,
            'city_ids' => $cityIds->map(fn (int $id): int => (int) $id)->all(),
        ];
    }

    /** @param Builder $query */
    public static function apply(Builder $query, array $location): Builder
    {
        return $query
            ->when($location['province_id'] ?? null, fn (Builder $query, int $provinceId) => $query->where('province_id', $provinceId))
            ->when(! empty($location['city_ids']), fn (Builder $query) => $query->whereIn('city_id', $location['city_ids']));
    }

    /** @return array{province_id:?int,city_ids:array<int,int>,label:string} */
    public static function viewPayload(Request $request): array
    {
        $location = self::resolve($request);
        $province = $location['province_id']
            ? Province::query()->find($location['province_id'], ['id', 'name'])
            : null;
        $cities = $location['city_ids'] !== []
            ? City::query()->whereIn('id', $location['city_ids'])->orderBy('name')->get(['id', 'name'])
            : collect();

        $label = match (true) {
            $cities->count() === 1 => (string) $cities->first()->name,
            $cities->count() > 1 => $cities->count().' شهر',
            $province !== null => (string) $province->name,
            default => 'همه ایران',
        };

        return [...$location, 'label' => $label];
    }

    private static function cookiePayload(Request $request): array
    {
        $raw = $request->cookie(self::COOKIE);
        if (! is_string($raw) || $raw === '') {
            return [];
        }

        $payload = json_decode($raw, true);

        return is_array($payload) ? $payload : [];
    }

    private static function positiveInt(mixed $value): ?int
    {
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    }
}
