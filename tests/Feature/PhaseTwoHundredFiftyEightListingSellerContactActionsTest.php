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

class PhaseTwoHundredFiftyEightListingSellerContactActionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
    }

    public function test_authenticated_viewer_sees_icon_phone_and_chat_actions_without_sms(): void
    {
        $seller = User::factory()->create(['mobile' => '09120000000']);
        $viewer = User::factory()->create(['mobile' => '09121111111']);
        $listing = $this->listing($seller, 'آگهی تست ارتباط با فروشنده');
        $this->actingAs($viewer)
            ->get(route('listings.show', $listing))
            ->assertOk()
            ->assertSee('aria-label="تماس تلفنی با فروشنده"', false)
            ->assertSee('title="چت با فروشنده"', false)
            ->assertSee('class="seller-contact-glass"', false)
            ->assertSee('tel:09120000000', false)
            ->assertSee('href="sms:09120000000?body=', false)
            ->assertSee('aria-hidden="true" tabindex="-1" hidden', false)
            ->assertDontSee('class="text-xs font-bold text-white/80">09120000000</span>', false)
            ->assertDontSee('به‌زودی')
            ->assertSee('action="'.route('chats.from-listing', $listing).'"', false);

        $html = $this->actingAs($viewer)->get(route('listings.show', $listing))->getContent();
        $this->assertStringNotContainsString('sm:grid-cols-3', $html);
    }

    public function test_guest_does_not_receive_seller_contact_action_links(): void
    {
        $seller = User::factory()->create(['mobile' => '09120000000']);
        $listing = $this->listing($seller, 'آگهی خصوصی تماس');

        $this->get(route('listings.show', $listing))
            ->assertOk()
            ->assertSee('ورود برای مشاهده شماره تماس')
            ->assertDontSee('tel:09120000000', false)
            ->assertDontSee('sms:09120000000', false)
            ->assertDontSee('تماس تلفنی');
    }

    public function test_configured_store_social_links_render_as_icon_actions_in_the_contact_row(): void
    {
        $seller = User::factory()->create(['mobile' => '09120000000']);
        $viewer = User::factory()->create(['mobile' => '09121111111']);
        $store = SellerStore::create([
            'user_id' => $seller->id,
            'slug' => 'social-contact-store',
            'name' => 'فروشگاه شبکه اجتماعی',
            'is_enabled' => true,
            'approval_status' => 'approved',
            'telegram_url' => 'seller_telegram',
            'whatsapp_url' => '989120000000',
            'instagram_url' => 'seller.instagram',
            'bale_url' => 'seller_bale',
        ]);
        $listing = $this->listing($seller, 'آگهی تست شبکه‌های اجتماعی');

        $response = $this->actingAs($viewer)->get(route('listings.show', $listing));

        $response->assertOk()
            ->assertSee('https://t.me/seller_telegram', false)
            ->assertSee('https://wa.me/989120000000', false)
            ->assertSee('https://instagram.com/seller.instagram', false)
            ->assertSee('https://ble.ir/seller_bale', false)
            ->assertSee('aria-label="تلگرام فروشنده"', false)
            ->assertSee('aria-label="واتساپ فروشنده"', false)
            ->assertSee('aria-label="اینستاگرام فروشنده"', false)
            ->assertSee('aria-label="بله فروشنده"', false)
            ->assertSee('class="seller-social-links"', false)
            ->assertSee('seller-social-glass__icon', false)
            ->assertSee('class="seller-contact-actions flex min-w-0 flex-wrap items-center gap-2"', false)
            ->assertSee('target="_blank" rel="noopener noreferrer"', false);

        $this->assertTrue($store->isPubliclyEnabled());
    }

    private function listing(User $seller, string $title): Listing
    {
        $brand = Brand::firstOrFail();

        return Listing::create([
            'user_id' => $seller->id,
            'brand_id' => $brand->id,
            'phone_model_id' => $brand->phoneModels()->firstOrFail()->id,
            'title' => $title,
            'slug' => (string) Str::uuid(),
            'price' => 32000000,
            'status' => ListingStatus::Approved,
            'published_at' => now(),
        ]);
    }
}
