<?php

namespace Tests\Feature;

use App\Models\ListingImportParser;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\PriceListPublication;
use App\Models\SellerStore;
use App\Models\User;
use App\Services\PriceLists\PriceListQuotaService;
use App\Services\PriceLists\PriceListPublishingService;
use Carbon\CarbonImmutable;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PriceListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['price_lists.enabled' => true, 'price_lists.quota_limit' => 3, 'price_lists.quota_window_hours' => 24]);
        $this->seed(CatalogSeeder::class);
    }

    public function test_public_feed_shows_recent_published_lists_and_not_hidden_or_stale_lists(): void
    {
        $seller = User::factory()->create();
        $store = $this->storeFor($seller);
        $fresh = $this->listFor($seller, $store, 'لیست تازه آیفون');
        $stale = $this->listFor($seller, $store, 'لیست قدیمی آیفون', CarbonImmutable::now('UTC')->subHours(25));
        $hidden = $this->listFor($seller, $store, 'لیست پنهان آیفون', status: 'hidden');

        $this->get(route('price-lists.index'))
            ->assertOk()->assertSee('لیست قیمت')->assertSee(route('price-lists.index'))
            ->assertSee($fresh->title)->assertDontSee($stale->title)->assertDontSee($hidden->title);
        $this->get(route('price-lists.show', $fresh))->assertOk()->assertSee('مشاهده فروشگاه');
        $this->get(route('price-lists.show', $hidden))->assertNotFound();
    }

    public function test_public_feed_uses_id_as_a_stable_tie_breaker_for_equal_publication_times(): void
    {
        $seller = User::factory()->create();
        $store = $this->storeFor($seller);
        $publishedAt = CarbonImmutable::now('UTC')->startOfSecond();
        $first = $this->listFor($seller, $store, 'لیست هم‌زمان اول', $publishedAt);
        $second = $this->listFor($seller, $store, 'لیست هم‌زمان دوم', $publishedAt);

        $response = $this->get(route('price-lists.index'));
        $ids = $response->viewData('lists')->getCollection()->pluck('id')->all();

        $response->assertOk();
        $this->assertSame([$second->id, $first->id], array_slice($ids, 0, 2));
    }

    public function test_public_feed_uses_the_shared_manual_and_current_location_picker(): void
    {
        $response = $this->get(route('price-lists.index', ['q' => 'آیفون']));
        $html = $response->getContent();
        $searchPosition = strpos($html, 'price-list-search');
        $feedLabelPosition = strpos($html, 'نمای پیام‌های فروشگاه‌ها');

        $response->assertOk()
            ->assertSee('لیست قیمت')
            ->assertSee('openLocationPicker')
            ->assertSee('انتخاب موقعیت')
            ->assertSee('استفاده از موقعیت فعلی')
            ->assertSee('آیفون');
        $this->assertStringNotContainsString('قیمت‌ها و موجودی‌های تازهٔ فروشگاه‌ها', $html);
        $this->assertNotFalse($searchPosition);
        $this->assertNotFalse($feedLabelPosition);
        $this->assertLessThan($feedLabelPosition, $searchPosition);
    }

    public function test_shared_catalog_suggestions_rank_models_from_visible_price_lists(): void
    {
        $seller = User::factory()->create();
        $store = $this->storeFor($seller);
        $list = $this->listFor($seller, $store, 'لیست کاتالوگ');
        $model = $list->items()->firstOrFail()->phoneModel;
        $term = $model->name_fa ?: $model->name;

        $this->getJson(route('listings.search.suggestions', ['target' => 'price-lists', 'q' => $term]))
            ->assertOk()
            ->assertJsonPath('models.0.id', $model->id)
            ->assertJsonPath('models.0.type', 'model');

        $this->get(route('price-lists.index', ['q' => $term, 'phone_model_id' => $model->id]))
            ->assertOk()->assertSee($list->title);
    }

    public function test_seller_analyzes_with_the_store_parser_and_publishes_structured_rows_without_creating_listings(): void
    {
        $seller = User::factory()->create();
        $store = $this->storeFor($seller);
        $response = $this->actingAs($seller)->post(route('seller.price-lists.analyze'), [
            'store_id' => $store->id,
            'title' => 'لیست قیمت امروز',
            'text' => "13PM 256GB\n💰48 میلیون تومان",
        ]);
        $response->assertRedirect();
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertArrayHasKey('preview', $query);
        $preview = session('price_lists.preview.'.$query['preview']);
        $this->assertIsArray($preview);
        $this->assertCount(1, $preview['items']);
        $row = $preview['items'][0];
        $this->assertNotEmpty($row['phone_model_id']);

        $published = $this->post(route('seller.price-lists.publish'), [
            'preview_token' => $query['preview'],
            'request_key' => $preview['request_key'],
            'title' => $preview['title'],
            'rows' => [0 => [
                'enabled' => '1', 'model_id' => $row['phone_model_id'], 'color' => 'طلایی',
                'storage' => '256GB', 'condition' => 'used', 'price_toman' => 48000000,
                'price_confirmed' => '1', 'availability' => 'available',
            ]],
        ]);

        $list = PriceList::query()->with('items')->firstOrFail();
        $published->assertRedirect(route('price-lists.show', $list));
        $this->assertSame($seller->id, $list->seller_id);
        $this->assertSame($store->city_id, $list->city_id);
        $this->assertSame(48000000, $list->items->first()->price_toman);
        $this->assertSame('256GB', $list->items->first()->storage);
        $this->assertDatabaseCount('listings', 0);
        $this->assertDatabaseCount('price_list_publications', 1);
    }

    public function test_quota_is_based_on_rolling_utc_publication_events_and_hiding_does_not_restore_it(): void
    {
        $seller = User::factory()->create();
        $store = $this->storeFor($seller);
        $list = $this->listFor($seller, $store, 'لیست برای سهمیه');
        foreach (range(1, 3) as $index) {
            PriceListPublication::query()->create([
                'seller_id' => $seller->id,
                'price_list_id' => $list->id,
                'request_key' => hash('sha256', 'quota-'.$index),
                'published_at' => CarbonImmutable::now('UTC')->subHours(3 - $index),
            ]);
        }
        $this->actingAs($seller)->patch(route('seller.price-lists.hide', $list))->assertRedirect();

        $quota = app(PriceListQuotaService::class)->snapshot($seller);
        $this->assertSame(3, $quota['used']);
        $this->assertSame(0, $quota['remaining']);
        $model = \App\Models\PhoneModel::query()->where('is_active', true)->firstOrFail();
        try {
            app(PriceListPublishingService::class)->publish($seller, $store, 'انتشار چهارم', 'متن متفاوت', [[
                'phone_model_id' => $model->id, 'brand_id' => $model->brand_id,
                'model_name' => $model->name, 'brand_name' => $model->brand?->name,
                'price_toman' => 10000000, 'currency' => 'toman', 'price_unit_confirmed' => true,
                'sort_order' => 0,
            ]], hash('sha256', 'fourth'));
            $this->fail('The fourth publication should exceed the rolling limit.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quota', $exception->errors());
        }

        $old = PriceListPublication::query()->firstOrFail();
        $old->update(['published_at' => CarbonImmutable::now('UTC')->subHours(25)]);
        $this->assertSame(1, app(PriceListQuotaService::class)->snapshot($seller)['remaining']);
    }

    public function test_regular_user_cannot_open_seller_publication_page_and_feature_flag_hides_public_page(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('seller.price-lists.create'))->assertForbidden();
        config(['price_lists.enabled' => false]);
        $this->get(route('price-lists.index'))->assertNotFound();
    }

    public function test_store_level_price_list_permission_controls_seller_access_and_menu(): void
    {
        $seller = User::factory()->create();
        $store = $this->storeFor($seller);
        $store->update(['price_list_publishing_enabled' => false]);

        $this->actingAs($seller)->get(route('seller.price-lists.create'))->assertForbidden();

        $store->update(['price_list_publishing_enabled' => true]);
        $seller->refresh();
        $this->actingAs($seller)->get(route('seller.price-lists.create'))
            ->assertOk()
            ->assertSee('انتشار لیست قیمت')
            ->assertSee('data-price-list-open')
            ->assertSee('price-list-publisher-modal')
            ->assertSee('data-price-list-text')
            ->assertSee('data-price-list-close');
    }

    public function test_seller_can_add_a_manual_catalog_row_to_the_parsed_preview(): void
    {
        $seller = User::factory()->create();
        $store = $this->storeFor($seller);
        $model = \App\Models\PhoneModel::query()->where('is_active', true)->firstOrFail();
        $analyzed = $this->actingAs($seller)->post(route('seller.price-lists.analyze'), [
            'store_id' => $store->id, 'title' => 'لیست با ردیف دستی', 'text' => "13PM 256GB\n💰48 میلیون تومان",
        ]);
        $analyzed->assertRedirect();
        parse_str((string) parse_url($analyzed->headers->get('Location'), PHP_URL_QUERY), $query);
        $preview = session('price_lists.preview.'.$query['preview']);
        $response = $this->post(route('seller.price-lists.publish'), [
            'preview_token' => $query['preview'], 'request_key' => $preview['request_key'], 'title' => $preview['title'],
            'rows' => [
                0 => ['enabled' => '0', 'model_id' => $preview['items'][0]['phone_model_id']],
                1 => ['manual' => '1', 'enabled' => '1', 'model_id' => $model->id, 'color' => 'آبی', 'storage' => '128GB', 'condition' => 'new', 'price_toman' => 15000000, 'price_confirmed' => '1'],
            ],
        ]);

        $response->assertRedirect();
        $this->assertDatabaseCount('price_list_items', 1);
        $this->assertDatabaseHas('price_list_items', ['phone_model_id' => $model->id, 'storage' => '128GB', 'price_toman' => 15000000]);
    }

    public function test_report_is_recorded_once_and_admin_can_hide_a_reported_list(): void
    {
        $seller = User::factory()->create();
        $store = $this->storeFor($seller);
        $list = $this->listFor($seller, $store, 'لیست گزارش‌شده');
        $reporter = User::factory()->create();
        $this->actingAs($reporter)->post(route('price-lists.reports.store', $list), ['reason' => 'incorrect_price'])->assertRedirect();
        $this->post(route('price-lists.reports.store', $list), ['reason' => 'stale'])->assertRedirect();
        $this->assertDatabaseCount('price_list_reports', 1);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->patch(route('admin.price-lists.visibility.update', $list), ['action' => 'hide'])->assertRedirect();
        $this->assertSame('hidden', $list->fresh()->status);
    }

    public function test_admin_price_list_test_uses_the_store_parser_without_publishing_or_persisting_a_list(): void
    {
        $seller = User::factory()->create();
        $store = $this->storeFor($seller);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.price-lists.test.create'))
            ->assertOk()->assertSee('تست انتشار لیست قیمت')->assertSee($store->name);

        $this->post(route('admin.price-lists.test.analyze'), [
            'store_id' => $store->id,
            'title' => 'آزمون امروز',
            'text' => "13PM 256GB\n💰48 میلیون تومان",
        ])->assertOk()
            ->assertSee('نتیجهٔ تحلیل')
            ->assertSee('آزمایشی و ذخیره‌نشده')
            ->assertSee('13 Pro Max')
            ->assertSee('48,000,000');

        $this->assertDatabaseCount('price_lists', 0);
        $this->assertDatabaseCount('price_list_items', 0);
    }

    public function test_non_admin_cannot_use_admin_price_list_test(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.price-lists.test.create'))
            ->assertForbidden();
    }

    public function test_technical_admin_with_listing_import_permission_can_open_price_list_test(): void
    {
        app(\App\Services\SystemOptions::class)->set('admin_permissions_technical', json_encode(['listing-imports']), 'json');
        $technicalAdmin = User::factory()->create(['role' => 'user', 'department_role' => 'technical']);

        $this->actingAs($technicalAdmin)->get(route('admin.price-lists.test.create'))
            ->assertOk()->assertSee('تست انتشار لیست قیمت');
    }

    private function storeFor(User $seller): SellerStore
    {
        $parser = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();

        return SellerStore::query()->create([
            'user_id' => $seller->id,
            'slug' => 'price-list-'.$seller->id,
            'name' => 'فروشگاه آزمایشی',
            'is_enabled' => true,
            'can_post_listings' => true,
            'price_list_publishing_enabled' => true,
            'approval_status' => 'approved',
            'listing_import_parser_id' => $parser->id,
        ]);
    }

    private function listFor(User $seller, SellerStore $store, string $title, mixed $publishedAt = null, string $status = 'published'): PriceList
    {
        $list = PriceList::query()->create([
            'seller_id' => $seller->id,
            'store_id' => $store->id,
            'city_id' => $store->city_id,
            'title' => $title,
            'original_text' => 'sample source',
            'content_hash' => hash('sha256', $title),
            'status' => $status,
            'published_at' => $publishedAt ?? CarbonImmutable::now('UTC'),
        ]);
        $model = \App\Models\PhoneModel::query()->where('is_active', true)->first();
        if ($model) {
            PriceListItem::query()->create([
                'price_list_id' => $list->id,
                'phone_model_id' => $model->id,
                'brand_id' => $model->brand_id,
                'model_name' => $model->name_en ?: $model->name,
                'price_toman' => 10000000,
                'currency' => 'toman',
            ]);
        }

        return $list;
    }
}
