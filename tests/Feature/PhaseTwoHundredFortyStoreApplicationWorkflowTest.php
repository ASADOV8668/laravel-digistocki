<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Listing;
use App\Models\PhoneModel;
use App\Models\SellerStore;
use App\Models\User;
use App\Services\SystemOptions;
use App\Support\PersianDate;
use App\Support\PersianNumber;
use App\Support\SocialHandle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Sadegh19b\LaravelIranCities\Models\City;
use Sadegh19b\LaravelIranCities\Models\County;
use Sadegh19b\LaravelIranCities\Models\Province;
use Tests\TestCase;

class PhaseTwoHundredFortyStoreApplicationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_application_requires_the_new_identity_and_license_fields(): void
    {
        $user = User::factory()->create(['mobile' => '09120001111']);

        $this->actingAs($user)->put(route('storefront.update'), [
            'accept_terms' => 1, 'terms_version_id' => $this->publishStoreTerms()->id,
            'name' => 'فروشگاه تست',
            'slug' => 'test-store',
            'contact_phone' => '09120001111',
        ])->assertSessionHasErrors(['first_name', 'last_name', 'national_id', 'business_license_number', 'business_license_expires_at', 'province_id', 'city_id', 'address', 'logo', 'business_license']);

        $this->assertDatabaseMissing('seller_stores', ['user_id' => $user->id]);
    }

    public function test_duplicate_user_national_id_is_reported_before_store_creation(): void
    {
        $existingUser = User::factory()->create([
            'mobile' => '09120001071',
            'national_id' => '0067123457',
        ]);
        $user = User::factory()->create(['mobile' => '09120001072']);
        [$province, $city] = $this->location('استان کد ملی', 'شهر کد ملی');

        $this->actingAs($user)->put(route('storefront.update'), [
            'accept_terms' => 1, 'terms_version_id' => $this->publishStoreTerms()->id,
            'first_name' => 'کاربر',
            'last_name' => 'تکراری',
            'national_id' => '0067123457',
            'name' => 'فروشگاه تکراری',
            'slug' => 'duplicate-national-id-store',
            'contact_phone' => $user->mobile,
            'business_license_number' => 'LIC-DUPLICATE',
            'business_license_expires_at_year' => (int) PersianDate::format(now(), 'Y'),
            'business_license_expires_at_month' => (int) PersianDate::format(now(), 'm'),
            'business_license_expires_at_day' => (int) PersianDate::format(now(), 'd'),
            'province_id' => $province->id,
            'city_id' => $city->id,
            'address' => 'آدرس تکراری',
            'logo' => UploadedFile::fake()->create('duplicate-logo.jpg', 10, 'image/jpeg'),
            'business_license' => UploadedFile::fake()->create('duplicate-license.jpg', 10, 'image/jpeg'),
        ])->assertSessionHasErrors(['national_id']);

        $this->assertDatabaseMissing('seller_stores', ['user_id' => $user->id]);
        $this->assertSame('0067123457', $existingUser->fresh()->national_id);
    }

    public function test_store_application_requires_a_logo_and_rejects_past_expiry_dates(): void
    {
        $user = User::factory()->create(['mobile' => '09120001222']);
        [$province, $city] = $this->location('استان لوگو', 'شهر لوگو');
        $validPayload = [
            'first_name' => 'کاربر',
            'last_name' => 'لوگو',
            'national_id' => '0067123457',
            'name' => 'فروشگاه لوگو',
            'slug' => 'logo-store',
            'contact_phone' => $user->mobile,
            'business_license_number' => 'LIC-LOGO',
            'province_id' => $province->id,
            'city_id' => $city->id,
            'address' => 'آدرس لوگو',
            'business_license' => UploadedFile::fake()->create('license.jpg', 10, 'image/jpeg'),
        ];
        [$pastYear, $pastMonth, $pastDay] = array_map('intval', explode('/', PersianDate::format(now()->subDay())));

        $this->actingAs($user)->put(route('storefront.update'), [
            'accept_terms' => 1, 'terms_version_id' => $this->publishStoreTerms()->id,
            ...$validPayload,
            'business_license_expires_at_year' => $pastYear,
            'business_license_expires_at_month' => $pastMonth,
            'business_license_expires_at_day' => $pastDay,
        ])->assertSessionHasErrors(['logo', 'business_license_expires_at']);

        $this->assertDatabaseMissing('seller_stores', ['user_id' => $user->id]);
    }

    public function test_pending_storefront_hides_the_edit_form_until_management_decides(): void
    {
        $user = User::factory()->create(['mobile' => '09120001010']);
        SellerStore::create([
            'user_id' => $user->id,
            'slug' => 'pending-store',
            'name' => 'فروشگاه در انتظار',
            'first_name' => 'کاربر',
            'last_name' => 'در انتظار',
            'contact_phone' => $user->mobile,
            'approval_status' => 'pending',
            'is_enabled' => false,
        ]);

        $this->actingAs($user)->get(route('storefront.edit'))
            ->assertOk()
            ->assertSee('فرم ویرایش در دسترس نیست')
            ->assertDontSee('name="first_name"', false)
            ->assertSee('فروشگاه در انتظار');
    }

    public function test_admin_can_open_the_full_storefront_and_user_details_from_the_storefront_list(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create([
            'name' => 'فرشید نعمتی',
            'email' => 'farshid@example.test',
            'mobile' => '09120001020',
            'national_id' => '0012345678',
        ]);
        $store = SellerStore::create([
            'user_id' => $owner->id,
            'slug' => 'full-details-store',
            'name' => 'فروشگاه اطلاعات کامل',
            'first_name' => 'فرشید',
            'last_name' => 'نعمتی',
            'national_id' => '0012345678',
            'contact_phone' => '09120001020',
            'address' => 'تهران، خیابان اصلی',
            'business_license_number' => 'LIC-1020',
            'instagram_url' => 'digistocki',
            'approval_status' => 'pending',
            'is_enabled' => false,
        ]);

        $this->actingAs($admin)->get(route('admin.storefronts.index'))
            ->assertOk()
            ->assertSee(route('admin.storefronts.show', $store), false)
            ->assertSee($owner->name);

        $this->actingAs($admin)->get(route('admin.storefronts.show', $store))
            ->assertOk()
            ->assertSee($owner->name)
            ->assertSee($owner->email)
            ->assertSee($owner->mobile)
            ->assertSee($store->national_id)
            ->assertSee($store->business_license_number)
            ->assertSee($store->address)
            ->assertSee($store->instagram_url);
    }

    public function test_admin_approval_and_rejection_create_database_notifications(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create(['mobile' => '09120002222']);
        $store = SellerStore::create([
            'user_id' => $owner->id,
            'slug' => 'workflow-store',
            'name' => 'فروشگاه گردش کار',
            'approval_status' => 'pending',
            'is_enabled' => false,
        ]);

        $this->actingAs($admin)->patch(route('admin.storefronts.approve', $store))
            ->assertSessionHas('status', 'فروشگاه با موفقیت تأیید و فعال شد.');
        $this->assertTrue($store->fresh()->isPubliclyEnabled());
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $owner->id, 'type' => 'App\\Notifications\\StorefrontStatusNotification']);

        $this->actingAs($admin)->patch(route('admin.storefronts.reject', $store), ['rejection_reason' => 'تصویر جواز خوانا نیست.'])
            ->assertSessionHas('status', 'درخواست فروشگاه رد شد و علت برای کاربر ثبت گردید.');
        $this->assertSame('rejected', $store->fresh()->approval_status);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $owner->id, 'type' => 'App\\Notifications\\StorefrontStatusNotification']);
    }

    public function test_persian_license_date_parts_are_combined_before_persistence(): void
    {
        $user = User::factory()->create(['mobile' => '09120003333']);
        $province = Province::create(['name' => 'استان تاریخ', 'tel_prefix' => '98']);
        $county = County::create(['name' => 'شهرستان تاریخ', 'province_id' => $province->id]);
        $city = City::create(['name' => 'شهر تاریخ', 'province_id' => $province->id, 'county_id' => $county->id]);

        $response = $this->actingAs($user)->put(route('storefront.update'), [
            'accept_terms' => 1, 'terms_version_id' => $this->publishStoreTerms()->id,
            'first_name' => 'کاربر',
            'last_name' => 'تاریخ',
            'national_id' => '0067123457',
            'name' => 'فروشگاه تاریخ',
            'slug' => 'date_store',
            'contact_phone' => '09120003333',
            'business_license_number' => 'LIC-DATE',
            'business_license_expires_at_year' => '1405',
            'business_license_expires_at_month' => '12',
            'business_license_expires_at_day' => '29',
            'province_id' => $province->id,
            'city_id' => $city->id,
            'address' => 'آدرس تاریخ',
            'business_license' => UploadedFile::fake()->create('license-date.jpg', 10, 'image/jpeg'),
            'logo' => UploadedFile::fake()->create('logo-date.jpg', 10, 'image/jpeg'),
        ]);

        $response->assertRedirect();
        $this->assertSame(PersianDate::parseDate('1405/12/29')?->toDateString(), SellerStore::firstOrFail()->business_license_expires_at->toDateString());
        $this->assertSeeDateSelectOn($this->actingAs($user)->get(route('storefront.edit')));
    }

    public function test_empty_license_date_defaults_to_today_and_limits_years(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['mobile' => '09120004444']);
        $currentYear = (int) PersianDate::format(now(), 'Y');

        $this->actingAs($admin)->get(route('admin.storefronts.edit', $user))
            ->assertOk()
            ->assertSee('name="business_license_expires_at_year"', false)
            ->assertDontSee('value="1350"', false)
            ->assertSee('value="'.$currentYear.'" selected', false)
            ->assertSee('value="'.($currentYear + 10).'"', false)
            ->assertDontSee('value="'.($currentYear + 11).'"', false);
    }

    public function test_license_year_after_current_year_is_rejected(): void
    {
        $user = User::factory()->create(['mobile' => '09120005555']);

        $this->actingAs($user)->put(route('storefront.update'), [
            'accept_terms' => 1, 'terms_version_id' => $this->publishStoreTerms()->id,
            'first_name' => 'کاربر',
            'last_name' => 'سال',
            'national_id' => '0067123457',
            'name' => 'فروشگاه سال',
            'slug' => 'year-store',
            'contact_phone' => '09120005555',
            'business_license_number' => 'LIC-YEAR',
            'business_license_expires_at_year' => (int) PersianDate::format(now(), 'Y') + 11,
            'business_license_expires_at_month' => '1',
            'business_license_expires_at_day' => '1',
        ])->assertSessionHasErrors('business_license_expires_at_year');

        $this->assertDatabaseMissing('seller_stores', ['user_id' => $user->id]);
    }

    public function test_social_accounts_store_handles_and_render_as_platform_links(): void
    {
        $user = User::factory()->create(['mobile' => '09120006666']);
        $province = Province::create(['name' => 'استان شبکه', 'tel_prefix' => '97']);
        $county = County::create(['name' => 'شهرستان شبکه', 'province_id' => $province->id]);
        $city = City::create(['name' => 'شهر شبکه', 'province_id' => $province->id, 'county_id' => $county->id]);

        $this->actingAs($user)->put(route('storefront.update'), [
            'accept_terms' => 1, 'terms_version_id' => $this->publishStoreTerms()->id,
            'first_name' => 'کاربر',
            'last_name' => 'شبکه',
            'national_id' => '0067123457',
            'name' => 'فروشگاه شبکه',
            'slug' => 'social_store',
            'contact_phone' => '09129990000',
            'business_license_number' => 'LIC-SOCIAL',
            'business_license_expires_at_year' => '1405',
            'business_license_expires_at_month' => '12',
            'business_license_expires_at_day' => '29',
            'province_id' => $province->id,
            'city_id' => $city->id,
            'address' => 'آدرس شبکه',
            'business_license' => UploadedFile::fake()->create('license-social.jpg', 10, 'image/jpeg'),
            'logo' => UploadedFile::fake()->create('logo-social.jpg', 10, 'image/jpeg'),
            'instagram_url' => '@digistocki',
            'telegram_url' => 'https://t.me/digistocki',
            'telegram_channel' => 'https://t.me/Shop_Updates',
            'whatsapp_url' => '989120000000',
            'bale_url' => 'digistocki',
            'rubika_url' => 'rubika_shop',
            'website_url' => 'www.digistocki.test/store',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $store = SellerStore::firstOrFail();
        $this->assertSame('digistocki', $store->instagram_url);
        $this->assertSame('digistocki', $store->telegram_url);
        $this->assertSame('shop_updates', $store->telegram_channel);
        $this->assertSame('989120000000', $store->whatsapp_url);
        $this->assertSame('digistocki', $store->bale_url);
        $this->assertSame('rubika_shop', $store->rubika_url);
        $this->assertSame('09120006666', $store->contact_phone);
        $this->assertSame('https://www.digistocki.test/store', $store->website_url);

        $store->update(['approval_status' => 'approved', 'is_enabled' => true]);
        $this->actingAs($user)->get(route('storefront.show', $store))
            ->assertOk()
            ->assertSee(SocialHandle::url($store->instagram_url, 'instagram'), false)
            ->assertSee(SocialHandle::url($store->telegram_url, 'telegram'), false)
            ->assertSee(SocialHandle::url($store->whatsapp_url, 'whatsapp'), false)
            ->assertSee('https://www.digistocki.test/store', false)
            ->assertSee('وب‌سایت', false);
    }

    public function test_admin_can_save_a_persian_storefront_address(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create(['mobile' => '09120007777']);

        $this->actingAs($admin)->put(route('admin.storefronts.update', $owner), [
            'approval_status' => 'pending',
            'name' => 'فروشگاه مدیریت',
            'slug' => 'admin_persian_address',
            'address' => 'مازندران، بابلسر، خیابان اصلی، پلاک ۱۲',
            'logo' => UploadedFile::fake()->createWithContent('admin-logo.png', file_get_contents(public_path('images/logo-192.png'))),
            'business_license' => UploadedFile::fake()->createWithContent('admin-license.png', file_get_contents(public_path('images/brand-default.png'))),
        ])->assertRedirect();

        $this->assertDatabaseHas('seller_stores', [
            'user_id' => $owner->id,
            'address' => 'مازندران، بابلسر، خیابان اصلی، پلاک 12',
        ]);
    }

    public function test_storefront_form_uses_a_locked_account_phone_and_leaves_social_handles_blank(): void
    {
        $user = User::factory()->create(['mobile' => '09120008888', 'name' => 'نام کامل از کاربر']);
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create(['mobile' => '09120009999']);

        $storefrontResponse = $this->actingAs($user)->get(route('storefront.edit'));
        $storefrontResponse->assertOk()
            ->assertSee('grid min-w-0 grid-cols-1 gap-2 min-[400px]:grid-cols-2', false)
            ->assertSee('mt-4 grid min-w-0 grid-cols-1 gap-4 sm:grid-cols-2', false)
            ->assertSee('border-t border-slate-100 pt-5', false)
            ->assertSee('store-registration-form space-y-2', false)
            ->assertSee('value="09120008888"', false)
            ->assertSee('readonly aria-readonly="true"', false)
            ->assertSee('https://instagram.com/', false)
            ->assertSee('https://t.me/', false)
            ->assertSee('https://wa.me/', false)
            ->assertSee('name="website_url"', false)
            ->assertSee('id="store-name"', false)
            ->assertSee('value="989120008888"', false);
        $this->assertMatchesRegularExpression('/<input id="store-name" name="name"\s+value=""/', $storefrontResponse->getContent());

        $storefrontDocument = new \DOMDocument;
        @$storefrontDocument->loadHTML($storefrontResponse->getContent());
        $storefrontXPath = new \DOMXPath($storefrontDocument);
        $storefrontForm = $storefrontXPath->query('//form[contains(@action, "/my-store")]')->item(0);
        $socialSection = $storefrontXPath->query('.//div[contains(concat(" ", normalize-space(@class), " "), " border-t ")]', $storefrontForm)->item(0);
        $saveButton = $storefrontXPath->query('.//button[not(@type) and contains(concat(" ", normalize-space(@class), " "), " mobile-button ")]', $storefrontForm)->item(0);

        $this->assertNotNull($storefrontForm);
        $this->assertNotNull($socialSection);
        $this->assertNotNull($saveButton);
        $this->assertSame($storefrontForm->getNodePath(), $socialSection->parentNode?->getNodePath());
        $this->assertSame($storefrontForm->getNodePath(), $saveButton->parentNode?->getNodePath());

        $storefrontDocument = new \DOMDocument;
        @$storefrontDocument->loadHTML($storefrontResponse->getContent());
        $storefrontXPath = new \DOMXPath($storefrontDocument);
        $storefrontForm = $storefrontXPath->query('//form[contains(@action, "/my-store")]')->item(0);
        $socialSection = $storefrontXPath->query('.//div[contains(concat(" ", normalize-space(@class), " "), " border-t ")]', $storefrontForm)->item(0);
        $saveButton = $storefrontXPath->query('.//button[not(@type) and contains(concat(" ", normalize-space(@class), " "), " mobile-button ")]', $storefrontForm)->item(0);

        $this->assertSame($storefrontForm, $socialSection?->parentNode);
        $this->assertSame($storefrontForm, $saveButton?->parentNode);

        $this->actingAs($admin)->get(route('admin.storefronts.edit', $owner))
            ->assertOk()
            ->assertSee('value="989120009999"', false);
    }

    public function test_storefront_edit_forms_show_existing_images_and_remove_controls(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('stores/current-logo.webp', 'logo');
        Storage::disk('public')->put('business-licenses/current-license.webp', 'license');

        $user = User::factory()->create(['mobile' => '09120001030']);
        $admin = User::factory()->create(['role' => 'admin']);
        $store = SellerStore::create([
            'user_id' => $user->id,
            'slug' => 'image-preview-store',
            'name' => 'فروشگاه پیش‌نمایش تصاویر',
            'logo_path' => 'stores/current-logo.webp',
            'business_license_path' => 'business-licenses/current-license.webp',
            'approval_status' => 'approved',
            'is_enabled' => true,
        ]);

        $this->actingAs($user)->get(route('storefront.edit'))
            ->assertOk()
            ->assertSee(asset('storage/'.$store->logo_path), false)
            ->assertSee(asset('storage/'.$store->business_license_path), false)
            ->assertSee('name="remove_logo"', false)
            ->assertSee('name="remove_business_license"', false);

        $this->actingAs($admin)->get(route('admin.storefronts.edit', $user))
            ->assertOk()
            ->assertSee(asset('storage/'.$store->logo_path), false)
            ->assertSee(asset('storage/'.$store->business_license_path), false)
            ->assertSee('name="remove_logo"', false)
            ->assertSee('name="remove_business_license"', false);
    }

    public function test_storefront_exterior_image_supports_gallery_and_camera_inputs(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['mobile' => '09120001031']);
        [$province, $city] = $this->location('استان سردر', 'شهر سردر');

        $this->actingAs($user)->put(route('storefront.update'), [
            'accept_terms' => 1, 'terms_version_id' => $this->publishStoreTerms()->id,
            'first_name' => 'کاربر',
            'last_name' => 'سردر',
            'national_id' => '0067123457',
            'name' => 'فروشگاه سردر',
            'slug' => 'storefront_exterior_image',
            'contact_phone' => $user->mobile,
            'business_license_number' => 'LIC-EXTERIOR',
            'business_license_expires_at_year' => (int) PersianDate::format(now(), 'Y'),
            'business_license_expires_at_month' => (int) PersianDate::format(now(), 'm'),
            'business_license_expires_at_day' => min(29, (int) PersianDate::format(now(), 'd')),
            'province_id' => $province->id,
            'city_id' => $city->id,
            'address' => 'آدرس فروشگاه سردر',
            'logo' => UploadedFile::fake()->create('logo.jpg', 10, 'image/jpeg'),
            'business_license' => UploadedFile::fake()->create('license.jpg', 10, 'image/jpeg'),
            'exterior_image_camera' => UploadedFile::fake()->create('exterior.jpg', 10, 'image/jpeg'),
        ])->assertRedirect();

        $store = SellerStore::where('user_id', $user->id)->firstOrFail();
        $this->assertStringStartsWith('store-exteriors/', $store->exterior_image_path);
        Storage::disk('public')->assertExists($store->exterior_image_path);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.storefronts.edit', $user))
            ->assertOk()
            ->assertSee('تصویر نمایش بیرون (سردر) فروشگاه')
            ->assertSee('name="exterior_image_camera"', false)
            ->assertSee('capture="environment"', false)
            ->assertSee(asset('storage/'.$store->exterior_image_path), false);
    }

    public function test_storefront_exterior_image_is_rendered_in_public_hero_and_removed_with_store(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('store-exteriors/hero.webp', 'exterior');
        $store = SellerStore::create([
            'user_id' => User::factory()->create()->id,
            'slug' => 'storefront-exterior-hero',
            'name' => 'فروشگاه با سردر',
            'approval_status' => 'approved',
            'is_enabled' => true,
            'exterior_image_path' => 'store-exteriors/hero.webp',
        ]);

        $this->get(route('storefront.show', $store))
            ->assertOk()
            ->assertSee('background-image: url(\''.asset('storage/'.$store->exterior_image_path).'\');', false);

        $store->delete();
        Storage::disk('public')->assertMissing('store-exteriors/hero.webp');
    }

    public function test_admin_storefront_form_can_save_the_exterior_image(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create(['mobile' => '09120001032']);

        $this->actingAs($admin)->put(route('admin.storefronts.update', $owner), [
            'name' => 'فروشگاه مدیریت‌شده',
            'slug' => 'admin_exterior_store',
            'approval_status' => 'approved',
            'listing_approval_mode' => 'manual',
            'store_enabled' => 1,
            'contact_phone' => $owner->mobile,
            'logo' => UploadedFile::fake()->createWithContent('admin-logo.png', file_get_contents(public_path('images/logo-192.png'))),
            'exterior_image' => UploadedFile::fake()->createWithContent('admin-exterior.png', file_get_contents(public_path('images/brand-default.png'))),
        ])->assertRedirect(route('admin.storefronts.index'));

        $store = SellerStore::where('user_id', $owner->id)->firstOrFail();
        $this->assertStringStartsWith('store-exteriors/', $store->exterior_image_path);
        Storage::disk('public')->assertExists($store->exterior_image_path);

        $this->actingAs($admin)->get(route('admin.storefronts.edit', $owner))
            ->assertOk()
            ->assertSee('name="exterior_image_camera"', false)
            ->assertSee('تصویر نمایش بیرون (سردر) فروشگاه');
    }

    public function test_storefront_forms_show_contextual_guidance_and_configured_image_size(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['mobile' => '09120001050']);
        $maxSize = PersianNumber::digits(app(SystemOptions::class)->maxImageUploadMb());

        $this->actingAs($user)->get(route('storefront.edit'))
            ->assertOk()
            ->assertSee('نام و نام خانوادگی، کد ملی و شماره تماس درخواست‌کننده باید با مدارک جواز کسب مطابقت داشته باشند.')
            ->assertSee('حداکثر حجم تصویر '.$maxSize.' مگابایت.')
            ->assertSee('شماره صنفی باید مطابق جواز کسب درخواست‌کننده باشد.')
            ->assertDontSee('حداکثر حجم طبق تنظیمات سیستم است');

        $this->actingAs($admin)->get(route('admin.storefronts.edit', $user))
            ->assertOk()
            ->assertSee('نام و نام خانوادگی، کد ملی و شماره تماس درخواست‌کننده باید با مدارک جواز کسب مطابقت داشته باشند.')
            ->assertSee('حداکثر حجم تصویر '.$maxSize.' مگابایت.')
            ->assertSee('شماره صنفی باید مطابق جواز کسب درخواست‌کننده باشد.');
    }

    public function test_sidebar_store_label_changes_after_storefront_approval(): void
    {
        $user = User::factory()->create(['mobile' => '09120001060']);

        $this->actingAs($user)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('درخواست پنل فروشگاهی')
            ->assertDontSee('فروشگاه من');

        SellerStore::create([
            'user_id' => $user->id,
            'slug' => 'approved-sidebar-store',
            'name' => 'فروشگاه من',
            'approval_status' => 'approved',
            'is_enabled' => true,
        ]);

        $user = $user->fresh();
        $this->actingAs($user)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('فروشگاه من')
            ->assertDontSee('درخواست پنل فروشگاهی');
    }

    public function test_storefront_image_controls_can_remove_existing_files(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('stores/remove-logo.webp', 'logo');
        Storage::disk('public')->put('business-licenses/remove-license.webp', 'license');

        $user = User::factory()->create(['mobile' => '09120001040']);
        $province = Province::create(['name' => 'استان حذف', 'tel_prefix' => '96']);
        $county = County::create(['name' => 'شهرستان حذف', 'province_id' => $province->id]);
        $city = City::create(['name' => 'شهر حذف', 'province_id' => $province->id, 'county_id' => $county->id]);
        $store = SellerStore::create([
            'user_id' => $user->id,
            'slug' => 'remove-image-store',
            'name' => 'فروشگاه حذف تصاویر',
            'first_name' => 'کاربر',
            'last_name' => 'تصویر',
            'national_id' => '0067123457',
            'contact_phone' => $user->mobile,
            'business_license_number' => 'LIC-1040',
            'business_license_expires_at' => '2030-01-01',
            'logo_path' => 'stores/remove-logo.webp',
            'business_license_path' => 'business-licenses/remove-license.webp',
            'approval_status' => 'approved',
            'is_enabled' => true,
        ]);

        $this->actingAs($user)->put(route('storefront.update'), [
            'accept_terms' => 1, 'terms_version_id' => $this->publishStoreTerms()->id,
            'first_name' => 'کاربر',
            'last_name' => 'تصویر',
            'national_id' => '0067123457',
            'name' => $store->name,
            'contact_phone' => $user->mobile,
            'business_license_number' => 'LIC-1040',
            'business_license_expires_at_year' => '1405',
            'business_license_expires_at_month' => '12',
            'business_license_expires_at_day' => '29',
            'province_id' => $province->id,
            'city_id' => $city->id,
            'address' => 'آدرس حذف',
            'remove_logo' => 1,
            'remove_business_license' => 1,
            'logo' => UploadedFile::fake()->create('new-logo.jpg', 10, 'image/jpeg'),
            'business_license' => UploadedFile::fake()->create('new-license.jpg', 10, 'image/jpeg'),
        ])->assertRedirect();

        Storage::disk('public')->assertMissing('stores/remove-logo.webp');
        Storage::disk('public')->assertMissing('business-licenses/remove-license.webp');
        $this->assertNotSame('stores/remove-logo.webp', $store->refresh()->logo_path);
        $this->assertNotSame('business-licenses/remove-license.webp', $store->business_license_path);
    }

    public function test_deleting_a_storefront_removes_its_stored_images(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('stores/deleted-logo.webp', 'logo');
        Storage::disk('public')->put('business-licenses/deleted-license.webp', 'license');

        $store = SellerStore::create([
            'user_id' => User::factory()->create()->id,
            'slug' => 'deleted-image-store',
            'name' => 'فروشگاه حذف‌شده',
            'logo_path' => 'stores/deleted-logo.webp',
            'business_license_path' => 'business-licenses/deleted-license.webp',
        ]);

        $store->delete();

        Storage::disk('public')->assertMissing('stores/deleted-logo.webp');
        Storage::disk('public')->assertMissing('business-licenses/deleted-license.webp');
    }

    public function test_admin_can_delete_a_rejected_store_without_listings_and_its_images(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('stores/rejected-logo.webp', 'logo');
        Storage::disk('public')->put('business-licenses/rejected-license.webp', 'license');

        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create();
        $store = SellerStore::create([
            'user_id' => $owner->id,
            'slug' => 'rejected-without-listings',
            'name' => 'فروشگاه قابل حذف',
            'approval_status' => 'rejected',
            'is_enabled' => false,
            'logo_path' => 'stores/rejected-logo.webp',
            'business_license_path' => 'business-licenses/rejected-license.webp',
        ]);

        $this->actingAs($admin)->delete(route('admin.storefronts.destroy', $store))
            ->assertRedirect(route('admin.storefronts.index'))
            ->assertSessionHas('status', 'فروشگاه ردشده با موفقیت حذف شد و تصاویر آن نیز از هاست پاک شدند.');

        $this->assertDatabaseMissing('seller_stores', ['id' => $store->id]);
        Storage::disk('public')->assertMissing('stores/rejected-logo.webp');
        Storage::disk('public')->assertMissing('business-licenses/rejected-license.webp');
    }

    public function test_admin_cannot_delete_a_non_rejected_store_or_a_rejected_store_with_listings(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $pendingOwner = User::factory()->create();
        $pendingStore = SellerStore::create([
            'user_id' => $pendingOwner->id,
            'slug' => 'pending-store-delete-blocked',
            'name' => 'فروشگاه در انتظار',
            'approval_status' => 'pending',
        ]);

        $this->actingAs($admin)->delete(route('admin.storefronts.destroy', $pendingStore))
            ->assertSessionHasErrors('storefront');
        $this->assertDatabaseHas('seller_stores', ['id' => $pendingStore->id]);

        $owner = User::factory()->create();
        $store = SellerStore::create([
            'user_id' => $owner->id,
            'slug' => 'rejected-store-with-listing',
            'name' => 'فروشگاه دارای آگهی',
            'approval_status' => 'rejected',
            'is_enabled' => false,
        ]);
        $brand = Brand::create(['name' => 'برند تست حذف', 'slug' => 'delete-test-brand']);
        $model = PhoneModel::create([
            'brand_id' => $brand->id,
            'name' => 'مدل تست حذف',
            'slug' => 'delete-test-model',
        ]);
        Listing::create([
            'user_id' => $owner->id,
            'brand_id' => $brand->id,
            'phone_model_id' => $model->id,
            'title' => 'آگهی مانع حذف فروشگاه',
            'slug' => 'listing-blocking-store-delete',
            'price' => 1000000,
            'status' => 'rejected',
        ]);

        $this->actingAs($admin)->delete(route('admin.storefronts.destroy', $store))
            ->assertSessionHasErrors('storefront');
        $this->assertDatabaseHas('seller_stores', ['id' => $store->id]);
    }

    private function assertSeeDateSelectOn($response): void
    {
        $response->assertOk()
            ->assertSee('name="business_license_expires_at_day"', false)
            ->assertSee('name="business_license_expires_at_month"', false)
            ->assertSee('name="business_license_expires_at_year"', false)
            ->assertDontSee('value="1350"', false)
            ->assertSee('value="'.(int) PersianDate::format(now(), 'Y').'"', false)
            ->assertDontSee('data-persian-datepicker', false);
    }

    /** @return array{0: Province, 1: City} */
    private function location(string $provinceName, string $cityName): array
    {
        $province = Province::create(['name' => $provinceName, 'tel_prefix' => '98']);
        $county = County::create(['name' => $provinceName.' شهرستان', 'province_id' => $province->id]);
        $city = City::create(['name' => $cityName, 'province_id' => $province->id, 'county_id' => $county->id]);

        return [$province, $city];
    }
}
