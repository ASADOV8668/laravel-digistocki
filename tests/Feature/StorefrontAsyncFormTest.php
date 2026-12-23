<?php

namespace Tests\Feature;

use App\Models\SellerStore;
use App\Models\User;
use App\Support\PersianDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Sadegh19b\LaravelIranCities\Models\City;
use Sadegh19b\LaravelIranCities\Models\County;
use Sadegh19b\LaravelIranCities\Models\Province;
use Tests\TestCase;

class StorefrontAsyncFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejected_store_can_change_its_unique_slug_and_resubmit(): void
    {
        $user = User::factory()->create(['mobile' => '09120003333']);
        $province = Province::create(['name' => 'استان آزمایش', 'tel_prefix' => '98']);
        $county = County::create(['name' => 'شهرستان آزمایش', 'province_id' => $province->id]);
        $city = City::create(['name' => 'شهر آزمایش', 'province_id' => $province->id, 'county_id' => $county->id]);
        $store = SellerStore::create([
            'user_id' => $user->id, 'slug' => 'old-store', 'name' => 'فروشگاه آزمایشی',
            'approval_status' => 'pending', 'logo_path' => 'stores/logo.jpg',
            'business_license_path' => 'business-licenses/license.jpg',
        ]);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->patch(route('admin.storefronts.reject', $store), ['rejection_reason' => 'نیاز به اصلاح'])
            ->assertRedirect();
        $this->assertNull($store->refresh()->slug);
        $this->assertSame('old-store', $store->requested_slug);
        SellerStore::create(['user_id' => User::factory()->create()->id, 'slug' => 'old-store', 'name' => 'فروشگاه دیگر']);
        $this->actingAs($admin)->get(route('admin.storefronts.show', $store))->assertOk();
        $this->actingAs($user)->get(route('storefront.edit'))->assertOk()
            ->assertSee('name="slug" value="old-store"', false);

        $submission = [
            'accept_terms' => 1, 'terms_version_id' => $this->publishStoreTerms()->id,
            'first_name' => 'کاربر', 'last_name' => 'آزمایش', 'national_id' => '0067123457',
            'name' => 'فروشگاه آزمایشی', 'slug' => 'new_store', 'business_license_number' => 'LIC-TEST',
            'business_license_expires_at' => PersianDate::format(now()->addYear()),
            'province_id' => $province->id, 'city_id' => $city->id, 'address' => 'نشانی آزمایشی',
        ];
        $this->actingAs($user)->put(route('storefront.update'), [...$submission, 'slug' => 'old-store'])
            ->assertSessionHasErrors('slug');
        $this->assertNull($store->refresh()->slug);
        $this->actingAs($user)->put(route('storefront.update'), $submission)->assertSessionHasNoErrors();
        $this->assertSame('new_store', $store->refresh()->slug);
        $this->assertSame('pending', $store->approval_status);
    }

    public function test_invalid_submission_returns_field_errors_without_redirect_or_saving_files(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('storefront.edit'))->assertOk()
            ->assertSee('data-storefront-async', false)
            ->assertSee('name="telegram_channel"', false);

        $this->actingAs($user)->post(route('storefront.update'), [
            '_method' => 'PUT',
            'national_id' => '123',
            'instagram_url' => 'نام فارسی',
            'logo' => UploadedFile::fake()->create('logo.jpg', 10, 'image/jpeg'),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['national_id', 'instagram_url']);
        $this->assertDatabaseCount('seller_stores', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_valid_async_submission_returns_a_local_redirect_and_flashes_status(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['mobile' => '09120003333']);
        $province = Province::create(['name' => 'استان آزمایش', 'tel_prefix' => '98']);
        $county = County::create(['name' => 'شهرستان آزمایش', 'province_id' => $province->id]);
        $city = City::create(['name' => 'شهر آزمایش', 'province_id' => $province->id, 'county_id' => $county->id]);
        $this->actingAs($user)->post(route('storefront.update'), [
            '_method' => 'PUT',
            'accept_terms' => 1, 'terms_version_id' => $this->publishStoreTerms()->id,
            'first_name' => 'کاربر', 'last_name' => 'آزمایش', 'national_id' => '0067123457',
            'name' => 'فروشگاه آزمایشی', 'slug' => 'async_store',
            'business_license_number' => 'LIC-TEST',
            'business_license_expires_at' => PersianDate::format(now()->addYear()),
            'province_id' => $province->id, 'city_id' => $city->id, 'address' => 'نشانی آزمایشی',
            'telegram_channel' => 'https://t.me/Shop_Channel',
            'logo' => UploadedFile::fake()->create('logo.jpg', 10, 'image/jpeg'),
            'business_license' => UploadedFile::fake()->create('license.jpg', 10, 'image/jpeg'),
        ], ['Accept' => 'application/json'])
            ->assertOk()->assertJson(['redirect' => route('storefront.edit')])
            ->assertSessionHas('status');
        $store = SellerStore::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('shop_channel', $store->telegram_channel);
        Storage::disk('public')->assertExists($store->logo_path);
        Storage::disk('public')->assertExists($store->business_license_path);
    }

    public function test_existing_store_can_add_a_telegram_channel_after_registration(): void
    {
        $user = User::factory()->create(['mobile' => '09120004444']);
        $province = Province::create(['name' => 'استان ویرایش', 'tel_prefix' => '98']);
        $county = County::create(['name' => 'شهرستان ویرایش', 'province_id' => $province->id]);
        $city = City::create(['name' => 'شهر ویرایش', 'province_id' => $province->id, 'county_id' => $county->id]);
        $store = SellerStore::create([
            'user_id' => $user->id,
            'slug' => 'legacy_store_channel',
            'name' => 'فروشگاه قبلی',
            'approval_status' => 'approved',
            'is_enabled' => true,
            'first_name' => 'کاربر',
            'last_name' => 'قدیمی',
            'national_id' => '0067123457',
            'province_id' => $province->id,
            'city_id' => $city->id,
            'address' => 'آدرس فروشگاه قبلی',
            'contact_phone' => $user->mobile,
            'business_license_number' => 'LIC-OLD',
            'business_license_expires_at' => now()->addYear()->toDateString(),
            'logo_path' => 'stores/old-logo.jpg',
            'business_license_path' => 'business-licenses/old-license.jpg',
        ]);

        $this->actingAs($user)->put(route('storefront.update'), [
            'store_enabled' => 1,
            'first_name' => 'کاربر',
            'last_name' => 'قدیمی',
            'national_id' => '0067123457',
            'name' => 'فروشگاه قبلی',
            'slug' => $store->slug,
            'business_license_number' => 'LIC-OLD',
            'business_license_expires_at' => PersianDate::format(now()->addYear()),
            'province_id' => $province->id,
            'city_id' => $city->id,
            'address' => 'آدرس فروشگاه قبلی',
            'telegram_channel' => '@NewStoreChannel',
        ])->assertSessionHasNoErrors();

        $this->assertSame('newstorechannel', $store->refresh()->telegram_channel);
    }
}
