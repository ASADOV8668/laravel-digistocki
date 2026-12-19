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

    public function test_admin_can_archive_only_selected_listings_in_bulk(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create();
        $brand = Brand::create(['name' => 'Brand', 'slug' => 'bulk-brand']);
        $model = PhoneModel::create(['brand_id' => $brand->id, 'name' => 'Model', 'slug' => 'bulk-model']);
        $listings = collect(range(1, 3))->map(fn ($number) => Listing::create([
            'user_id' => $owner->id, 'brand_id' => $brand->id, 'phone_model_id' => $model->id,
            'title' => 'Listing '.$number, 'slug' => 'bulk-listing-'.$number, 'price' => 100, 'status' => 'pending',
        ]));

        $this->actingAs($admin)->get(route('admin.listings.index'))
            ->assertOk()->assertSee('انتخاب همه این صفحه');
        $this->post(route('admin.listings.bulk-archive'), ['ids' => [$listings[0]->id, $listings[1]->id]])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertSoftDeleted('listings', ['id' => $listings[0]->id]);
        $this->assertSoftDeleted('listings', ['id' => $listings[1]->id]);
        $this->assertDatabaseHas('listings', ['id' => $listings[2]->id, 'deleted_at' => null]);
        $this->post(route('admin.listings.bulk-archive'), ['ids' => [$listings[2]->id, 999999999]])
            ->assertSessionHasErrors('ids.1');
        $this->assertDatabaseHas('listings', ['id' => $listings[2]->id, 'deleted_at' => null]);
    }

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
