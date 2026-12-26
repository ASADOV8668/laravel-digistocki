<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Listing;
use App\Models\ListingImportParser;
use App\Models\SellerStore;
use App\Models\User;
use App\Services\ListingImport\InventoryMatch;
use App\Services\ListingImport\ListingImportParserRegistry;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ListingInventoryMatchTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->seed(CatalogSeeder::class);
        $user = User::factory()->create();
        $brand = Brand::firstOrFail();
        $model = $brand->phoneModels()->firstOrFail();
        $ids = Attribute::whereIn('slug', ['storage', 'color', 'battery_health', 'part_number'])->pluck('id', 'slug');
        $extra = Attribute::create(['name' => 'ویژگی جدید', 'slug' => 'future_feature', 'type' => 'string', 'is_active' => true]);
        $attributes = [$ids['storage'] => 256, $ids['color'] => 'مشکی', $ids['battery_health'] => 95, $extra->id => 'Original'];
        $listing = Listing::create(['user_id' => $user->id, 'brand_id' => $brand->id, 'phone_model_id' => $model->id,
            'title' => 'آگهی تست', 'slug' => (string) Str::uuid(), 'description' => 'توضیحات قبلی', 'price' => 100,
            'status' => 'pending']);
        foreach ($attributes as $id => $value) {
            $listing->attributeValues()->create(['attribute_id' => $id, 'value_string' => (string) $value]);
        }
        $row = ['supported' => true, 'brand_id' => $brand->id, 'phone_model_id' => $model->id,
            'attributes' => $attributes, 'price' => 100, 'price_on_request' => false];

        return [$user, $listing, $row, $ids, $extra];
    }

    public function test_matches_price_changes_and_future_attributes_without_crossing_sellers(): void
    {
        [$user, $listing, $row, $ids, $extra] = $this->fixture();
        $matcher = app(InventoryMatch::class);
        $this->assertSame('unchanged', $matcher->find($user, $row)['inventory_state']);
        $row['price'] = 120;
        $match = $matcher->find($user, $row);
        $this->assertSame('price_change', $match['inventory_state']);
        $this->assertSame($listing->id, $match['inventory_match']['id']);
        $matcher->updatePrice($user, $match, $row, 'action');
        $this->assertSame(120, $listing->fresh()->price);
        $this->assertSame('توضیحات قبلی', $listing->fresh()->description);
        $row['attributes'][$extra->id] = 'Different';
        $this->assertSame('review', $matcher->find($user, $row)['inventory_state']);
        $this->assertSame('new', $matcher->find(User::factory()->create(), $row)['inventory_state']);
    }

    public function test_missing_attributes_require_review_and_changed_matches_cannot_be_updated(): void
    {
        [$user, $listing, $row, $ids] = $this->fixture();
        $matcher = app(InventoryMatch::class);
        $match = $matcher->find($user, $row);
        unset($row['attributes'][$ids['color']]);
        $this->assertSame('review', $matcher->find($user, $row)['inventory_state']);
        $this->expectException(ValidationException::class);
        $matcher->updatePrice($user, $match, $row, 'action');
    }

    public function test_part_number_is_compared_separately_from_description(): void
    {
        [$user, $listing, $row] = $this->fixture();
        $listing->update(['part_number' => 'ZAA']);
        $matcher = app(InventoryMatch::class);
        $row['part_number'] = 'zaa';
        $this->assertSame('unchanged', $matcher->find($user, $row)['inventory_state']);
        $row['part_number'] = 'CH';
        $this->assertSame('new', $matcher->find($user, $row)['inventory_state']);
        unset($row['part_number']);
        $this->assertSame('review', $matcher->find($user, $row)['inventory_state']);
    }

    public function test_import_preview_updates_existing_price_or_explicitly_creates_a_copy(): void
    {
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $seller = User::factory()->create();
        $parser = ListingImportParser::where('key', 'unified_price_list')->firstOrFail();
        SellerStore::create(['user_id' => $seller->id, 'slug' => 'match-'.$seller->id,
            'name' => 'فروشگاه تست', 'is_active' => true, 'approval_status' => 'approved',
            'listing_import_parser_id' => $parser->id]);
        $text = "iPhone 15 Pro 256g ZAA Black\n💰225/000m";
        $row = app(ListingImportParserRegistry::class)->make($parser)->parse($text)['items'][0];
        $listing = Listing::create(['user_id' => $seller->id, 'brand_id' => $row['brand_id'],
            'phone_model_id' => $row['phone_model_id'], 'title' => 'آگهی قبلی',
            'slug' => (string) Str::uuid(), 'description' => 'توضیحات قبلی', 'part_number' => $row['part_number'], 'price' => 100,
            'status' => 'pending']);
        foreach ($row['attributes'] as $id => $value) {
            $type = Attribute::find($id)->type->value;
            $field = match ($type) {
                'boolean' => 'value_boolean',
                'integer' => 'value_integer',
                'decimal' => 'value_decimal',
                default => 'value_string',
            };
            $listing->attributeValues()->create(['attribute_id' => $id, $field => $value]);
        }
        $preview = $this->actingAs($admin)->post(route('admin.listing-imports.test.preview', ['seller' => $seller->id]), ['text' => $text])->assertOk();
        $this->assertSame('price_change', $preview->viewData('rows')[0]['inventory_state']);
        $this->post(route('admin.listing-imports.test.store', ['seller' => $seller->id]), [
            'token' => $preview->viewData('token'), 'listing_date' => $preview->viewData('listingDate'),
            'rows' => [['action' => 'update', 'price' => 230000000]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(230000000, $listing->fresh()->price);
        $this->assertDatabaseCount('listings', 1);
        $preview = $this->post(route('admin.listing-imports.test.preview', ['seller' => $seller->id]), ['text' => $text])->assertOk();
        $this->post(route('admin.listing-imports.test.store', ['seller' => $seller->id]), [
            'token' => $preview->viewData('token'), 'listing_date' => $preview->viewData('listingDate'),
            'rows' => [['action' => 'new', 'description' => 'توضیحات جدید']],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('listings', 2);
        $this->assertDatabaseHas('listings', ['description' => 'توضیحات جدید']);
        $this->assertSame('توضیحات قبلی', $listing->fresh()->description);
    }
}
