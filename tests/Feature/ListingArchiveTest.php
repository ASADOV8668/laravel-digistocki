<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Listing;
use App\Models\PhoneModel;
use App\Models\SellerStore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListingArchiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_archived_listing_survives_account_deletion_until_retention_expires(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create();
        $store = SellerStore::create(['user_id' => $owner->id, 'slug' => 'archive-store', 'name' => 'Store', 'is_enabled' => true]);
        $brand = Brand::create(['name' => 'Brand', 'slug' => 'brand']);
        $model = PhoneModel::create(['brand_id' => $brand->id, 'name' => 'Model', 'slug' => 'model']);
        $listing = Listing::create(['user_id' => $owner->id, 'brand_id' => $brand->id, 'phone_model_id' => $model->id, 'title' => 'Listing', 'slug' => 'listing', 'price' => 100, 'status' => 'approved']);

        $this->actingAs($admin)->delete(route('admin.listings.destroy', $listing))->assertRedirect();
        $this->assertNull(Listing::find($listing->id));
        $this->get(route('admin.listings.archive'))->assertOk()->assertSee('Listing');
        $this->post(route('admin.listings.restore', $listing->id))->assertRedirect();
        $this->assertSame('pending', $listing->fresh()->status->value);
        $this->delete(route('admin.listings.destroy', $listing))->assertRedirect();
        $this->delete(route('admin.users.destroy', $owner))->assertRedirect();
        $this->assertDatabaseHas('seller_stores', ['id' => $store->id, 'user_id' => null, 'is_admin_disabled' => true]);
        $this->assertDatabaseHas('listings', ['id' => $listing->id, 'user_id' => null]);
        $this->post(route('admin.listings.restore', $listing->id))->assertSessionHasErrors('user_id');
        $this->artisan('listings:prune-archive')->assertSuccessful();
        $this->assertSoftDeleted('listings', ['id' => $listing->id]);
        Listing::onlyTrashed()->whereKey($listing->id)->update(['deleted_at' => now()->subDays(91)]);
        $this->artisan('listings:prune-archive')->assertSuccessful();
        $this->assertDatabaseMissing('listings', ['id' => $listing->id]);
    }
}
