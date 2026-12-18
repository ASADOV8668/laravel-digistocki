<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Brand;
use App\Models\Listing;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Sadegh19b\LaravelIranCities\Models\City;
use Sadegh19b\LaravelIranCities\Models\County;
use Sadegh19b\LaravelIranCities\Models\Province;
use Tests\TestCase;

class ListingSortControlTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('This test requires an in-memory SQLite database.');
        }
    }

    public function test_sort_control_is_beside_location_and_offers_four_choices(): void
    {
        $this->get(route('listings.index'))
            ->assertOk()
            ->assertSee('aria-label="مرتب‌سازی آگهی‌ها"', false)
            ->assertSee('نزدیک‌ترین')
            ->assertSee('id="listing-sort"', false);
    }

    public function test_nearest_uses_reference_city_without_changing_location_filters(): void
    {
        $this->seed(CatalogSeeder::class);
        $brand = Brand::firstOrFail();
        $model = $brand->phoneModels()->firstOrFail();
        $province = Province::create(['name' => 'استان آزمایش', 'tel_prefix' => '32']);
        $county = County::create(['name' => 'شهرستان آزمایش', 'province_id' => $province->id]);
        $city = fn (string $name, float $lat) => City::create([
            'name' => $name, 'province_id' => $province->id, 'county_id' => $county->id,
            'latitude' => $lat, 'longitude' => 51,
        ]);
        $origin = $city('شهر مبنا', 35);
        $near = $city('شهر نزدیک', 36);
        $far = $city('شهر دور', 40);
        $seller = User::factory()->create();
        $listing = fn (City $city) => Listing::create([
            'user_id' => $seller->id, 'brand_id' => $brand->id, 'phone_model_id' => $model->id,
            'province_id' => $province->id, 'city_id' => $city->id, 'title' => $city->name,
            'slug' => (string) Str::uuid(), 'price' => 1000000, 'status' => ListingStatus::Approved,
            'published_at' => now(), 'expires_at' => now()->addDays(30),
        ]);
        $farListing = $listing($far);
        $nearListing = $listing($near);
        $originListing = $listing($origin);

        $response = $this->get(route('listings.index', [
            'sort' => 'nearest', 'near_city_id' => $origin->id, 'province_id' => $province->id,
        ]))->assertOk();
        $this->assertSame(
            [$originListing->id, $nearListing->id, $farListing->id],
            $response->viewData('listings')->getCollection()->pluck('id')->all(),
        );
        $this->assertSame('nearest', $response->viewData('sort'));

        $filtered = $this->get(route('listings.index', [
            'sort' => 'nearest', 'near_city_id' => $origin->id,
            'province_id' => $province->id, 'city_id' => $far->id,
        ]))->assertOk();
        $this->assertSame([$farListing->id], $filtered->viewData('listings')->getCollection()->pluck('id')->all());
    }

    public function test_nearest_without_a_reference_city_defaults_to_newest(): void
    {
        $this->get(route('listings.index', ['sort' => 'nearest']))
            ->assertOk()->assertViewHas('sort', 'newest');
    }
}
