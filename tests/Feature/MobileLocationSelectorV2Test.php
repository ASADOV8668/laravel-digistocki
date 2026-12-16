<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Sadegh19b\LaravelIranCities\Models\City;
use Sadegh19b\LaravelIranCities\Models\County;
use Sadegh19b\LaravelIranCities\Models\Province;
use Tests\TestCase;

class MobileLocationSelectorV2Test extends TestCase
{
    use RefreshDatabase;

    public function test_location_search_returns_normalized_province_and_city_results(): void
    {
        $province = Province::create(['name' => 'آذربایجان شرقی', 'tel_prefix' => '41']);
        $county = County::create(['name' => 'شهرستان تبریز', 'province_id' => $province->id]);
        $city = City::create(['name' => 'تبریز', 'province_id' => $province->id, 'county_id' => $county->id]);

        $this->getJson(route('locations.search', ['q' => 'اذربایجان']))
            ->assertOk()
            ->assertJsonPath('provinces.0.id', $province->id);

        $this->getJson(route('locations.search', ['q' => 'تبريز']))
            ->assertOk()
            ->assertJsonPath('cities.0.id', $city->id)
            ->assertJsonPath('cities.0.province_name', $province->name);
    }

    public function test_location_cookie_is_validated_against_the_province_city_relationship(): void
    {
        $province = Province::create(['name' => 'استان معتبر', 'tel_prefix' => '21']);
        $otherProvince = Province::create(['name' => 'استان دیگر', 'tel_prefix' => '22']);
        $county = County::create(['name' => 'شهرستان معتبر', 'province_id' => $province->id]);
        $city = City::create(['name' => 'شهر معتبر', 'province_id' => $province->id, 'county_id' => $county->id]);

        $response = $this->withUnencryptedCookie('digistocki_location', json_encode([
            'province_id' => $otherProvince->id,
            'city_ids' => [$city->id],
        ]))->get(route('home'));

        $response->assertOk();
        $this->assertSame([
            'province_id' => $otherProvince->id,
            'city_ids' => [],
            'label' => $otherProvince->name,
        ], $response->viewData('locationPreference'));
    }
}
