<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Brand;
use App\Models\Listing;
use App\Models\SellerStore;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PhaseOneHundredSixtyTwoPublicStorefrontTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
    }

    public function test_enabled_storefront_displays_owner_details_and_published_listings(): void
    {
        $seller = User::factory()->create(['name' => 'فروشنده غرفه', 'mobile' => '09120002222']);
        $store = SellerStore::create([
            'user_id' => $seller->id,
            'slug' => 'mobile-shop',
            'name' => 'فروشگاه موبایل',
            'is_enabled' => true,
            'approval_status' => 'approved',
            'contact_phone' => '09123334444',
        ]);
        $listing = $this->listing($seller, 'آگهی داخل غرفه');

        $this->get(route('storefront.show', $store))
            ->assertOk()
            ->assertSee('storefront-seller-glass', false)
            ->assertSee('فروشگاه موبایل')
            ->assertSee('09123334444')
            ->assertSee($listing->title)
            ->assertSee(route('listings.show', $listing), false);
    }

    public function test_disabled_storefront_shows_a_public_disabled_message(): void
    {
        $store = SellerStore::create([
            'user_id' => User::factory()->create()->id,
            'slug' => 'hidden-shop',
            'name' => 'غرفه خاموش',
            'is_enabled' => false,
            'approval_status' => 'approved',
        ]);

        $this->get(route('storefront.show', $store))
            ->assertOk()
            ->assertSee('فروشگاه این فروشنده غیرفعال است')
            ->assertSee('disabled-storefront-icon', false);
    }

    public function test_listing_page_links_to_an_enabled_seller_storefront(): void
    {
        $seller = User::factory()->create();
        $store = SellerStore::create([
            'user_id' => $seller->id,
            'slug' => 'seller-booth',
            'name' => 'غرفه فروشنده',
            'is_enabled' => true,
            'approval_status' => 'approved',
        ]);
        $listing = $this->listing($seller, 'آگهی با غرفه');

        $this->get(route('listings.show', $listing))
            ->assertOk()
            ->assertSee('مشاهده فروشگاه')
            ->assertSee(route('storefront.show', $store), false);
    }

    public function test_storefront_uses_the_same_seller_contact_icons_as_listing_details(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $store = SellerStore::create([
            'user_id' => $seller->id,
            'slug' => 'store-contact-icons',
            'name' => 'فروشگاه آیکون‌ها',
            'is_enabled' => true,
            'approval_status' => 'approved',
            'contact_phone' => '09123334444',
            'instagram_url' => 'store_instagram',
            'whatsapp_url' => '989123334444',
            'telegram_url' => 'store_telegram',
        ]);
        $listing = $this->listing($seller, 'آگهی برای شروع گفتگو');

        $this->actingAs($buyer)
            ->get(route('storefront.show', $store))
            ->assertOk()
            ->assertSee('seller-contact-actions', false)
            ->assertSee('seller-contact-glass', false)
            ->assertSee('data-platform="instagram"', false)
            ->assertSee('data-platform="whatsapp"', false)
            ->assertSee('data-platform="telegram"', false)
            ->assertSee('aria-label="چت با فروشنده"', false)
            ->assertSee(route('chats.from-listing', $listing), false);
    }

    private function listing(User $seller, string $title): Listing
    {
        $brand = Brand::firstOrFail();

        return Listing::create([
            'user_id' => $seller->id,
            'brand_id' => $brand->id,
            'phone_model_id' => $brand->phoneModels()->firstOrFail()->id,
            'title' => $title,
            'slug' => Str::uuid(),
            'price' => 18000000,
            'status' => ListingStatus::Approved,
            'published_at' => now(),
        ]);
    }
}
