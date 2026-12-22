<?php

namespace Tests\Unit;

use App\Services\IranBoundary;
use RuntimeException;
use Tests\TestCase;

class IranBoundaryTest extends TestCase
{
    public function test_known_iranian_locations_and_islands_are_inside_the_boundary(): void
    {
        $boundary = new IranBoundary(base_path('public/data/iran-country-boundary.geojson'));

        foreach ([
            [36.5449, 52.6789], // Babol
            [35.6892, 51.3890], // Tehran
            [29.5918, 52.5837], // Shiraz
            [36.2605, 59.6168], // Mashhad
            [26.8, 55.9], // Qeshm
            [26.5310, 53.9800], // Kish
            [25.8757, 55.0329], // Abu Musa
        ] as [$latitude, $longitude]) {
            $this->assertTrue($boundary->contains($latitude, $longitude));
        }
    }

    public function test_neighbouring_cities_and_invalid_coordinates_are_outside(): void
    {
        $boundary = new IranBoundary(base_path('public/data/iran-country-boundary.geojson'));

        foreach ([
            [40.4093, 49.8671], // Baku
            [41.0082, 28.9784], // Istanbul
            [33.3152, 44.3661], // Baghdad
        ] as [$latitude, $longitude]) {
            $this->assertFalse($boundary->contains($latitude, $longitude));
        }

        $this->assertFalse($boundary->contains(91, 51));
        $this->assertFalse($boundary->contains(35, 181));
        $this->assertFalse($boundary->contains(INF, 51));
    }

    public function test_polygon_holes_and_exact_boundary_points_are_handled_explicitly(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'iran-boundary-test-');
        $this->assertNotFalse($path);

        try {
            $document = [
                'type' => 'Feature',
                'geometry' => [
                    'type' => 'Polygon',
                    'coordinates' => [
                        [[0, 0], [10, 0], [10, 10], [0, 10], [0, 0]],
                        [[4, 4], [6, 4], [6, 6], [4, 6], [4, 4]],
                    ],
                ],
            ];
            file_put_contents($path, json_encode($document, JSON_THROW_ON_ERROR));
            $boundary = new IranBoundary($path);

            $this->assertTrue($boundary->contains(2, 2));
            $this->assertFalse($boundary->contains(5, 5));
            $this->assertTrue($boundary->contains(0, 5));
            $this->assertTrue($boundary->contains(4, 5));
        } finally {
            @unlink($path);
        }
    }

    public function test_invalid_or_missing_boundary_fails_closed(): void
    {
        $boundary = new IranBoundary(sys_get_temp_dir().DIRECTORY_SEPARATOR.'missing-iran-boundary.geojson');

        $this->expectException(RuntimeException::class);
        $boundary->contains(35.6892, 51.3890);
    }
}
