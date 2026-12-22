<?php

namespace Tests\Feature;

use App\Models\ListingImportParser;
use App\Models\SellerStore;
use App\Models\User;
use App\Services\ListingRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreListingPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_permissions_are_managed_on_the_store_and_survive_user_edits(): void
    {
        $admin = User::factory()->create()->forceFill(['role' => 'admin']);
        $admin->save();
        $owner = User::factory()->create();
        $parser = ListingImportParser::query()->where('is_active', true)->firstOrFail();
        $store = SellerStore::create([
            'user_id' => $owner->id, 'slug' => 'permission-test', 'name' => 'Test',
            'approval_status' => 'approved', 'is_enabled' => true,
            'can_post_listings' => true, 'listing_import_parser_id' => $parser->id,
        ]);

        $this->actingAs($admin)->get(route('admin.users.edit', $owner))->assertOk()
            ->assertDontSee('name="can_post_listings"', false)
            ->assertDontSee('name="listing_import_parser_id"', false);
        $this->put(route('admin.users.update', $owner), [
            'name' => 'Test Owner', 'mobile' => $owner->mobile, 'role' => 'user',
            'is_active' => 1, 'can_post_listings' => 0, 'listing_import_parser_id' => null,
        ])->assertRedirect();
        $this->assertTrue($store->refresh()->can_post_listings);
        $this->assertSame($parser->id, $store->listing_import_parser_id);
        $this->assertTrue($owner->fresh()->canImportListings());
        $this->assertTrue(app(ListingRules::class)->canCreate($owner->fresh()));

        $store->update(['can_post_listings' => false]);
        $this->assertFalse($owner->fresh()->canImportListings());
        $this->assertFalse(app(ListingRules::class)->canCreate($owner->fresh()));
        $store->update(['can_post_listings' => true, 'listing_import_parser_id' => null]);
        $this->assertFalse($owner->fresh()->canImportListings());
        $this->assertTrue(app(ListingRules::class)->canCreate($owner->fresh()));
    }
}
