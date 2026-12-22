<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\User;
use App\Services\SystemOptions;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\BuildsListingAttributePayload;
use Tests\TestCase;

class PhaseElevenSystemSettingsTest extends TestCase
{
    use BuildsListingAttributePayload;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
        $this->admin = User::factory()->create()->forceFill(['role' => 'admin']);
        $this->admin->save();
    }

    public function test_admin_can_update_site_support_and_listing_settings(): void
    {
        $this->actingAs($this->admin)->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('تنظیمات سیستم')
            ->assertSee('ارسال پیامک و OTP')
            ->assertSee('max_image_upload_count', false)
            ->assertSee('image_compression_percent', false)
            ->assertSee('listing_duplicate_cooldown_minutes', false)
            ->assertSee('session_lifetime_days', false)
            ->assertSee('home_listings_per_page', false)
            ->assertSee('search_listings_per_page', false)
            ->assertSee('storefront_listings_per_page', false)
            ->assertSee('listings_pagination_type', false);

        $this->actingAs($this->admin)->put(route('admin.settings.update'), [
            'site_title' => 'بازار موبایل',
            'page_title_suffix' => 'بازار',
            'title_separator' => '—',
            'max_image_upload_mb' => 8,
            'max_image_upload_count' => 6,
            'image_compression_percent' => 25,
            'listing_duplicate_cooldown_minutes' => 48,
            'support_office_address' => 'تهران، خیابان تست',
            'support_email' => 'help@example.test',
            'support_phone' => '02112345678',
            'listings_enabled' => 1,
            'otp_expiry_minutes' => 7,
            'session_lifetime_days' => 30,
            'home_listings_per_page' => 25,
            'search_listings_per_page' => 30,
            'storefront_listings_per_page' => 35,
            'listings_pagination_type' => 'infinite',
        ])->assertRedirect()->assertSessionHas('status', 'تنظیمات سیستم ذخیره شد.');

        $this->assertDatabaseHas('options', ['key' => 'site_title', 'value' => 'بازار موبایل']);
        $this->assertDatabaseHas('options', ['key' => 'max_image_upload_mb', 'value' => '8']);
        $this->assertDatabaseHas('options', ['key' => 'max_image_upload_count', 'value' => '6']);
        $this->assertDatabaseHas('options', ['key' => 'image_compression_percent', 'value' => '25']);
        $this->assertDatabaseHas('options', ['key' => 'listing_duplicate_cooldown_minutes', 'value' => '48']);
        $this->assertDatabaseHas('options', ['key' => 'otp_expiry_minutes', 'value' => '7']);
        $this->assertDatabaseHas('options', ['key' => 'session_lifetime_days', 'value' => '30']);
        $this->assertDatabaseHas('options', ['key' => 'home_listings_per_page', 'value' => '25']);
        $this->assertDatabaseHas('options', ['key' => 'search_listings_per_page', 'value' => '30']);
        $this->assertDatabaseHas('options', ['key' => 'storefront_listings_per_page', 'value' => '35']);
        $this->assertDatabaseHas('options', ['key' => 'listings_pagination_type', 'value' => 'infinite']);
        $this->assertDatabaseHas('options', ['key' => 'registration_mode', 'value' => 'mobile']);
        $this->get(route('home'))->assertOk()->assertSee('<title>خانه — بازار</title>', false);
        $this->get(route('support.index'))->assertOk()->assertSee('<title>ارتباط با پشتیبانی — بازار</title>', false)->assertSee('help@example.test')->assertSee('تهران، خیابان تست');
    }

    public function test_web_session_lifetime_uses_system_option_and_defaults_to_one_year(): void
    {
        $this->get(route('home'))->assertOk();
        $this->assertSame(365 * 1440, config('session.lifetime'));

        app(SystemOptions::class)->set('session_lifetime_days', 30, 'integer');

        $this->get(route('home'))->assertOk();
        $this->assertSame(30 * 1440, config('session.lifetime'));
    }

    public function test_regular_user_cannot_access_settings_and_admin_can_disable_store_listing_permission(): void
    {
        $user = User::factory()->create();
        $store = $this->storeApplication($user);
        $store->update(['logo_path' => 'stores/logo.webp']);
        $this->actingAs($user)->get(route('admin.settings.edit'))->assertForbidden();

        $this->actingAs($this->admin)->put(route('admin.storefronts.update', $user), [
            'name' => $store->name,
            'slug' => $store->slug,
            'store_enabled' => 1,
            'can_post_listings' => 0,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertFalse($store->refresh()->can_post_listings);
        $this->actingAs($user)->get(route('listings.create'))->assertRedirect(route('home'))->assertSessionHas('status');
    }

    public function test_global_listing_switch_blocks_new_listing_creation(): void
    {
        $this->actingAs($this->admin)->put(route('admin.settings.update'), [
            'site_title' => 'دیجی استوک',
            'page_title_suffix' => 'دیجی استوک',
            'title_separator' => '|',
            'max_image_upload_mb' => 5,
            'listings_enabled' => 0,
        ])->assertRedirect();

        $user = User::factory()->create();
        $this->storeApplication($user);
        $this->actingAs($user)->get(route('listings.create'))->assertRedirect(route('home'));
    }

    public function test_configured_image_limit_is_used_by_listing_validation(): void
    {
        $this->actingAs($this->admin)->put(route('admin.settings.update'), [
            'site_title' => 'دیجی استوک',
            'page_title_suffix' => 'دیجی استوک',
            'title_separator' => '|',
            'max_image_upload_mb' => 1,
            'listings_enabled' => 1,
        ])->assertRedirect();

        $user = User::factory()->create();
        $this->storeApplication($user);
        $brand = Brand::where('name_en', 'Apple')->firstOrFail();
        $model = $brand->phoneModels()->firstOrFail();
        $this->actingAs($user)->post(route('listings.store'), [
            'brand_id' => $brand->id,
            'phone_model_id' => $model->id,
            'title' => 'تصویر بزرگ',
            'price' => 1000000,
            'attributes' => $this->requiredAttributeValues($model),
            'images' => [UploadedFile::fake()->create('large.jpg', 1500, 'image/jpeg')],
        ])->assertSessionHasErrors('images.0');
    }

    public function test_numeric_system_settings_accept_persian_digits(): void
    {
        $this->actingAs($this->admin)->put(route('admin.settings.update'), [
            'site_title' => 'دیجی استوکی',
            'page_title_suffix' => 'دیجی استوکی',
            'title_separator' => '|',
            'max_image_upload_mb' => '۵',
            'max_image_upload_count' => '۷',
            'image_compression_percent' => '۲۵',
            'listing_duplicate_cooldown_minutes' => '۲۴',
            'otp_expiry_minutes' => '۶',
            'session_lifetime_days' => '۳۶۵',
            'listings_enabled' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('options', ['key' => 'max_image_upload_mb', 'value' => '5']);
        $this->assertDatabaseHas('options', ['key' => 'max_image_upload_count', 'value' => '7']);
        $this->assertDatabaseHas('options', ['key' => 'image_compression_percent', 'value' => '25']);
        $this->assertDatabaseHas('options', ['key' => 'listing_duplicate_cooldown_minutes', 'value' => '24']);
        $this->assertDatabaseHas('options', ['key' => 'otp_expiry_minutes', 'value' => '6']);
        $this->assertDatabaseHas('options', ['key' => 'session_lifetime_days', 'value' => '365']);
    }

    public function test_zero_duplicate_cooldown_is_saved_as_no_limit(): void
    {
        $this->actingAs($this->admin)->put(route('admin.settings.update'), [
            'site_title' => 'دیجی استوکی',
            'page_title_suffix' => 'دیجی استوکی',
            'title_separator' => '|',
            'max_image_upload_mb' => 5,
            'listing_duplicate_cooldown_minutes' => 0,
            'listings_enabled' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('options', ['key' => 'listing_duplicate_cooldown_minutes', 'value' => '0']);
        $this->assertSame(0, app(SystemOptions::class)->listingDuplicateCooldownMinutes());
        $this->actingAs($this->admin)->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('value="0"', false)
            ->assertSee('بدون', false)
            ->assertSee('محدودیت', false);
    }
}
