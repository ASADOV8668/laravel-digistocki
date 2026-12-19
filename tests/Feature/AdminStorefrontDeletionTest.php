<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Listing;
use App\Models\PhoneModel;
use App\Models\SellerStore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminStorefrontDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_approved_store_without_listings_can_be_deleted(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('stores/test-logo.webp', 'logo');
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create();
        $store = SellerStore::create([
            'user_id' => $owner->id, 'slug' => 'approved-empty', 'name' => 'Store',
            'approval_status' => 'approved', 'is_enabled' => true, 'logo_path' => 'stores/test-logo.webp',
        ]);

        $this->actingAs($admin)->get(route('admin.storefronts.index'))
            ->assertOk()->assertSee(route('admin.storefronts.destroy', $store), false);
        $this->get(route('admin.listings.archive'))->assertOk()
            ->assertSeeInOrder(['گزارش‌های تخلف', 'بایگانی آگهی‌ها']);
        $this->delete(route('admin.storefronts.destroy', $store))->assertRedirect(route('admin.storefronts.index'));
        $this->assertDatabaseMissing('seller_stores', ['id' => $store->id]);
        $this->assertDatabaseHas('users', ['id' => $owner->id]);
        Storage::disk('public')->assertMissing('stores/test-logo.webp');
    }

    public function test_store_can_be_deleted_after_its_listings_are_archived(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create();
        $store = SellerStore::create([
            'user_id' => $owner->id, 'slug' => 'approved-with-archive', 'name' => 'Store',
            'approval_status' => 'approved', 'is_enabled' => true,
        ]);
        $brand = Brand::create(['name' => 'Brand', 'slug' => 'store-delete-brand']);
        $model = PhoneModel::create(['brand_id' => $brand->id, 'name' => 'Model', 'slug' => 'store-delete-model']);
        $listing = Listing::create([
            'user_id' => $owner->id, 'brand_id' => $brand->id, 'phone_model_id' => $model->id,
            'title' => 'Listing', 'slug' => 'store-delete-listing', 'price' => 100, 'status' => 'pending',
        ]);
        $this->actingAs($admin)->get(route('admin.listings.index', ['user_id' => $owner->id]))
            ->assertOk()->assertSee('Listing');
        $this->get(route('admin.users.index'))
            ->assertOk()->assertSee(route('admin.listings.index', ['user_id' => $owner->id]));
        $this->delete(route('admin.storefronts.destroy', $store))
            ->assertSessionHasErrors('storefront');
        $this->assertDatabaseHas('seller_stores', ['id' => $store->id]);
        $this->delete(route('admin.listings.destroy', $listing))->assertRedirect();
        $this->delete(route('admin.storefronts.destroy', $store))->assertRedirect(route('admin.storefronts.index'));
        $this->assertDatabaseMissing('seller_stores', ['id' => $store->id]);
        $this->assertSoftDeleted('listings', ['id' => $listing->id]);
    }
}
