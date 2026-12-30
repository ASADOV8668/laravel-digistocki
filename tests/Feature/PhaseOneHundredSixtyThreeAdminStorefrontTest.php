<?php

namespace Tests\Feature;

use App\Models\SellerStore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class PhaseOneHundredSixtyThreeAdminStorefrontTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_and_edit_a_storefront_slug(): void
    {
        $admin = User::factory()->create()->forceFill(['role' => 'admin']);
        $admin->save();
        $user = User::factory()->create(['mobile' => '09120003333']);

        $this->actingAs($admin)->get(route('admin.storefronts.index'))->assertOk()->assertSee('مدیریت فروشگاه‌ها');
        $this->actingAs($admin)->put(route('admin.storefronts.update', $user), [
            'store_enabled' => 1,
            'name' => 'غرفه مدیریتی',
            'slug' => 'Apple',
            'contact_phone' => '09120003333',
            'telegram_channel' => 'https://t.me/AdminShopNews',
            'telegram_bot_authorized' => 1,
            'price_list_publishing_enabled' => 1,
            'latitude' => '36.2605',
            'longitude' => '59.6168',
            'logo' => UploadedFile::fake()->createWithContent('logo.png', file_get_contents(public_path('images/logo-192.png'))),
            'business_license' => UploadedFile::fake()->createWithContent('license.png', file_get_contents(public_path('images/brand-default.png'))),
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.storefronts.index'));

        $store = SellerStore::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('apple', $store->slug);
        $this->assertSame('adminshopnews', $store->telegram_channel);
        $this->assertTrue($store->telegram_bot_authorized);
        $this->assertTrue($store->price_list_publishing_enabled);
        $this->actingAs($admin)->get(route('admin.storefronts.edit', $user))
            ->assertOk()->assertSee('مجاز برای ربات آگهی خودکار')->assertSee('مجاز برای انتشار لیست قیمت');

        $this->actingAs($admin)->put(route('admin.storefronts.update', $user), [
            'store_enabled' => 1,
            'name' => 'غرفه تغییر یافته',
            'slug' => 'renamed_shop',
            'remove_location' => 'false',
        ])->assertRedirect();

        $this->assertSame('renamed_shop', $store->refresh()->slug);
        $this->assertSame('adminshopnews', $store->telegram_channel);
        $this->assertTrue($store->telegram_bot_authorized, 'Omitted checkbox data in legacy submissions should preserve the current setting.');
        $this->assertSame('36.2605000', (string) $store->refresh()->latitude);
        $this->assertSame('59.6168000', (string) $store->longitude);
    }

    public function test_regular_user_cannot_manage_storefronts(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.storefronts.index'))->assertForbidden();
    }

    public function test_admin_can_edit_user_information_and_disable_the_storefront(): void
    {
        $admin = User::factory()->create()->forceFill(['role' => 'admin']);
        $admin->save();
        $user = User::factory()->create(['mobile' => '09120004444']);
        $store = SellerStore::create([
            'user_id' => $user->id,
            'slug' => 'disable_shop',
            'name' => 'غرفه فعال',
            'is_enabled' => true,
            'approval_status' => 'approved',
        ]);

        $this->actingAs($admin)->put(route('admin.users.update', $user), [
            'name' => 'نام ویرایش‌شده',
            'mobile' => '09120005555',
            'role' => 'user',
            'is_active' => 1,
            'can_post_listings' => 1,
        ])->assertRedirect(route('admin.users.index'));

        $this->actingAs($admin)->put(route('admin.storefronts.update', $user), [
            'store_enabled' => 0,
            'name' => 'غرفه غیرفعال‌شده',
            'slug' => 'disable_shop',
            'logo' => UploadedFile::fake()->createWithContent('logo-disable.png', file_get_contents(public_path('images/logo-192.png'))),
            'business_license' => UploadedFile::fake()->createWithContent('license-disable.png', file_get_contents(public_path('images/brand-default.png'))),
        ])->assertRedirect(route('admin.storefronts.index'));

        $this->assertSame('نام ویرایش‌شده', $user->refresh()->name);
        $this->assertSame('09120005555', $user->mobile);
        $this->assertFalse($store->refresh()->is_enabled);
        $this->get(route('storefront.show', $store))->assertSee('فروشگاه این فروشنده غیرفعال است');
    }

    public function test_storefront_slug_must_be_unique_for_admin(): void
    {
        $admin = User::factory()->create()->forceFill(['role' => 'admin']);
        $admin->save();
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        SellerStore::create(['user_id' => $firstUser->id, 'slug' => 'shared-shop', 'name' => 'اول']);

        $this->actingAs($admin)->put(route('admin.storefronts.update', $secondUser), [
            'store_enabled' => 1,
            'name' => 'دوم',
            'slug' => 'shared-shop',
            'logo' => UploadedFile::fake()->create('logo-shared.jpg', 10, 'image/jpeg'),
            'business_license' => UploadedFile::fake()->create('license-shared.jpg', 10, 'image/jpeg'),
        ])->assertSessionHasErrors('slug');
    }
}
