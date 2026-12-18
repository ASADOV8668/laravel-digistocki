<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Sadegh19b\LaravelIranCities\Models\City;

final class ListingProximitySort
{
    /** Sort by the selected cities, then by distance between city centers when available. */
    public function apply(Builder $query, array $cityIds): void
    {
        $cityIds = array_values(array_unique(array_map('intval', $cityIds)));
        if ($cityIds === []) {
            $query->latest('published_at')->orderByDesc('id');

            return;
        }

        $ranks = array_fill_keys($cityIds, 0);
        if (Schema::hasColumns('cities', ['latitude', 'longitude'])) {
            $cities = City::query()->whereNotNull('latitude')->whereNotNull('longitude')
                ->get(['id', 'latitude', 'longitude']);
            $origins = $cities->whereIn('id', $cityIds);
            if ($origins->isNotEmpty()) {
                $distances = [];
                foreach ($cities as $city) {
                    if (isset($ranks[$city->id])) {
                        continue;
                    }
                    $distances[$city->id] = $origins->min(fn ($origin) => $this->distance(
                        (float) $origin->latitude, (float) $origin->longitude,
                        (float) $city->latitude, (float) $city->longitude,
                    ));
                }
                asort($distances);
                $rank = 1;
                foreach (array_keys($distances) as $id) {
                    $ranks[$id] = $rank++;
                }
            }
        }

        $cases = implode(' ', array_fill(0, count($ranks), 'WHEN ? THEN ?'));
        $bindings = [];
        foreach ($ranks as $id => $rank) {
            $bindings[] = $id;
            $bindings[] = $rank;
        }
        $query->orderByRaw("CASE city_id {$cases} ELSE ".(max($ranks) + 1).' END', $bindings)
            ->latest('published_at')->orderByDesc('id');
    }

    private function distance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $angle = sin(deg2rad($lat1)) * sin(deg2rad($lat2))
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * cos(deg2rad($lon1 - $lon2));

        return acos(max(-1, min(1, $angle)));
    }
}
