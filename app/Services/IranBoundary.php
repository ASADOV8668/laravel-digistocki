<?php

namespace App\Services;

use RuntimeException;

class IranBoundary
{
    private ?array $polygons = null;

    public function __construct(private readonly ?string $path = null) {}

    /**
     * GeoJSON stores coordinates as [longitude, latitude]. Points on the
     * country's outer or hole boundary are accepted deliberately.
     */
    public function contains(float $latitude, float $longitude): bool
    {
        if (! is_finite($latitude) || ! is_finite($longitude)
            || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            return false;
        }

        foreach ($this->polygons() as $polygon) {
            $outer = $this->pointInRing($longitude, $latitude, $polygon[0]);
            if ($outer === -1) {
                continue;
            }
            if ($outer === 0) {
                return true;
            }

            $insideHole = false;
            foreach (array_slice($polygon, 1) as $hole) {
                $holeResult = $this->pointInRing($longitude, $latitude, $hole);
                if ($holeResult === 0) {
                    return true;
                }
                if ($holeResult === 1) {
                    $insideHole = true;
                    break;
                }
            }

            if (! $insideHole) {
                return true;
            }
        }

        return false;
    }

    /** @return list<list<list<array{0: float, 1: float}>>> */
    private function polygons(): array
    {
        if ($this->polygons !== null) {
            return $this->polygons;
        }

        $path = $this->path ?? (string) config('maps.iran_boundary_file');
        if ($path === '' || ! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('Iran boundary GeoJSON is missing or unreadable.');
        }

        try {
            $document = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException('Iran boundary GeoJSON is invalid JSON.', previous: $exception);
        }

        $features = match ($document['type'] ?? null) {
            'FeatureCollection' => $document['features'] ?? null,
            'Feature' => [$document],
            default => null,
        };
        if (! is_array($features) || $features === []) {
            throw new RuntimeException('Iran boundary GeoJSON has no features.');
        }

        $polygons = [];
        foreach ($features as $feature) {
            $geometry = $feature['geometry'] ?? null;
            if (! is_array($geometry)) {
                throw new RuntimeException('Iran boundary GeoJSON contains an invalid feature.');
            }

            $coordinates = match ($geometry['type'] ?? null) {
                'Polygon' => [$geometry['coordinates'] ?? null],
                'MultiPolygon' => $geometry['coordinates'] ?? null,
                default => null,
            };
            if (! is_array($coordinates) || $coordinates === []) {
                throw new RuntimeException('Iran boundary geometry must be a Polygon or MultiPolygon.');
            }

            foreach ($coordinates as $polygon) {
                if (! is_array($polygon) || $polygon === []) {
                    throw new RuntimeException('Iran boundary polygon has no rings.');
                }
                foreach ($polygon as $ring) {
                    $this->assertValidRing($ring);
                }
                $polygons[] = $polygon;
            }
        }

        if ($polygons === []) {
            throw new RuntimeException('Iran boundary GeoJSON contains no polygon coordinates.');
        }

        return $this->polygons = $polygons;
    }

    private function assertValidRing(mixed $ring): void
    {
        if (! is_array($ring) || count($ring) < 4) {
            throw new RuntimeException('Iran boundary polygon ring is incomplete.');
        }

        $first = null;
        $last = null;
        $area = 0.0;
        foreach ($ring as $index => $coordinate) {
            if (! is_array($coordinate) || count($coordinate) < 2
                || ! is_numeric($coordinate[0]) || ! is_numeric($coordinate[1])) {
                throw new RuntimeException('Iran boundary contains invalid coordinates.');
            }

            $longitude = (float) $coordinate[0];
            $latitude = (float) $coordinate[1];
            if (! is_finite($longitude) || ! is_finite($latitude)
                || $longitude < -180 || $longitude > 180 || $latitude < -90 || $latitude > 90) {
                throw new RuntimeException('Iran boundary contains coordinates outside WGS84 ranges.');
            }

            $current = [$longitude, $latitude];
            if ($index === 0) {
                $first = $current;
            }
            if ($last !== null) {
                $area += ($last[0] * $latitude) - ($longitude * $last[1]);
            }
            $last = $current;
        }

        if ($first !== $last || abs($area) < 1.0e-12) {
            throw new RuntimeException('Iran boundary contains an open or degenerate polygon ring.');
        }
    }

    /** Returns 1 inside, 0 on the edge and -1 outside. */
    private function pointInRing(float $longitude, float $latitude, array $ring): int
    {
        $inside = false;
        $count = count($ring);
        for ($index = 0, $previous = $count - 1; $index < $count; $previous = $index++) {
            $a = [(float) $ring[$previous][0], (float) $ring[$previous][1]];
            $b = [(float) $ring[$index][0], (float) $ring[$index][1]];
            if ($this->isOnSegment($longitude, $latitude, $a, $b)) {
                return 0;
            }

            if (($a[1] > $latitude) !== ($b[1] > $latitude)
                && $longitude < (($b[0] - $a[0]) * ($latitude - $a[1]) / ($b[1] - $a[1])) + $a[0]) {
                $inside = ! $inside;
            }
        }

        return $inside ? 1 : -1;
    }

    private function isOnSegment(float $longitude, float $latitude, array $a, array $b): bool
    {
        $epsilon = 1.0e-10;
        $cross = (($longitude - $a[0]) * ($b[1] - $a[1])) - (($latitude - $a[1]) * ($b[0] - $a[0]));
        if (abs($cross) > $epsilon) {
            return false;
        }

        return $longitude >= min($a[0], $b[0]) - $epsilon
            && $longitude <= max($a[0], $b[0]) + $epsilon
            && $latitude >= min($a[1], $b[1]) - $epsilon
            && $latitude <= max($a[1], $b[1]) + $epsilon;
    }
}
