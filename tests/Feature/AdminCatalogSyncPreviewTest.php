<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\PhoneModel;
use App\Models\PhoneSeries;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class AdminCatalogSyncPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_sync_page_is_admin_only_and_does_not_call_remote_service_on_load(): void
    {
        Http::preventStrayRequests();

        $this->get(route('admin.catalog.sync.index'))->assertRedirect(route('login'));

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.catalog.sync.index'))
            ->assertOk()
            ->assertSee('همگام‌سازی کاتالوگ')
            ->assertSee('هیچ برند، سری یا مدلی ذخیره');
    }

    public function test_brand_preview_marks_existing_brands_without_writing_catalog_records(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Brand::create(['device_type' => 'mobile', 'name' => 'شیائومی', 'name_en' => 'Xiaomi', 'slug' => 'xiaomi-sync-test']);
        $brandCount = Brand::query()->count();
        $endpoint = config('services.gsmarena_catalog.endpoint');
        Log::spy();
        Http::fake([$endpoint.'*' => Http::response([
            'status' => 200,
            'data' => [
                ['brand_id' => 80, 'brand_name' => 'Xiaomi', 'key' => 'xiaomi', 'device_count' => 503],
                ['brand_id' => 9, 'brand_name' => 'Samsung', 'key' => 'samsung', 'device_count' => 365],
            ],
        ])]);

        $this->actingAs($admin)->get(route('admin.catalog.sync.preview', ['action' => 'brands']))
            ->assertOk()
            ->assertSee('Xiaomi')
            ->assertSee('تطبیق با Xiaomi')
            ->assertSee('Samsung')
            ->assertSee('نیازمند تطبیق برند');

        $this->assertSame($brandCount, Brand::query()->count());
        $this->assertSame(0, PhoneModel::query()->count());
        Log::shouldHaveReceived('info')->once()->with('Catalog sync request completed.', \Mockery::on(
            fn (array $context): bool => $context['action'] === 'brands'
                && $context['outcome'] === 'success'
                && isset($context['duration_ms'])
                && $context['record_count'] === 2,
        ));
    }

    public function test_model_preview_marks_existing_models_and_preserves_catalog(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $brand = Brand::create(['device_type' => 'mobile', 'name' => 'Xiaomi', 'name_en' => 'Xiaomi', 'slug' => 'xiaomi-sync-model-test']);
        PhoneModel::create([
            'brand_id' => $brand->id,
            'device_type' => 'mobile',
            'name' => 'Xiaomi 14 Ultra',
            'name_en' => 'Xiaomi 14 Ultra',
            'name_fa' => 'شیائومی ۱۴ اولترا',
            'slug' => 'xiaomi-14-ultra-sync-test',
        ]);
        $brandCount = Brand::query()->count();
        $modelCount = PhoneModel::query()->count();
        $endpoint = config('services.gsmarena_catalog.endpoint');
        Http::fake([$endpoint.'*' => Http::response([
            'status' => 200,
            'data' => [
                'device_list' => [
                    ['device_name' => '14 Ultra', 'key' => 'xiaomi_14_ultra-1'],
                    ['device_name' => '15 Ultra', 'key' => 'xiaomi_15_ultra-2'],
                ],
                'total_page' => 3,
            ],
        ])]);

        $this->actingAs($admin)->get(route('admin.catalog.sync.preview', [
            'action' => 'devices',
            'brand_id' => 80,
            'brand_key' => 'xiaomi',
            'brand_name' => 'Xiaomi',
            'page' => 1,
        ]))->assertOk()
            ->assertSee('14 Ultra')
            ->assertSee('Xiaomi 14 Ultra')
            ->assertSee('15 Ultra')
            ->assertSee('نام فارسی')
            ->assertSee('نوع کالای دیجیتال')
            ->assertSee('سری محصول')
            ->assertSee('تعریف سری جدید')
            ->assertSee('تأیید مدیر و افزودن انتخاب‌ها')
            ->assertSee('تطبیق محلی پیدا نشد');

        $this->assertSame($brandCount, Brand::query()->count());
        $this->assertSame($modelCount, PhoneModel::query()->count());
    }

    public function test_model_preview_suggests_device_type_and_series_and_lists_series_by_type(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $mobileBrand = Brand::create(['device_type' => 'mobile', 'name' => 'Xiaomi', 'name_en' => 'Xiaomi', 'slug' => 'xiaomi-sync-detect-mobile']);
        $laptopBrand = Brand::create(['device_type' => 'laptop', 'name' => 'Xiaomi', 'name_en' => 'Xiaomi', 'slug' => 'xiaomi-sync-detect-laptop']);
        $tabletBrand = Brand::create(['device_type' => 'tablet', 'name' => 'Xiaomi', 'name_en' => 'Xiaomi', 'slug' => 'xiaomi-sync-detect-tablet']);
        PhoneSeries::create(['brand_id' => $mobileBrand->id, 'name' => 'Xiaomi 15', 'name_en' => 'Xiaomi 15', 'name_fa' => 'شیائومی ۱۵', 'slug' => 'xiaomi-15-sync-detect', 'is_active' => true]);
        PhoneSeries::create(['brand_id' => $laptopBrand->id, 'name' => 'Book', 'name_en' => 'Book', 'name_fa' => 'بوک', 'slug' => 'book-sync-detect', 'is_active' => true]);
        PhoneSeries::create(['brand_id' => $tabletBrand->id, 'name' => 'Pad', 'name_en' => 'Pad', 'name_fa' => 'پد', 'slug' => 'pad-sync-detect', 'is_active' => true]);

        $endpoint = config('services.gsmarena_catalog.endpoint');
        Http::fake([$endpoint.'*' => Http::response([
            'status' => 200,
            'data' => [
                'device_list' => [
                    ['device_name' => '15 Ultra', 'key' => 'xiaomi_15_ultra-detect'],
                    ['device_name' => 'Book Air 14', 'key' => 'xiaomi_book_air_14-detect'],
                    ['device_name' => 'Pad 7', 'key' => 'xiaomi_pad_7-detect'],
                    ['device_name' => 'Watch S4', 'key' => 'xiaomi_watch_s4-detect'],
                ],
                'total_page' => 1,
            ],
        ])]);

        $this->actingAs($admin)->get(route('admin.catalog.sync.preview', [
            'action' => 'devices', 'brand_id' => 80, 'brand_key' => 'xiaomi', 'brand_name' => 'Xiaomi', 'page' => 1,
        ]))->assertOk()
            ->assertSee('data-device-type-select', false)
            ->assertSee('data-series-device-type="laptop"', false)
            ->assertSee('data-series-device-type="tablet"', false)
            ->assertSee('سری پیشنهادی به‌صورت خودکار تشخیص داده شد')
            ->assertSee('سری مربوط به مدل تعریف نشده است، لطفاً تعریف کنید.');
    }

    public function test_galaxy_tab_models_are_detected_as_tablets_and_match_tablet_series(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $brand = Brand::create(['device_type' => 'tablet', 'name' => 'Samsung', 'name_en' => 'Samsung', 'slug' => 'samsung-tab-detection']);
        $series = PhoneSeries::create([
            'brand_id' => $brand->id,
            'name' => 'Galaxy Tab',
            'name_en' => 'Galaxy Tab',
            'name_fa' => 'گلکسی تب',
            'slug' => 'galaxy-tab-detection',
            'is_active' => true,
        ]);

        $endpoint = config('services.gsmarena_catalog.endpoint');
        Http::fake([$endpoint.'*' => Http::response([
            'status' => 200,
            'data' => [
                'device_list' => [['device_name' => 'Galaxy Tab S12 Ultra', 'key' => 'samsung_galaxy_tab_s12_ultra-detect']],
                'total_page' => 1,
            ],
        ])]);

        $response = $this->actingAs($admin)->get(route('admin.catalog.sync.preview', [
            'action' => 'devices', 'brand_id' => 9, 'brand_key' => 'samsung', 'brand_name' => 'Samsung', 'page' => 1,
        ]))->assertOk();

        $html = $response->getContent();
        $row = collect(explode('<tr', $html))->first(fn (string $candidate): bool => str_contains($candidate, 'Galaxy Tab S12 Ultra'));
        $this->assertNotNull($row);
        $this->assertStringContainsString('value="tablet" selected', $row);
        $this->assertStringContainsString('value="'.$series->id.'" data-series-device-type="tablet" selected', $row);
    }

    public function test_catalog_records_are_added_only_after_admin_confirmation_and_only_for_revalidated_selections(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $endpoint = config('services.gsmarena_catalog.endpoint');
        Http::fake([$endpoint.'*' => function (Request $request) {
            if ($request->method() === 'GET') {
                return Http::response(['status' => 200, 'data' => [
                    ['brand_id' => 80, 'brand_name' => 'Xiaomi', 'key' => 'xiaomi'],
                ]]);
            }

            return Http::response(['status' => 200, 'data' => [
                'total_page' => 1,
                'device_list' => [
                    ['device_name' => 'Xiaomi 16', 'key' => 'xiaomi_16-1'],
                    ['device_name' => 'Xiaomi Watch 5', 'key' => 'xiaomi_watch_5-2'],
                ],
            ]]);
        }]);

        $payload = [
            'brand_id' => 80,
            'brand_name' => 'Xiaomi',
            'brand_key' => 'xiaomi',
            'page' => 1,
            'device_keys' => ['xiaomi_16-1'],
            'model_data' => [
                ['key' => 'xiaomi_16-1', 'device_type' => 'mobile', 'name_fa' => 'شیائومی ۱۶', 'series_choice' => '__new__', 'new_series_name_en' => 'Xiaomi 16', 'new_series_name_fa' => 'شیائومی ۱۶'],
            ],
        ];

        $this->actingAs($admin)->from(route('admin.catalog.sync.index'))
            ->post(route('admin.catalog.sync.import'), $payload)
            ->assertRedirect(route('admin.catalog.sync.index'))
            ->assertSessionHasErrors('confirm_import');
        $this->assertSame(0, Brand::query()->count());
        $this->assertSame(0, PhoneModel::query()->count());

        $this->actingAs($admin)->post(route('admin.catalog.sync.import'), $payload + ['confirm_import' => '1'])
            ->assertRedirect(route('admin.catalog.sync.index'))
            ->assertSessionHas('status');

        $brand = Brand::query()->where('name_en', 'Xiaomi')->firstOrFail();
        $series = PhoneSeries::query()->where('brand_id', $brand->id)->firstOrFail();
        $model = PhoneModel::query()->where('brand_id', $brand->id)->firstOrFail();
        $this->assertSame(1, Brand::query()->count());
        $this->assertSame(1, PhoneSeries::query()->count());
        $this->assertSame(1, PhoneModel::query()->count());
        $this->assertSame('Xiaomi 16', $model->name_en);
        $this->assertSame('شیائومی 16', $model->name_fa);
        $this->assertSame($series->id, $model->phone_series_id);
        $this->assertSame('Xiaomi 16', $series->name_en);
        $this->assertSame('شیائومی 16', $series->name_fa);
    }

    public function test_model_import_requires_persian_name_and_series_before_remote_revalidation_or_database_writes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Http::preventStrayRequests();

        $this->actingAs($admin)->from(route('admin.catalog.sync.index'))
            ->post(route('admin.catalog.sync.import'), [
                'confirm_import' => '1',
                'brand_id' => 80,
                'brand_name' => 'Xiaomi',
                'brand_key' => 'xiaomi',
                'page' => 1,
                'device_keys' => ['xiaomi_16-1'],
                'model_data' => [['key' => 'xiaomi_16-1', 'device_type' => 'mobile', 'name_fa' => '', 'series_choice' => '']],
            ])
            ->assertRedirect(route('admin.catalog.sync.index'))
            ->assertSessionHasErrors('model_data');

        $this->assertSame(0, Brand::query()->count());
        $this->assertSame(0, PhoneSeries::query()->count());
        $this->assertSame(0, PhoneModel::query()->count());
    }

    public function test_selected_device_type_creates_model_and_series_under_the_matching_type_brand(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $endpoint = config('services.gsmarena_catalog.endpoint');
        Http::fake([$endpoint.'*' => function (Request $request) {
            if ($request->method() === 'GET') {
                return Http::response(['status' => 200, 'data' => [
                    ['brand_id' => 80, 'brand_name' => 'Xiaomi', 'key' => 'xiaomi'],
                ]]);
            }

            return Http::response(['status' => 200, 'data' => [
                'total_page' => 1,
                'device_list' => [['device_name' => 'Pad 7', 'key' => 'xiaomi_pad_7-1']],
            ]]);
        }]);

        $this->actingAs($admin)->post(route('admin.catalog.sync.import'), [
            'confirm_import' => '1',
            'brand_id' => 80,
            'brand_name' => 'Xiaomi',
            'brand_key' => 'xiaomi',
            'page' => 1,
            'device_keys' => ['xiaomi_pad_7-1'],
            'model_data' => [[
                'key' => 'xiaomi_pad_7-1',
                'device_type' => 'tablet',
                'name_fa' => 'شیائومی پد ۷',
                'series_choice' => '__new__',
                'new_series_name_en' => 'Pad',
                'new_series_name_fa' => 'پد',
            ]],
        ])->assertRedirect(route('admin.catalog.sync.index'))->assertSessionHas('status');

        $brand = Brand::query()->where('device_type', 'tablet')->where('name_en', 'Xiaomi')->firstOrFail();
        $series = PhoneSeries::query()->where('brand_id', $brand->id)->firstOrFail();
        $model = PhoneModel::query()->where('brand_id', $brand->id)->firstOrFail();
        $this->assertSame('tablet', $model->device_type);
        $this->assertSame($brand->id, $series->brand_id);
        $this->assertSame($series->id, $model->phone_series_id);
    }

    public function test_upstream_failure_is_reported_to_the_admin_and_logged_without_response_body(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $endpoint = config('services.gsmarena_catalog.endpoint');
        Log::spy();
        Http::fake([$endpoint.'*' => Http::response(['error' => 'temporary upstream failure'], 503)]);

        $this->actingAs($admin)->from(route('admin.catalog.sync.index'))
            ->get(route('admin.catalog.sync.preview', ['action' => 'brands']))
            ->assertRedirect(route('admin.catalog.sync.index'))
            ->assertSessionHas('error', 'سرویس کاتالوگ پاسخ قابل‌استفاده‌ای برنگرداند.');

        Log::shouldHaveReceived('warning')->once()->with('Catalog sync request failed.', \Mockery::on(
            fn (array $context): bool => $context['action'] === 'brands'
                && $context['failure'] === 'upstream_error_or_invalid_payload'
                && $context['http_status'] === 503
                && isset($context['duration_ms'])
                && ! array_key_exists('response_body', $context),
        ));
    }
}
