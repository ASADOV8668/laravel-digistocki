<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Listing;
use App\Models\PhoneModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminListingSortingTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_listing_sorting_is_stable_and_preserves_filters(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create();
        $brand = Brand::create(['name' => 'Test', 'slug' => 'sort-brand']);
        $model = PhoneModel::create(['brand_id' => $brand->id, 'name' => 'Test', 'slug' => 'sort-model']);
        $ids = [];
        foreach ([
            ['pending', 300, '2026-01-01'],
            ['approved', 100, '2026-01-02'],
            ['pending', 200, '2026-01-03'],
            ['expired', null, '2026-01-04'],
        ] as $i => [$status, $price, $date]) {
            $ids[] = Listing::forceCreate([
                'user_id' => $owner->id, 'brand_id' => $brand->id, 'phone_model_id' => $model->id,
                'title' => 'Sort test '.$i, 'slug' => 'sort-test-'.$i, 'status' => $status,
                'price' => $price, 'price_on_request' => $price === null, 'created_at' => $date,
            ])->id;
        }

        $this->actingAs($admin);
        $this->get(route('admin.listings.index'))->assertOk()
            ->assertSee(route('admin.listings.index', ['sort' => 'oldest']))
            ->assertSee(route('admin.listings.index', ['sort' => 'status']))
            ->assertSee(route('admin.listings.index', ['sort' => 'price_desc']));
        $this->get(route('admin.listings.index', ['sort' => 'price_desc', 'status' => 'pending']))
            ->assertOk()->assertSee(route('admin.listings.index', ['status' => 'pending', 'sort' => 'price_asc']));
        foreach ([
            '' => [$ids[3], $ids[2], $ids[1], $ids[0]],
            'oldest' => $ids,
            'status' => [$ids[2], $ids[0], $ids[1], $ids[3]],
            'status_desc' => [$ids[3], $ids[1], $ids[2], $ids[0]],
            'price_desc' => [$ids[0], $ids[2], $ids[1], $ids[3]],
            'price_asc' => [$ids[1], $ids[2], $ids[0], $ids[3]],
            'invalid' => [$ids[3], $ids[2], $ids[1], $ids[0]],
        ] as $sort => $expected) {
            $response = $this->get(route('admin.listings.index', $sort === '' ? [] : ['sort' => $sort]))->assertOk();
            $this->assertSame($expected, $response->viewData('listings')->pluck('id')->all());
        }

        $response = $this->get(route('admin.listings.index', [
            'sort' => 'price_desc', 'status' => 'pending', 'user_id' => $owner->id,
        ]))->assertOk()->assertSee('تاریخ ثبت')->assertSee('aria-sort="descending"', false)
            ->assertDontSee('admin-listings-sort');
        $this->assertSame([$ids[0], $ids[2]], $response->viewData('listings')->pluck('id')->all());
        $this->assertStringContainsString('sort=price_desc', $response->viewData('listings')->url(2));
    }
}
