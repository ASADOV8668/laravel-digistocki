<?php

namespace Tests\Feature;

use App\Jobs\BuildListingImportPreview;
use App\Models\Attribute;
use App\Models\Listing;
use App\Models\ListingImportFeedback;
use App\Models\ListingImportParser;
use App\Models\ListingImportRun;
use App\Models\ListingImportTerm;
use App\Models\ModelAttribute;
use App\Models\PhoneModel;
use App\Models\SellerStore;
use App\Models\TelegramPriceMessage;
use App\Models\User;
use App\Services\DefaultListingImage;
use App\Services\ListingImport\ImportEvidenceAnalyzer;
use App\Services\ListingImport\ImportTextNormalizer;
use App\Services\ListingImport\ListingImportParserRegistry;
use App\Services\ListingImport\Parsers\PatternParser;
use Carbon\Carbon;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ListingImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_normalizer_handles_arabic_letters_digits_whitespace_and_preserves_emoji(): void
    {
        $normalized = app(ImportTextNormalizer::class)->normalize("آيفون ۱۳\u{200D}پرو  مکس كـي 🟦\r\n\r\n");

        $this->assertSame("آیفون 13\u{200C}پرو مکس کی 🟦", $normalized);
    }

    public function test_evidence_analyzer_marks_conflicting_claims_for_manual_review(): void
    {
        $rows = app(ImportEvidenceAnalyzer::class)->analyze([[
            'raw' => 'iPhone 13 Pro 256GB battery 105 بدون رجیستر با کد بدون تعمیر تعمیر شده',
            'model_name' => 'iPhone 13 Pro', 'phone_model_id' => 13, 'price' => 0,
            'attributes' => [], 'issues' => [],
        ]]);

        $row = $rows[0];
        $this->assertSame('manual', $row['field_evidence']['battery_health']['level']);
        $this->assertSame('manual', $row['field_evidence']['registration_status']['level']);
        $this->assertSame('manual', $row['field_evidence']['repair_status']['level']);
        $this->assertSame('manual', $row['field_evidence']['price']['level']);
        $this->assertSame('conflicting', $row['field_evidence']['registration_status']['status']);
        $this->assertSame('conflicting', $row['field_evidence']['repair_status']['status']);
        $this->assertSame('conflicting', $row['field_evidence']['price']['status']);
        $this->assertCount(4, $row['issues']);
    }

    public function test_model_and_color_evidence_have_independent_review_statuses(): void
    {
        $rows = app(ImportEvidenceAnalyzer::class)->analyze([
            [
                'raw' => 'iPhone 13 Pro Gold', 'phone_model_id' => 13, 'model_name' => 'iPhone 13 Pro',
                'model_match_method' => 'catalog_name', 'model_candidates' => [], 'color' => 'Gold',
                'color_candidates_matched' => false, 'price' => 1000000, 'attributes' => [], 'issues' => [],
            ],
            [
                'raw' => 'iPhone 13 Pro Mx 🟡', 'phone_model_id' => 14, 'model_name' => 'iPhone 13 Pro Max',
                'model_match_method' => 'php_fuzzy_high_similarity', 'model_match_score' => 88,
                'model_candidates' => [], 'color' => 'Gold', 'color_candidates_matched' => true,
                'price' => 1000000, 'attributes' => [], 'issues' => [],
            ],
            [
                'raw' => 'iPhone 13 Pro?', 'phone_model_id' => null, 'model_name' => null,
                'model_candidates' => [['phone_model_id' => 13]], 'color' => null,
                'color_candidates_matched' => false, 'price' => null, 'attributes' => [], 'issues' => [],
            ],
        ]);

        $this->assertSame('confirmed', $rows[0]['field_evidence']['model']['status']);
        $this->assertSame('confirmed', $rows[0]['field_evidence']['color']['status']);
        $this->assertSame('suggested', $rows[1]['field_evidence']['model']['status']);
        $this->assertSame('suggested', $rows[1]['field_evidence']['color']['status']);
        $this->assertSame('ambiguous', $rows[2]['field_evidence']['model']['status']);
        $this->assertSame('missing', $rows[2]['field_evidence']['color']['status']);
    }

    public function test_iphone_market_abbreviation_does_not_match_the_base_model_by_substring(): void
    {
        $this->seed(CatalogSeeder::class);
        $parser = app(ListingImportParserRegistry::class)->make(
            ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail()
        );

        $rows = $parser->parse("13PM 256GB\n💰48 میلیون تومان")['items'];

        $this->assertCount(1, $rows, json_encode($rows, JSON_UNESCAPED_UNICODE));
        $this->assertSame('iPhone 13 Pro Max', $rows[0]['model_name'], json_encode($rows[0], JSON_UNESCAPED_UNICODE));
    }

    public function test_smart_mode_corrects_a_high_similarity_variant_typo_without_collapsing_pro_max(): void
    {
        $this->seed(CatalogSeeder::class);
        config(['listing_import.smart_mode' => true]);
        $parser = app(ListingImportParserRegistry::class)->make(
            ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail()
        );

        $rows = $parser->parse("iPhone 13 Pro Mx 256GB\n💰48 میلیون تومان")['items'];

        $this->assertCount(1, $rows, json_encode($rows, JSON_UNESCAPED_UNICODE));
        $this->assertNull($rows[0]['phone_model_id'], json_encode($rows[0], JSON_UNESCAPED_UNICODE));
        $this->assertSame('iPhone 13 Pro Max', $rows[0]['model_candidates'][0]['name']);
        $this->assertContains('مدل دقیق قطعی نیست؛ پیشنهادهای نزدیک را بررسی کنید یا مدل را دستی انتخاب کنید.', $rows[0]['issues']);
    }

    public function test_long_import_preview_is_queued_and_returns_a_processing_page(): void
    {
        $this->seed(CatalogSeeder::class);
        config(['queue.default' => 'database', 'listing_import.async_threshold_bytes' => 80]);
        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $seller = User::factory()->create();
        $parser = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();
        SellerStore::create([
            'user_id' => $seller->id, 'slug' => 'async-preview-'.$seller->id,
            'name' => 'فروشگاه آزمایشی', 'is_active' => true, 'approval_status' => 'approved',
            'listing_import_parser_id' => $parser->id,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.listing-imports.test.preview', ['seller' => $seller->id]), [
            'text' => str_repeat("iPhone 13 Pro 256GB\n💰48 میلیون تومان\n", 8),
        ]);

        $response->assertStatus(202)->assertViewIs('listings.import-processing');
        $run = ListingImportRun::query()->where('seller_id', $seller->id)->latest('id')->firstOrFail();
        $this->assertSame('queued', $run->status);
        Queue::assertPushed(BuildListingImportPreview::class, fn (BuildListingImportPreview $job): bool => $job->runId === $run->id);
        (new BuildListingImportPreview($run->id))->handle(app(ListingImportParserRegistry::class));
        $run->refresh();
        $this->assertSame('ready', $run->status);
        $status = $this->get(route('listings.import.processing-status', $run));
        $status->assertOk()->assertJsonPath('status', 'ready')->assertJsonStructure(['redirect_url']);
        $this->assertSame('previewed', $run->fresh()->status);
    }

    public function test_labelled_samples_measure_unified_parser_model_and_price_exact_matches(): void
    {
        $this->seed(CatalogSeeder::class);
        $parserModel = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();
        $parser = app(ListingImportParserRegistry::class)->make($parserModel);
        $cases = file(base_path('tests/fixtures/listing-import-labeled.jsonl'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $modelCorrect = $priceCorrect = 0;
        foreach ($cases as $line) {
            $case = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            $row = $parser->parse($case['text'])['items'][0] ?? [];
            $modelCorrect += (int) (($row['model_name'] ?? null) === $case['expected_model']);
            $priceCorrect += (int) (($row['price'] ?? null) === $case['expected_price']);
        }

        $this->assertCount(6, $cases);
        $this->assertSame(6, $modelCorrect, 'Labeled model accuracy regressed.');
        $this->assertSame(6, $priceCorrect, 'Labeled price accuracy regressed.');
    }

    public function test_admin_approved_model_alias_is_used_and_explained_in_preview_data(): void
    {
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $model = PhoneModel::query()->where('name_en', 'iPhone 13 Pro Max')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.listing-imports.model-aliases.store'), [
            'alias' => '۱۳PM', 'phone_model_id' => $model->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('admin.listing-imports.model-aliases.index'))->assertOk()->assertSee('13PM')->assertSee('iPhone 13 Pro Max');

        $parser = app(ListingImportParserRegistry::class)->make(
            ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail()
        );
        $rows = $parser->parse("iPhone 13PM 256GB\n💰48 میلیون تومان")['items'];

        $this->assertSame($model->id, $rows[0]['phone_model_id']);
        $this->assertSame('approved_alias', $rows[0]['model_match_method']);
    }

    public function test_admin_can_approve_seller_model_correction_as_alias(): void
    {
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $seller = User::factory()->create();
        $model = PhoneModel::query()->where('name_en', 'iPhone 13 Pro Max')->firstOrFail();
        $feedback = ListingImportFeedback::query()->create([
            'seller_id' => $seller->id, 'actor_id' => $seller->id, 'phone_model_id' => $model->id,
            'field_key' => 'model', 'source_phrase' => '13PMX', 'status' => 'pending',
        ]);

        $this->actingAs($admin)->post(route('admin.listing-imports.model-aliases.feedback.approve', $feedback))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('listing_import_model_aliases', [
            'normalized_alias' => '13pmx', 'phone_model_id' => $model->id, 'approved_by' => $admin->id, 'is_active' => true,
        ]);
        $this->assertDatabaseHas('listing_import_feedback', ['id' => $feedback->id, 'status' => 'approved']);
    }

    public function test_admin_can_skip_a_row_and_save_a_manually_colored_row_without_a_catalog_image(): void
    {
        Storage::fake('public');
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $seller = User::factory()->create();
        $parser = ListingImportParser::where('key', 'unified_price_list')->firstOrFail();
        SellerStore::create([
            'user_id' => $seller->id, 'slug' => 'manual-color-'.$seller->id,
            'name' => 'فروشگاه آزمایشی', 'is_active' => true, 'approval_status' => 'approved',
            'listing_import_parser_id' => $parser->id,
        ]);
        $preview = $this->actingAs($admin)->post(route('admin.listing-imports.test.preview', ['seller' => $seller->id]), [
            'text' => "💙13Pro 256g CH 92Bt\n💰165/000m\n💙13Pro 128g CH 92Bt\n💰160/000m",
        ])->assertOk();
        $this->assertDatabaseHas('listing_import_runs', [
            'token' => $preview->viewData('token'), 'seller_id' => $seller->id,
            'status' => 'previewed', 'detected_count' => 2,
        ]);
        $colorId = Attribute::where('slug', 'color')->value('id');
        $this->post(route('admin.listing-imports.test.store', ['seller' => $seller->id]), [
            'token' => $preview->viewData('token'),
            'listing_date' => $preview->viewData('listingDate'),
            'rows' => [
                ['action' => 'skip'],
                ['action' => 'new', 'attributes' => [$colorId => 'آبی']],
            ],
        ])->assertRedirect(route('admin.listings.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('listings', 1);
        $this->assertDatabaseHas('listing_attribute_values', ['attribute_id' => $colorId, 'value_string' => 'آبی']);
        $this->assertDatabaseCount('listing_images', 0);
        $this->assertDatabaseHas('listing_import_runs', [
            'token' => $preview->viewData('token'), 'status' => 'completed', 'created_count' => 1,
        ]);
        $this->get(route('admin.listing-imports.history.index'))
            ->assertOk()->assertSee('سابقهٔ ایمپورت آگهی')->assertSee('ثبت جدید: 1');
        $historyMigration = require database_path('migrations/2026_12_29_000100_create_listing_import_runs_table.php');
        try {
            $historyMigration->down();
            $this->fail('Rollback must preserve existing import history.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Archive it before rolling back', $exception->getMessage());
        }
        $this->assertDatabaseCount('listing_import_runs', 1);
        $run = ListingImportRun::query()->where('token', $preview->viewData('token'))->firstOrFail();
        $createdListingId = $run->created_listing_snapshots[0]['listing_id'];
        $this->post(route('admin.listing-imports.history.rollback', $run))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSoftDeleted('listings', ['id' => $createdListingId]);
        $this->assertDatabaseHas('listing_import_runs', ['id' => $run->id, 'status' => 'rolled_back']);
    }

    public function test_import_preview_shows_canonical_color_value_instead_of_persian_display_label(): void
    {
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $seller = User::factory()->create();
        $parser = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();
        $color = Attribute::query()->where('slug', 'color')->firstOrFail();
        $color->update([
            'options' => array_values(array_unique([...$color->options, 'Space Black'])),
            'option_labels' => ['Space Black' => 'مشکی فضایی'],
        ]);
        SellerStore::create([
            'user_id' => $seller->id, 'slug' => 'canonical-color-preview-'.$seller->id,
            'name' => 'فروشگاه آزمایشی', 'is_active' => true, 'approval_status' => 'approved',
            'listing_import_parser_id' => $parser->id,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.listing-imports.test.preview', ['seller' => $seller->id]), [
            'text' => "iPhone 13 128GB Space Black\n💰165000000 تومان",
        ])->assertOk();

        $response->assertSee("attribute.slug === 'color' ? option : (attribute.option_labels?.[option] || option)", false);
        $this->assertSame('مشکی فضایی', $color->fresh()->optionLabel('Space Black'));
    }

    public function test_preview_hides_price_unit_field_and_does_not_warn_for_a_recognized_amount(): void
    {
        Storage::fake('public');
        $this->seed(CatalogSeeder::class);
        config(['listing_import.smart_mode' => false]);
        $admin = User::factory()->create(['role' => 'admin']);
        $seller = User::factory()->create();
        $parser = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();
        SellerStore::create([
            'user_id' => $seller->id, 'slug' => 'ambiguous-price-'.$seller->id,
            'name' => 'فروشگاه آزمایشی', 'is_active' => true, 'approval_status' => 'approved',
            'can_post_listings' => true, 'listing_import_parser_id' => $parser->id,
        ]);

        $preview = $this->actingAs($admin)->post(route('admin.listing-imports.test.preview', ['seller' => $seller->id]), [
            'text' => "iPhone 13 Pro 128GB\n💰68500",
        ])->assertOk();
        $row = $preview->viewData('rows')[0];
        $this->assertEmpty($row['price_unit_confirmation_required'] ?? false);
        $this->assertSame(68500000, $row['price']);
        $preview->assertDontSee('واحد مبلغ این ردیف مشخص نیست')
            ->assertDontSee('واحد قیمت صریح نیست')
            ->assertDontSee('واحد قیمت روشن نیست')
            ->assertDontSee('price_unit_choice')
            ->assertDontSee('price_unit_confirmed');
        $this->assertSame('confirmed', $row['field_evidence']['price']['status']);
        $this->assertStringNotContainsString('قیمت', implode(' ', $row['issues']));

        $media = $seller->addMedia(UploadedFile::fake()->create('iphone.jpg', 100, 'image/jpeg'))
            ->toMediaCollection('listing-images', 'public');
        $this->post(route('admin.listing-imports.test.store', ['seller' => $seller->id]), [
            'token' => $preview->viewData('token'),
            'listing_date' => $preview->viewData('listingDate'),
            'rows' => [['enabled' => 1, 'action' => 'new', 'price' => '68500000', 'price_on_request' => 0]],
            'media_ids' => [$media->id],
        ])->assertRedirect(route('admin.listings.index'));
        $this->assertDatabaseHas('listings', ['user_id' => $seller->id, 'price' => 68500000]);
    }

    public function test_unpriced_rows_can_be_skipped_or_created_as_contact_price(): void
    {
        Storage::fake('public');
        $this->seed(CatalogSeeder::class);
        $user = User::factory()->create(['can_post_listings' => true]);
        $parser = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();
        SellerStore::create([
            'user_id' => $user->id, 'slug' => 'unpriced-'.$user->id, 'name' => 'فروشگاه آزمایشی',
            'is_active' => true, 'approval_status' => 'approved', 'listing_import_parser_id' => $parser->id,
        ]);

        $preview = $this->actingAs($user)->post(route('listings.import.preview'), [
            'text' => "iPhone 15 Pro 256g\niPhone 14 Pro 128g",
            'listing_date' => '2026-11-17',
        ])->assertOk()->assertSee('رد کردن')->assertSee('ثبت آگهی جدید')->assertSee('تماس بگیرید');
        $rows = $preview->viewData('rows');
        $this->assertCount(2, $rows);
        $this->assertTrue($rows[0]['supported']);
        $this->assertTrue($rows[0]['price_on_request']);

        $this->post(route('listings.import.store'), [
            'token' => $preview->viewData('token'), 'listing_date' => '2026-11-17',
            'rows' => [
                ['enabled' => 1, 'action' => 'skip'],
                ['enabled' => 1, 'action' => 'new', 'price_on_request' => 1],
            ],
            'uploads' => [1 => UploadedFile::fake()->create('phone.webp', 100, 'image/webp')],
        ])->assertRedirect();
        $this->assertDatabaseCount('listings', 1);
        $this->assertDatabaseHas('listings', ['user_id' => $user->id, 'price' => null, 'price_on_request' => true]);
    }

    public function test_legacy_import_templates_are_removed_and_store_assignments_are_preserved(): void
    {
        $this->assertDatabaseMissing('listing_import_parsers', ['key' => 'at_kala']);
        $this->assertDatabaseMissing('listing_import_parsers', ['key' => 'bamatel']);
        $this->assertDatabaseMissing('listing_import_parsers', ['key' => 'fratel']);
        $unified = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();
        $legacy = ListingImportParser::create([
            'key' => 'at_kala', 'title' => 'آت کالا', 'class_name' => $unified->class_name, 'is_active' => false,
        ]);
        $user = User::factory()->create();
        $store = SellerStore::create([
            'user_id' => $user->id, 'slug' => 'legacy_test', 'name' => 'Test',
            'approval_status' => 'approved', 'listing_import_parser_id' => $legacy->id,
        ]);
        $migration = require database_path('migrations/2026_12_23_000100_remove_legacy_listing_import_parsers.php');
        $migration->up();
        $this->assertDatabaseMissing('listing_import_parsers', ['id' => $legacy->id]);
        $this->assertSame($unified->id, $store->fresh()->listing_import_parser_id);
    }

    public function test_configured_registration_aliases_work_as_headers_and_item_details(): void
    {
        $this->seed(CatalogSeeder::class);
        $statusId = Attribute::query()->where('slug', 'registration_status')->value('id');
        ListingImportTerm::create([
            'emoji' => 'شرکتی', 'meaning' => 'رجیستر شرکتی',
            'attribute_id' => $statusId, 'attribute_value' => 'رجیستر شرکتی',
        ]);
        $parser = app(ListingImportParserRegistry::class)->make(
            ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail()
        );

        foreach ([
            "شرکتی\n15 Pro 256g ZAA\n💰225/000m\n16 Pro 256g ZAA\n💰230/000m",
            "15 Pro 256g ZAA شرکتی\n💰225/000m",
            "15 Pro 256g ZAA\nشرکتی\n💰225/000m",
        ] as $text) {
            $rows = $parser->parse($text)['items'];
            $this->assertNotEmpty($rows);
            foreach ($rows as $row) {
                $this->assertSame('رجیستر شرکتی', $row['attributes'][$statusId] ?? null);
                $this->assertTrue($row['registered']);
            }
        }

        $custom = new PatternParser('{model} | {price} | {registration}');
        $rows = $custom->parse("شرکتی\niPhone 15 Pro | 225000 | شرکتی")['items'];
        $this->assertCount(1, $rows);
        $this->assertSame('رجیستر شرکتی', $rows[0]['attributes'][$statusId] ?? null);
        $this->assertTrue($rows[0]['registered']);
        $headerOnly = new PatternParser('{model} | {price}');
        $rows = $headerOnly->parse("شرکتی\niPhone 15 Pro | 225000\niPhone 16 Pro | 230000")['items'];
        $this->assertCount(2, $rows);
        $this->assertSame('رجیستر شرکتی', $rows[1]['attributes'][$statusId] ?? null);
    }

    public function test_unified_parser_extracts_rows_and_removes_exact_duplicates(): void
    {
        $this->seed(CatalogSeeder::class);
        $parser = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();
        $text = "💙13Pro 256g CH 92Bt\n💰165/000m\n💙13Pro 256g CH 92Bt\n💰165/000m\n🖤13Pro 256g CH 95Bt\n💰165/000m";

        $unifiedParser = app(ListingImportParserRegistry::class)->make($parser);
        $result = $unifiedParser->parse($text);
        $explicitToman = $unifiedParser->parse("13Pro 256g CH 92Bt\n💰165000000 تومان");

        $this->assertCount(2, $result['items']);
        $this->assertSame('آبی', $result['items'][0]['color']);
        $this->assertSame(165000000, $result['items'][0]['price']);
        $this->assertSame(165000000, $explicitToman['items'][0]['price']);
        $this->assertSame(92, $result['items'][0]['attributes'][Attribute::query()->where('slug', 'battery_health')->value('id')]);
        $this->assertTrue($result['date_required']);
    }

    public function test_unified_parser_keeps_multiline_phone_details_in_one_linear_listing_row(): void
    {
        $this->seed(CatalogSeeder::class);
        $parser = app(ListingImportParserRegistry::class)->make(
            ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail()
        );

        $rows = $parser->parse("12 نرمال 128\n➖ دوسیم - CH/A\n🔠 باتری 70٪\n➖ سبز\n🟢 زدگی دارد")['items'];
        $row = $rows[0] ?? [];
        $attributes = $row['attributes'] ?? [];

        $this->assertCount(1, $rows, json_encode($rows, JSON_UNESCAPED_UNICODE));
        $this->assertSame('iPhone 12', $row['model_name'] ?? null);
        $this->assertSame('سبز', $row['color'] ?? null);
        $this->assertSame('CH/A', $row['part_number'] ?? null);
        $this->assertSame(128, $attributes[Attribute::query()->where('slug', 'storage')->value('id')] ?? null);
        $this->assertSame(70, $attributes[Attribute::query()->where('slug', 'battery_health')->value('id')] ?? null);
        $this->assertStringContainsString('زدگی دارد', $row['raw'] ?? '');
    }

    public function test_linear_listing_ignores_channel_hashtags_media_codes_and_promotional_footer_text(): void
    {
        $this->seed(CatalogSeeder::class);
        $parser = app(ListingImportParserRegistry::class)->make(
            ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail()
        );
        $text = <<<'TEXT'
🔠 ۱۴ پرومکس ۲۵۶
➖ دوسیم - CH
🔠 باطری ۷۷
➖طلایی
🔠 بدون توضیح - بدون ریجستر

قیمت :۲۳۵/۹۰۰
🔗 ➡️#14Promax
📹 ➡️ 9500
⭕️ استـِعلام قیـمَت و ثَبـتِ سِــفـارِش ⭕️
⭐️ موجودی کل ایفون استوکی ⭐️
🔹 اطلاعیه مهم قبل از ثبت سفارش
🔴 لطفاً پیش از ثبت سفارش، روی گزینه
«استعلام قیمت» در بالای پیام کلیک کنید
و از قیمت لحظه‌ای و به‌روز کالا مطلع شوید.
TEXT;

        $rows = $parser->parse($text)['items'];
        $row = $rows[0] ?? [];
        $attributes = $row['attributes'] ?? [];

        $this->assertCount(1, $rows, json_encode($rows, JSON_UNESCAPED_UNICODE));
        $this->assertSame('iPhone 14 Pro Max', $row['model_name'] ?? null);
        $this->assertSame(235900000, $row['price'] ?? null);
        $this->assertSame('CH', $row['part_number'] ?? null);
        $this->assertSame('طلایی', $row['color'] ?? null);
        $this->assertFalse($row['registered'] ?? true);
        $this->assertSame(256, $attributes[Attribute::where('slug', 'storage')->value('id')] ?? null);
        $this->assertSame(77, $attributes[Attribute::where('slug', 'battery_health')->value('id')] ?? null);
        $this->assertSame('دو سیم', $attributes[Attribute::where('slug', 'sim_type')->value('id')] ?? null);
        $this->assertStringNotContainsString('#14Promax', $row['raw'] ?? '');
        $this->assertStringNotContainsString('9500', $row['raw'] ?? '');
        $this->assertStringNotContainsString('استعلام قیمت', $row['raw'] ?? '');
    }

    public function test_no_activation_code_heading_maps_to_unregistered_until_next_heading(): void
    {
        $this->seed(CatalogSeeder::class);
        $parser = app(ListingImportParserRegistry::class)->make(ListingImportParser::where('key', 'unified_price_list')->firstOrFail());
        $statusId = Attribute::where('slug', 'registration_status')->value('id');

        $rows = $parser->parse("🔹 بدون کد فعال‌سازی\n📱15Promax 256g ZAA 🤍\n💰258/000m\n\nباکد\n📱16 128g CH 🖤\n💰195/000m")['items'];

        $this->assertSame([false, true], array_column($rows, 'registered'));
        $this->assertSame('بدون رجیستر', $rows[0]['attributes'][$statusId] ?? null);
    }

    public function test_active_unified_parser_inherits_registration_header_and_expands_multiple_colors(): void
    {
        $this->seed(CatalogSeeder::class);
        $parser = app(ListingImportParserRegistry::class)->make(ListingImportParser::where('key', 'unified_price_list')->firstOrFail());
        $registeredId = Attribute::where('slug', 'registered')->value('id');
        $registrationStatusId = Attribute::where('slug', 'registration_status')->value('id');
        $storageId = Attribute::where('slug', 'storage')->value('id');
        $colorId = Attribute::where('slug', 'color')->value('id');

        $rows = $parser->parse(<<<'TEXT'
ایفون استوک (((بدون کد )))
📱15Promax 256g ZAA (🤍🖤💙🩶)
💰258/000m
BATTERY 🔋: 88% ⬆️

📱15Promax 256g CH (🤍)
💰255/000m
BATTERY 🔋: 95%

📱15 Pro 256g ZAA (💙🩶🖤)
💰225/000m
BATTERY 🔋: 90%⬆️

📱16 128g ZAA (🖤)
💰198/000m
BATTERY 🔋:90%

📱16 128g CH (🖤)
💰195/000m
BATTERY 🔋:95%
TEXT
        )['items'];

        $this->assertCount(10, $rows);
        $this->assertSame(4, collect($rows)->where('model_name', 'iPhone 15 Pro Max')->where('part_number', 'ZAA')->count());
        $this->assertSame(['سفید', 'مشکی', 'آبی', 'خاکستری'], collect($rows)->take(4)->pluck('color')->all());
        $this->assertSame(['سفید', 'مشکی', 'آبی', 'خاکستری'], collect($rows)->take(4)->map(fn (array $row): mixed => $row['attributes'][$colorId] ?? null)->all());
        $this->assertSame([258000000, 258000000, 258000000, 258000000], collect($rows)->take(4)->pluck('price')->all());
        $this->assertSame([88, 88, 88, 88], collect($rows)->take(4)->map(fn (array $row): ?int => $row['attributes'][Attribute::where('slug', 'battery_health')->value('id')] ?? null)->all());
        $this->assertSame([256, 256, 256, 256], collect($rows)->take(4)->map(fn (array $row): mixed => $row['attributes'][$storageId] ?? null)->all());
        $this->assertSame(array_fill(0, 10, false), collect($rows)->pluck('registered')->all());
        $this->assertSame(array_fill(0, 10, 0), collect($rows)->map(fn (array $row): mixed => $row['attributes'][$registeredId] ?? null)->all());
        $this->assertSame(array_fill(0, 10, 'بدون رجیستر'), collect($rows)->map(fn (array $row): mixed => $row['attributes'][$registrationStatusId] ?? null)->all());

        $rows = $parser->parse("بدون کد\n15 Pro 256g ZAA 🤍\n💰225/000m\n\nباکد\n16 128g CH 🖤\n💰195/000m")['items'];
        $this->assertSame([false, true], array_column($rows, 'registered'));
    }

    public function test_unified_parser_accepts_compact_dash_inventory_and_keeps_unpriced_colors_in_preview(): void
    {
        $this->seed(CatalogSeeder::class);
        $parser = app(ListingImportParserRegistry::class)->make(ListingImportParser::where('key', 'unified_price_list')->firstOrFail());

        $rows = $parser->parse(<<<'TEXT'
🔻بدونه رجیستر
📲15promax--256zaa
💙214800
🖤214800
📲14pro--cha--256
💜156700
💙
TEXT
        )['items'];

        $this->assertCount(4, $rows);
        $this->assertSame('ZAA', $rows[0]['part_number']);
        $this->assertSame(214800000, $rows[0]['price']);
        $this->assertFalse($rows[0]['registered']);
        $this->assertSame('CHA', $rows[2]['part_number']);
        $this->assertNull($rows[3]['price']);
        $this->assertContains('قیمت از متن تشخیص داده نشد.', $rows[3]['issues']);
    }

    public function test_active_unified_import_preview_uses_catalog_color_for_sample_image(): void
    {
        Storage::fake('public');
        $this->seed(CatalogSeeder::class);
        $user = User::factory()->create(['can_post_listings' => true]);
        SellerStore::create(['user_id' => $user->id, 'slug' => 'import-black-image-'.$user->id, 'name' => 'فروشگاه رنگ', 'is_active' => true, 'approval_status' => 'approved']);
        $parser = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();
        $user->storefront()->update(['listing_import_parser_id' => $parser->id]);
        $model = PhoneModel::query()->where('name_en', 'iPhone 15 Pro Max')->firstOrFail();
        $gallery = app(DefaultListingImage::class);
        Storage::disk('public')->put($gallery->path($model->id, 'مشکی'), 'catalog-image');

        $response = $this->actingAs($user)->post(route('listings.import.preview'), [
            'text' => "ایفون استوک (((بدون کد)))\n📱15Promax 256g ZAA (🖤)\n💰258/000m\nBATTERY 🔋: 88%",
            'listing_date' => '2026-11-18',
        ])->assertOk();

        $row = $response->viewData('rows')[0];
        $colorId = Attribute::query()->where('slug', 'color')->value('id');
        $this->assertSame('مشکی', $row['attributes'][$colorId]);
        $this->assertSame(Storage::disk('public')->path($gallery->path($model->id, 'مشکی')), $row['default_image_source']);
    }

    public function test_unified_parser_expands_configured_color_emojis_and_inherits_no_code_status(): void
    {
        $this->seed(CatalogSeeder::class);
        $colorId = Attribute::query()->where('slug', 'color')->value('id');
        Attribute::query()->where('slug', 'registration_status')->update([
            'options' => ['رجیستر شده', 'رجیستر شرکتی', 'بدون رجیستر', 'مصوبه'],
        ]);
        ListingImportTerm::create(['emoji' => '🪷', 'meaning' => 'رنگ', 'attribute_id' => $colorId, 'attribute_value' => 'آبی']);
        ListingImportTerm::create(['emoji' => '🪻', 'meaning' => 'رنگ', 'attribute_id' => $colorId, 'attribute_value' => 'سفید']);
        $parser = app(ListingImportParserRegistry::class)->make(ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail());

        $rows = $parser->parse("بدون کد\n📱15Promax 256g ZAA (🪷🪻)\n💰258/000m")['items'];

        $this->assertCount(2, $rows);
        $this->assertSame(['آبی', 'سفید'], array_column($rows, 'color'));
        $this->assertSame([false, false], array_column($rows, 'registered'));
        $this->assertSame(['بدون رجیستر', 'بدون رجیستر'], array_map(fn (array $row): mixed => $row['attributes'][Attribute::query()->where('slug', 'registration_status')->value('id')] ?? null, $rows));

        $statusId = Attribute::query()->where('slug', 'registration_status')->value('id');
        foreach ([
            'رجیستر شده' => true,
            'رجیستر شرکتی' => true,
            'بدون رجیستر' => false,
            'مصوبه' => null,
        ] as $status => $registered) {
            $row = $parser->parse("{$status}\n15 Pro 256g ZAA\n💰225/000m")['items'][0];
            $this->assertSame($status, $row['attributes'][$statusId] ?? null);
            $this->assertSame($registered, $row['registered']);
        }
    }

    public function test_admin_assigns_an_import_parser_to_a_store_and_parser_menu_shows_sample(): void
    {
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $parser = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();

        $store = SellerStore::create(['user_id' => $user->id, 'slug' => 'parser_store_'.$user->id, 'name' => 'Test', 'approval_status' => 'approved', 'logo_path' => 'stores/test-logo.jpg']);
        $this->actingAs($admin)->put(route('admin.storefronts.update', $user), [
            'name' => 'Test', 'slug' => 'parser_store_'.$user->id,
            'approval_status' => 'approved', 'listing_approval_mode' => 'manual',
            'can_post_listings' => 1,
            'listing_import_parser_id' => $parser->id,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('seller_stores', ['id' => $store->id, 'listing_import_parser_id' => $parser->id]);
        $this->actingAs($admin)->get(route('admin.listing-imports.index', ['parser' => 'unified_price_list']))
            ->assertOk()
            ->assertSeeText('لیست قیمت یکپارچه')
            ->assertDontSee('parser=at_kala')
            ->assertDontSee('parser=fratel')
            ->assertDontSee('parser=bamatel');
    }

    public function test_unified_parser_keeps_price_and_does_not_confuse_battery_or_cycle(): void
    {
        $this->seed(CatalogSeeder::class);
        $unified = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();

        $registry = app(ListingImportParserRegistry::class);
        $fratelResult = $registry->make($unified)->parse("IPHONE STOCK\n‼️13 Pro 256 ZAA‼️\n🔋100% 🔵465.000(✅)\n🔋93% 🤍475.000(✅)");
        $bamatelResult = $registry->make($unified)->parse("📱17 pro max 256G\nzaa 100% Cycle : 62\n💵 499,900\nرجیستر ✅");

        $this->assertSame(465000000, $fratelResult['items'][0]['price']);
        $this->assertSame('آبی', $fratelResult['items'][0]['color']);
        $this->assertSame(499900000, $bamatelResult['items'][0]['price']);
        $this->assertSame(62, $bamatelResult['items'][0]['cycle']);
    }

    public function test_unified_pipe_inventory_with_written_colors_and_activation_aliases(): void
    {
        $this->seed(CatalogSeeder::class);
        $parser = app(ListingImportParserRegistry::class)->make(ListingImportParser::where('key', 'unified_price_list')->firstOrFail());
        $rows = $parser->parse(<<<'TEXT'
🍏 APPLE | موجودی سری 18
━━━━━━━━━━━━━━
🔹 بدون کد فعال‌سازی
📱 iPhone 18 Pro Max | 512GB | NOT | ZAA
🖤 Black — 460,599
🤍 Silver — 474,199
💙 Blue — 480,199
━━━━━━━━━━━━━━
📱 iPhone 18 Pro Max | 256GB | NOT |ZAA
🍷 Burgundy — 413,999
🖤 Black — 398,199
🤍 Silver — 396,999
💙 Blue — 412,299
━━━━━━━━━━━━━━
📱 iPhone 18 Pro Max | 256GB | NOT| CHA
🍷 Burgundy — 455,899
━━━━━━━━━━━━━━
📱 iPhone 18 Pro | 256GB | A | ZAA
🖤 Black — 373,199
🍷 Burgundy — 374,499
🏬 موجودی موبایل سعدی | شعبه آمل
📞 0900 230 2060
TEXT)['items'];

        $this->assertCount(10, $rows);
        $this->assertSame(array_merge(array_fill(0, 8, 'NotACT'), ['Active', 'Active']), array_column($rows, 'activation_status'));
        $this->assertSame([460599000, 474199000, 480199000, 413999000, 398199000, 396999000, 412299000, 455899000, 373199000, 374499000], array_column($rows, 'price'));
        $this->assertSame(['ZAA', 'ZAA', 'ZAA', 'ZAA', 'ZAA', 'ZAA', 'ZAA', 'CHA', 'ZAA', 'ZAA'], array_column($rows, 'part_number'));
        $this->assertSame(array_fill(0, 10, false), array_column($rows, 'registered'));
        $this->assertNotContains(null, array_column($rows, 'color'));
    }

    public function test_legacy_activation_attribute_is_selected_in_preview(): void
    {
        $this->seed(CatalogSeeder::class);
        $activation = Attribute::where('slug', 'activation_status')->firstOrFail();
        $activation->update(['slug' => null, 'name' => 'وضعیت(ACT/NOT)', 'options' => ['Active', 'NotACT']]);
        $admin = User::factory()->create(['role' => 'admin']);
        $seller = User::factory()->create();
        $parser = ListingImportParser::where('key', 'unified_price_list')->firstOrFail();
        SellerStore::create([
            'user_id' => $seller->id, 'slug' => 'legacy-activation-'.$seller->id,
            'name' => 'فروشگاه آزمایشی', 'approval_status' => 'approved',
            'listing_import_parser_id' => $parser->id,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.listing-imports.test.preview', ['seller' => $seller->id]), [
            'text' => "نات اکتیو\nبدون کد\n17 Normal 256 CH\n🤍White 💰 271000\n🖤Black 💰 274000\nActive\n💙Blue 💰 272000",
        ])->assertOk();
        $rows = $response->viewData('rows');
        $this->assertSame(['NotACT', 'NotACT', 'Active'], array_map(fn ($row) => $row['attributes'][$activation->id] ?? null, $rows));
        $this->assertSame(['Active', 'NotACT'], collect($rows[0]['attribute_definitions'])->firstWhere('id', $activation->id)['options']);
    }

    public function test_activation_heading_before_models_is_inherited_until_changed(): void
    {
        $this->seed(CatalogSeeder::class);
        $parser = app(ListingImportParserRegistry::class)->make(ListingImportParser::where('key', 'unified_price_list')->firstOrFail());
        $rows = $parser->parse(<<<'TEXT'
نات اکتیو
بدون کد
17 Normal 256 CH
🤍White 💰 271000
🖤Black 💰 274000
💜Lavender 💰 271000
💙Blue 💰 272000
💚Sage 💰 272000
16 Pro 128 CH
🖤Black 💰 200000
Active
15 Pro 256 ZAA
🤍White 💰 180000
TEXT)['items'];

        $this->assertSame(['NotACT', 'NotACT', 'NotACT', 'NotACT', 'NotACT', 'NotACT', 'Active'], array_column($rows, 'activation_status'));
        $this->assertSame([271000000, 274000000, 271000000, 272000000, 272000000, 200000000, 180000000], array_column($rows, 'price'));
        $this->assertFalse($rows[0]['registered']);
    }

    public function test_unified_inventory_inherits_battery_and_uses_editable_activation_terms(): void
    {
        $this->seed(CatalogSeeder::class);
        $activation = Attribute::where('slug', 'activation_status')->firstOrFail();
        ListingImportTerm::create([
            'emoji' => 'TESTOFF', 'meaning' => 'نات اکتیو',
            'attribute_id' => $activation->id, 'attribute_value' => 'نات اکتیو',
        ]);
        $parser = app(ListingImportParserRegistry::class)->make(ListingImportParser::where('key', 'unified_price_list')->firstOrFail());
        $rows = $parser->parse("📱 iPhone 18 Pro | 256GB | TESTOFF | ZAA\n🖤 Black — 460,599\n🤍 Silver — 474,199\nباتری 100\nسری M\n📞 0900 230 2060")['items'];
        $battery = Attribute::where('slug', 'battery_health')->value('id');
        $this->assertCount(2, $rows);
        $this->assertSame(['NotACT', 'NotACT'], array_column($rows, 'activation_status'));
        $this->assertSame([100, 100], array_map(fn ($row) => $row['attributes'][$battery] ?? null, $rows));
        $this->assertSame(['نات اکتیو', 'نات اکتیو'], array_map(fn ($row) => $row['attributes'][$activation->id] ?? null, $rows));
    }

    public function test_price_rows_inherit_model_storage_and_activation_from_their_group(): void
    {
        $this->seed(CatalogSeeder::class);
        $parser = app(ListingImportParserRegistry::class)->make(ListingImportParser::where('key', 'unified_price_list')->firstOrFail());
        $storage = Attribute::where('slug', 'storage')->value('id');
        $rows = $parser->parse(<<<'TEXT'
iPhone 18 Pro
────────────

📱 18 Pro | 1TB | ZAA
▫️ Not Active
🍒 632,000

📱 18 Pro | 512GB | ZAA
▫️ Not Active
🩵 481,500
🍒 481,000
🖤 475,500

▫️ Active
🍒 469,000
TEXT
        )['items'];

        $this->assertSame(array_fill(0, 5, 'iPhone 18 Pro'), array_column($rows, 'model_name'));
        $this->assertSame([1024, 512, 512, 512, 512], array_map(fn ($row) => $row['attributes'][$storage], $rows));
        $this->assertSame(array_fill(0, 5, 'ZAA'), array_column($rows, 'part_number'));
        $this->assertSame(['قرمز', 'آبی', 'قرمز', 'مشکی', 'قرمز'], array_column($rows, 'color'));
        $this->assertSame(['NotACT', 'NotACT', 'NotACT', 'NotACT', 'Active'], array_column($rows, 'activation_status'));
        $this->assertSame([632000000, 481500000, 481000000, 475500000, 469000000], array_column($rows, 'price'));

        $rows = $parser->parse("📱 18 Pro | 1TB | ZAA\n▫️ Active\n🍒 632,000\n512GB\n🖤 475,500\n📱 18 Pro Max | 256GB | CH\n▫️ Not Active\n🩵 520,000")['items'];
        $this->assertSame(['iPhone 18 Pro', 'iPhone 18 Pro', 'iPhone 18 Pro Max'], array_column($rows, 'model_name'));
        $this->assertSame(['Active', 'Active', 'NotACT'], array_column($rows, 'activation_status'));
        $this->assertSame([1024, 512, 256], array_map(fn ($row) => $row['attributes'][$storage], $rows));
        $this->assertSame(['ZAA', 'ZAA', 'CH'], array_column($rows, 'part_number'));

        $rows = $parser->parse("iPhone 18 Pro 512GB ZAA\n▫️ Not Active\n🍒 481,000\n🩵 481,500\n▫️ Active\n🖤 469,000")['items'];
        $this->assertSame([512, 512, 512], array_map(fn ($row) => $row['attributes'][$storage], $rows));
        $this->assertSame(['NotACT', 'NotACT', 'Active'], array_column($rows, 'activation_status'));

        $rows = $parser->parse("iPhone 18 Pro\n512GB | ZAA\n▫️ Not Active\n🍒 481,000\n🩵 481,500")['items'];
        $this->assertSame([512, 512], array_map(fn ($row) => $row['attributes'][$storage], $rows));
        $this->assertSame(['ZAA', 'ZAA'], array_column($rows, 'part_number'));
    }

    public function test_import_page_is_not_available_without_an_assigned_parser(): void
    {
        $this->seed(CatalogSeeder::class);
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('listings.import.create'))->assertForbidden();
    }

    public function test_admin_terms_prefill_catalog_options_for_complete_words_in_the_import_preview(): void
    {
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $activation = Attribute::query()->where('slug', 'activation_status')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.listing-imports.terms.bulk.store'), [
            'bulk_mode' => 'terms', 'bulk_lines' => "nat=فعال نشده\nact=اکتیو\nنات‌اکتیو=نات اکتیو",
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.listing-imports.terms.index'));
        $this->assertDatabaseHas('listing_import_terms', [
            'source_hash' => ListingImportTerm::sourceHash('nat'), 'attribute_id' => $activation->id, 'attribute_value' => 'نات اکتیو',
        ]);

        $longSource = str_repeat('🟥📱', 40);
        $this->actingAs($admin)->post(route('admin.listing-imports.terms.store'), [
            'emoji' => $longSource, 'meaning' => 'نشانه ترکیبی',
        ])->assertSessionHasNoErrors();
        $this->assertSame($longSource, ListingImportTerm::query()->latest('id')->firstOrFail()->emoji);
        $this->get(route('admin.listing-imports.terms.index'))->assertOk()
            ->assertSeeText('وضعیت فعال‌سازی')->assertSeeText('نات اکتیو')->assertSeeText('لیست کلمه‌ای (فارسی و انگلیسی)');

        $parser = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();
        $user = User::factory()->create();
        SellerStore::create(['user_id' => $user->id, 'slug' => 'activation-import-'.$user->id, 'name' => 'Test', 'approval_status' => 'approved', 'listing_import_parser_id' => $parser->id]);
        $response = $this->actingAs($user)->post(route('listings.import.preview'), [
            'text' => "۱۴۰۵/۰۹/۰۵\n🟥iphone 18 promax 256GB CH NAT\n💰165/000m\n🟥iphone 18 promax 256GB CH native\n💰165/000m\n🟥iphone 18 promax 256GB CH نات اكتیو\n💰166/000m",
        ])->assertOk()->assertSee('۱۴۰۵/۰۹/۰۵');

        $rows = $response->viewData('rows');
        $this->assertCount(3, $rows);
        $this->assertTrue($rows[0]['supported']);
        $this->assertSame('iPhone 18 Pro Max', $rows[0]['model_name']);
        $this->assertSame('نات اکتیو', $rows[0]['attributes'][$activation->id]);
        $this->assertArrayNotHasKey($activation->id, $rows[1]['attributes']);
        $this->assertSame('نات اکتیو', $rows[2]['attributes'][$activation->id]);
    }

    public function test_bulk_color_terms_use_model_options_and_leave_ambiguous_colors_unselected(): void
    {
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $route = route('admin.listing-imports.terms.bulk.store');
        $this->actingAs($admin)->post($route, ['bulk_mode' => 'colors', 'bulk_lines' => "🟡=Yellow\n🟡=Gold\n🟡=yellow\ngld=Gold"])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.listing-imports.terms.index'));
        $term = ListingImportTerm::query()->where('emoji', '🟡')->sole();
        $this->assertSame(['Yellow', 'Gold'], $term->color_candidates);
        $this->post($route, ['bulk_mode' => 'colors', 'bulk_lines' => "🟡=Blue\ninvalid"])->assertSessionHasErrors('bulk_lines');
        $this->assertSame(['Yellow', 'Gold'], $term->fresh()->color_candidates);

        $parser = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();
        $registry = app(ListingImportParserRegistry::class);
        $colorId = Attribute::query()->where('slug', 'color')->value('id');
        $result = $registry->make($parser)->parse("🟡13Pro 256g CH 92Bt\n💰165/000m\n🟡13Pro 256g CH 92Bt gold\n💰166/000m\n13Pro 256g CH 92Bt GLD\n💰167/000m");
        $this->assertNull($result['items'][0]['color']);
        $this->assertArrayNotHasKey($colorId, $result['items'][0]['attributes']);
        $this->assertSame('طلایی', $result['items'][1]['attributes'][$colorId]);
        $this->assertSame('طلایی', $result['items'][2]['attributes'][$colorId]);

        ModelAttribute::query()->where('phone_model_id', $result['items'][0]['phone_model_id'])
            ->where('attribute_id', $colorId)->update(['custom_options' => ['طلایی', 'آبی']]);
        $result = $registry->make($parser)->parse("🟡13Pro 256g CH 92Bt\n💰165/000m");
        $this->assertSame('طلایی', $result['items'][0]['attributes'][$colorId]);
    }

    public function test_black_emoji_prefers_black_model_option_and_gray_keeps_direct_mapping(): void
    {
        $this->seed(CatalogSeeder::class);
        $colorId = Attribute::query()->where('slug', 'color')->value('id');
        ListingImportTerm::create(['emoji' => '🖤', 'meaning' => 'رنگ', 'attribute_id' => $colorId, 'attribute_value' => 'مشکی', 'color_candidates' => ['Graphite', 'خاکستری']]);
        ListingImportTerm::create(['emoji' => '🩶', 'meaning' => 'رنگ', 'color_candidates' => ['مشکی', 'خاکستری']]);
        $parser = app(ListingImportParserRegistry::class)->make(ListingImportParser::where('key', 'unified_price_list')->firstOrFail());

        $rows = $parser->parse("🖤13Pro 256g CH 92Bt\n💰165/000m\n🩶13Pro 256g CH 95Bt\n💰165/000m")['items'];

        $this->assertSame(['مشکی', 'خاکستری'], array_column($rows, 'color'));
        $this->assertSame(['مشکی', 'خاکستری'], array_map(fn (array $row) => $row['attributes'][$colorId], $rows));
    }

    public function test_pink_emoji_uses_the_configured_import_term(): void
    {
        $this->seed(CatalogSeeder::class);
        $colorId = Attribute::query()->where('slug', 'color')->value('id');
        ListingImportTerm::create([
            'emoji' => '🩷', 'meaning' => 'رنگ', 'attribute_id' => $colorId,
            'attribute_value' => 'صورتی', 'color_candidates' => ['قرمز', 'صورتی'],
        ]);
        $parser = app(ListingImportParserRegistry::class)->make(ListingImportParser::where('key', 'unified_price_list')->firstOrFail());

        $row = $parser->parse("🩷13Pro 256g CH 92Bt\n💰165/000m")['items'][0];

        $this->assertSame('صورتی', $row['color']);
        $this->assertSame('صورتی', $row['attributes'][$colorId]);
    }

    public function test_unified_parser_recognizes_persian_and_english_model_lines_and_checkmarked_healthy_status(): void
    {
        $this->seed(CatalogSeeder::class);
        $parser = ListingImportParser::where('key', 'unified_price_list')->firstOrFail();
        $registry = app(ListingImportParserRegistry::class);
        $rows = $registry->make($parser)->parse("آیفون 12 نرمال 128\n✅بدون توضیحات\n💵 165,000,000\niPhone 12 128GB\n✅ no description\n💵 166,000,000")['items'];

        $this->assertCount(2, $rows);
        $this->assertSame('iPhone 12', $rows[0]['model_name']);
        $this->assertSame('iPhone 12', $rows[1]['model_name']);
        foreach ($rows as $row) {
            $this->assertTrue($row['registered']);
            $this->assertSame('سالم', $row['attributes'][Attribute::where('slug', 'screen_condition')->value('id')]);
            $this->assertSame('سالم', $row['attributes'][Attribute::where('slug', 'body_condition')->value('id')]);
        }
    }

    public function test_persian_samsung_model_prefix_is_resolved_in_linear_import(): void
    {
        $this->seed(CatalogSeeder::class);
        $parser = ListingImportParser::where('key', 'unified_price_list')->firstOrFail();
        $rows = app(ListingImportParserRegistry::class)->make($parser)
            ->parse("سامسونگ S24 Ultra 256\n💵 200,000,000\nگلکسی A15 128\n💵 100,000,000")['items'];

        $this->assertCount(2, $rows);
        $this->assertSame('Galaxy S24 Ultra', $rows[0]['model_name']);
        $this->assertSame('Galaxy A15', $rows[1]['model_name']);
    }

    public function test_color_detection_uses_model_color_labels_and_configured_emoji_candidates(): void
    {
        $this->seed(CatalogSeeder::class);
        $color = Attribute::where('slug', 'color')->firstOrFail();
        $labels = $color->option_labels ?? [];
        $labels['مشکی'] = 'مشکی فضایی';
        $color->update(['option_labels' => $labels, 'options' => array_values(array_unique([...$color->options, 'Coral']))]);

        $parser = ListingImportParser::where('key', 'unified_price_list')->firstOrFail();
        $colorId = $color->id;
        $registry = app(ListingImportParserRegistry::class);
        $labelRow = $registry->make($parser)->parse("iPhone 13 Pro 256GB CH مشکی فضایی\n💵 165,000,000")['items'][0];
        $this->assertSame('مشکی', $labelRow['attributes'][$colorId]);

        $xr = PhoneModel::where('name_en', 'iPhone XR')->firstOrFail();
        ModelAttribute::query()->where('phone_model_id', $xr->id)->where('attribute_id', $colorId)
            ->update(['custom_options' => ['Coral']]);
        ListingImportTerm::create(['emoji' => '🩵', 'meaning' => 'رنگ سفارشی', 'color_candidates' => ['Coral']]);
        $emojiRow = $registry->make($parser)->parse("🩵iPhone XR 128GB\n💵 165,000,000")['items'][0];

        $this->assertSame('Coral', $emojiRow['attributes'][$colorId]);
    }

    public function test_import_uses_tehran_jalali_date_and_shows_errors_on_the_affected_row(): void
    {
        $this->travelTo(Carbon::parse('2026-11-24 21:00:00', 'UTC'));
        $this->seed(CatalogSeeder::class);
        $parser = ListingImportParser::where('key', 'unified_price_list')->firstOrFail();
        $seller = User::factory()->create();
        SellerStore::create(['user_id' => $seller->id, 'slug' => 'date-import-'.$seller->id, 'name' => 'فروشگاه', 'is_active' => true, 'approval_status' => 'approved', 'listing_import_parser_id' => $parser->id, 'listing_import_price_unit' => 'thousand_toman']);

        $this->actingAs($seller)->get(route('listings.import.create'))
            ->assertOk()->assertSee('value="۱۴۰۵/۰۹/۰۴"', false);
        $preview = $this->post(route('listings.import.preview'), [
            'text' => "📱 18 Pro | 512GB | ZAA\n▫️ Not Active\n🍒 481,000\n🍒 482,000",
            'listing_date' => '۱۴۰۵/۰۹/۰۵',
        ])->assertOk()->assertViewHas('listingDate', '2026-11-26');
        $this->assertSame('review', $preview->viewData('rows')[0]['inventory_state']);
        $preview->assertSee('value="skip" checked', false);
        $token = $preview->viewData('token');
        $resume = route('listings.import.create', ['preview' => $token]);

        $this->post(route('listings.import.store'), [
            'token' => $token,
            'listing_date' => '۱۴۰۵/۰۹/۰۵',
            'rows' => [['action' => 'skip'], ['action' => 'new']],
        ])->assertRedirect($resume)->assertSessionHasErrors('uploads.1');
        $this->get($resume)->assertOk()->assertSeeText('ردیف ۲')
            ->assertSeeText('برای این ردیف یک تصویر');
    }

    public function test_import_saves_terabyte_storage_as_the_models_catalog_option(): void
    {
        Storage::fake('public');
        $this->seed(CatalogSeeder::class);
        $storage = Attribute::where('slug', 'storage')->firstOrFail();
        $storage->update(['type' => 'select', 'options' => ['256', '512', '2T', '1T']]);
        $parser = ListingImportParser::where('key', 'unified_price_list')->firstOrFail();
        $seller = User::factory()->create();
        SellerStore::create(['user_id' => $seller->id, 'slug' => 'storage-import-'.$seller->id, 'name' => 'فروشگاه', 'is_active' => true, 'approval_status' => 'approved', 'listing_import_parser_id' => $parser->id, 'listing_import_price_unit' => 'thousand_toman']);
        $preview = $this->actingAs($seller)->post(route('listings.import.preview'), [
            'listing_date' => '2026-11-26',
            'text' => <<<'TEXT'
📱 18 Pro | 1TB | ZAA
▫️ Not Active
🍒 632,000

📱 18 Pro | 512GB | ZAA
▫️ Not Active
🩵 481,500
🍒 481,000
🖤 475,500

▫️ Active
🍒 469,000

📱 18 Pro | 512GB | CH
▫️ Not Active
🤍 527,000

📱 18 Pro | 256GB | ZAA
▫️ Not Active
🍒 412,000
🤍 409,000
TEXT
            ,
        ])->assertOk();
        $rows = $preview->viewData('rows');
        $this->assertSame(['1T', '512', '512', '512', '512', '512', '256', '256'],
            array_map(fn (array $row) => $row['attributes'][$storage->id], $rows));

        $this->post(route('listings.import.store'), [
            'token' => $preview->viewData('token'),
            'listing_date' => '۱۴۰۵/۰۹/۰۵',
            'rows' => array_map(fn (array $row) => [
                'action' => 'new', 'price' => $row['price'], 'attributes' => $row['attributes'],
            ], $rows),
            'uploads' => array_map(fn () => UploadedFile::fake()->create('phone.webp', 20, 'image/webp'), $rows),
        ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

        $this->assertDatabaseCount('listings', 8);
        $listing = Listing::where('price', 632000000)->sole();
        $this->assertDatabaseHas('listing_attribute_values', ['listing_id' => $listing->id, 'attribute_id' => $storage->id, 'value_string' => '1T']);
    }

    public function test_supported_preview_rows_can_be_created_with_an_uploaded_image(): void
    {
        Storage::fake('public');
        $this->seed(CatalogSeeder::class);
        $user = User::factory()->create(['can_post_listings' => true]);
        SellerStore::create(['user_id' => $user->id, 'slug' => 'import-store-'.$user->id, 'name' => 'فروشگاه ایمپورت', 'is_active' => true, 'approval_status' => 'approved']);
        $parser = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();
        $user->storefront()->update(['listing_import_parser_id' => $parser->id]);
        $text = "💙13Pro 256g CH 92Bt\n💰165/000m";

        $preview = $this->actingAs($user)->post(route('listings.import.preview'), [
            'text' => $text,
            'listing_date' => '2026-11-17',
        ])->assertOk()
            ->assertSee('attribute_definitions')
            ->assertSee('toggleAttribute')
            ->assertSee('dir="ltr"', false);

        $row = $preview->viewData('rows')[0];
        $this->actingAs($user)->post(route('listings.import.store'), [
            'token' => $preview->viewData('token'),
            'listing_date' => '۱۴۰۵/۰۸/۲۶',
            'rows' => [[
                'enabled' => 1,
                'price' => $row['price'],
                'color' => 'آبی',
                'description' => 'واردشده از موجودی فروشگاه',
            ]],
            'uploads' => [UploadedFile::fake()->create('phone.webp', 100, 'image/webp')],
        ])->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('listings', ['user_id' => $user->id, 'price' => 165000000, 'created_at' => '2026-11-17 00:00:00']);
        $this->assertDatabaseCount('listing_images', 1);
    }

    public function test_admin_import_uses_the_selected_seller_and_requires_review(): void
    {
        Storage::fake('public');
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $parser = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();
        $seller = User::factory()->create();
        $otherSeller = User::factory()->create();
        foreach ([$seller, $otherSeller] as $user) {
            SellerStore::create([
                'user_id' => $user->id,
                'slug' => 'admin-import-'.$user->id,
                'name' => 'فروشگاه ایمپورت',
                'approval_status' => 'approved',
                'listing_import_parser_id' => $parser->id,
                'listing_approval_mode' => SellerStore::LISTING_APPROVAL_FREE,
            ]);
        }
        $parameters = ['seller' => $seller->id];
        $this->actingAs($seller)->get(route('admin.listing-imports.test.create', $parameters))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.listing-imports.test.create'))->assertOk()
            ->assertSee($seller->name)->assertSeeText('تست ایمپورت آگهی');
        $this->get(route('admin.listing-imports.test.create', $parameters))->assertOk()->assertSeeText('متن موجودی');

        $preview = $this->post(route('admin.listing-imports.test.preview', $parameters), [
            'text' => "💙13Pro 256g CH 92Bt\n💰165/000m",
        ])->assertOk()->assertSee($seller->name)->assertSee('function listingImportPreview', false);
        $media = $seller->addMedia(UploadedFile::fake()->create('phone.jpg', 100, 'image/jpeg'))
            ->toMediaCollection('listing-images', 'public');
        $data = [
            'token' => $preview->viewData('token'),
            'listing_date' => $preview->viewData('listingDate'),
            'rows' => [['enabled' => 1]],
            'media_ids' => [$media->id],
        ];

        $this->post(route('admin.listing-imports.test.store', ['seller' => $otherSeller->id]), $data)->assertStatus(419);
        $seller->storefront()->update(['can_post_listings' => false]);
        $this->post(route('admin.listing-imports.test.store', $parameters), $data)
            ->assertRedirect(route('admin.listing-imports.test.create', $parameters))->assertSessionHasErrors('seller');
        $this->assertDatabaseCount('listings', 0);
        $seller->storefront()->update(['can_post_listings' => true]);

        $this->post(route('admin.listing-imports.test.store', $parameters), $data)
            ->assertRedirect(route('admin.listings.index'));
        $this->assertDatabaseHas('listings', [
            'user_id' => $seller->id,
            'price' => 165000000,
            'status' => 'pending',
            'published_at' => null,
        ]);
        $this->assertDatabaseHas('listing_images', ['media_id' => $media->id]);
    }

    public function test_expired_store_license_shows_a_restriction_in_telegram_import(): void
    {
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $seller = User::factory()->create();
        $parser = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();
        SellerStore::create([
            'user_id' => $seller->id,
            'slug' => 'expired-import-'.$seller->id,
            'name' => 'فروشگاه آزمایشی',
            'approval_status' => 'approved',
            'can_post_listings' => true,
            'business_license_expires_at' => today()->subDay(),
            'listing_import_parser_id' => $parser->id,
        ]);
        $message = TelegramPriceMessage::create([
            'channel_id' => 987654, 'channel_username' => 'pricechannel',
            'message_id' => 322, 'message_date' => now(), 'text' => 'iPhone 13 256GB',
        ]);

        $this->actingAs($admin)->get(route('admin.listing-imports.test.create', [
            'seller' => $seller->id, 'telegram_message' => $message->id,
        ]))->assertOk()->assertSeeText('اعتبار جواز کسب این فروشگاه پایان یافته است.');
    }

    public function test_telegram_message_is_reviewed_in_import_preview_then_sent_to_listing_review(): void
    {
        Storage::fake('public');
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $seller = User::factory()->create();
        $parser = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();
        SellerStore::create([
            'user_id' => $seller->id,
            'slug' => 'telegram-import-'.$seller->id,
            'name' => 'فروشگاه تلگرام',
            'approval_status' => 'approved',
            'telegram_channel' => 'pricechannel',
            'telegram_bot_authorized' => true,
            'listing_import_parser_id' => $parser->id,
            'listing_approval_mode' => SellerStore::LISTING_APPROVAL_FREE,
        ]);
        $message = TelegramPriceMessage::create([
            'channel_id' => 987654,
            'channel_username' => 'pricechannel',
            'message_id' => 321,
            'message_date' => now(),
            'text' => "متن اضافه‌ای که مدیر حذف می‌کند\n💙13Pro 256g CH 92Bt\n💰165/000m",
        ]);

        $this->actingAs($admin)->get(route('admin.listing-imports.automatic.index'))
            ->assertOk()
            ->assertSee('@pricechannel')
            ->assertSee('value="'.$seller->id.'" selected', false)
            ->assertSee('باز کردن پیش‌نمایش');

        $duplicateChannelSeller = User::factory()->create();
        SellerStore::create([
            'user_id' => $duplicateChannelSeller->id,
            'slug' => 'telegram-import-duplicate-'.$duplicateChannelSeller->id,
            'name' => 'فروشگاه تکراری',
            'approval_status' => 'approved',
            'telegram_channel' => '@PRICECHANNEL',
        ]);
        $ambiguousInbox = $this->get(route('admin.listing-imports.automatic.index'));
        $ambiguousInbox->assertOk()
            ->assertDontSee('value="'.$seller->id.'" selected', false)
            ->assertDontSee('value="'.$duplicateChannelSeller->id.'" selected', false);

        $this->post(route('admin.listing-imports.automatic.preview', $message), ['seller' => $seller->id])
            ->assertRedirect(route('admin.listing-imports.test.create', ['seller' => $seller->id, 'telegram_message' => $message->id]));
        $this->get(route('admin.listing-imports.test.create', ['seller' => $seller->id, 'telegram_message' => $message->id]))
            ->assertOk()->assertSee('data-admin-import-test', false)->assertSee('telegram_message_id')->assertSee('قابل ویرایش است');

        $preview = $this->post(route('admin.listing-imports.test.preview', ['seller' => $seller->id]), [
            'text' => "💙13Pro 256g CH 92Bt\n💰165/000m",
            'telegram_message_id' => $message->id,
        ])->assertOk()->assertSee('function listingImportPreview', false);
        $this->assertCount(1, $preview->viewData('rows'));
        $this->assertSame("💙13Pro 256g CH 92Bt\n💰165/000m", $preview->viewData('rows')[0]['raw']);
        $media = $seller->addMedia(UploadedFile::fake()->create('telegram-phone.jpg', 100, 'image/jpeg'))
            ->toMediaCollection('listing-images', 'public');
        $this->post(route('admin.listing-imports.test.store', ['seller' => $seller->id]), [
            'token' => $preview->viewData('token'),
            'listing_date' => $preview->viewData('listingDate'),
            'rows' => [['enabled' => 1]],
            'media_ids' => [$media->id],
        ])->assertRedirect(route('admin.listings.index'));

        $this->assertDatabaseHas('telegram_price_messages', [
            'id' => $message->id,
            'status' => 'imported',
            'reviewed_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('listings', ['user_id' => $seller->id, 'status' => 'pending', 'published_at' => null]);

        $inboxUrl = route('admin.listing-imports.automatic.index', ['status' => 'imported']);
        $this->post(route('admin.listing-imports.test.preview', ['seller' => $seller->id]), [
            'text' => $message->text,
            'telegram_message_id' => $message->id,
        ])->assertRedirect($inboxUrl)
            ->assertSessionHas('status', 'این پیام قبلاً به مرحلهٔ بررسی آگهی فرستاده شده و دوباره قابل ایمپورت نیست.');

        $this->get(route('admin.listing-imports.test.create', ['seller' => $seller->id, 'telegram_message' => $message->id]))
            ->assertRedirect($inboxUrl)
            ->assertSessionHas('status', 'این پیام قبلاً به مرحلهٔ بررسی آگهی فرستاده شده و دوباره قابل ایمپورت نیست.');
    }

    public function test_selected_telegram_photo_and_video_are_attached_to_the_created_pending_listing(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $seller = User::factory()->create();
        $parser = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();
        SellerStore::create([
            'user_id' => $seller->id, 'slug' => 'telegram-media-import-'.$seller->id,
            'name' => 'فروشگاه رسانه', 'approval_status' => 'approved',
            'listing_import_parser_id' => $parser->id,
            'listing_approval_mode' => SellerStore::LISTING_APPROVAL_FREE,
        ]);
        Storage::disk('local')->put('telegram-price-media/phone.jpg', 'fake image bytes');
        Storage::disk('local')->put('telegram-price-media/offer.mp4', 'fake video bytes');
        $message = TelegramPriceMessage::create([
            'channel_id' => 7878, 'channel_username' => 'mediaseller', 'message_id' => 94,
            'message_date' => now(), 'text' => "💙13Pro 256g CH 92Bt\n💰165/000m", 'status' => 'previewing',
            'media_items' => [
                ['path' => 'telegram-price-media/phone.jpg', 'name' => 'phone.jpg', 'mime_type' => 'image/jpeg', 'size_bytes' => 15],
                ['path' => 'telegram-price-media/offer.mp4', 'name' => 'offer.mp4', 'mime_type' => 'video/mp4', 'size_bytes' => 15],
            ],
        ]);

        $parameters = ['seller' => $seller->id, 'telegram_message' => $message->id];
        $this->actingAs($admin)->get(route('admin.listing-imports.test.create', $parameters))
            ->assertOk()->assertSee($message->text);
        $preview = $this->post(route('admin.listing-imports.test.preview', ['seller' => $seller->id]), [
            'text' => $message->text,
            'telegram_message_id' => $message->id,
        ])->assertOk()
            ->assertSee('data-admin-import-test', false)
            ->assertSee('admin-import-glass-row', false)
            ->assertSee('phone.jpg')
            ->assertSee('offer.mp4')
            ->assertSee('نمایش عکس آگهی')
            ->assertSee('نمایش ویدیو آگهی')
            ->assertSee('عکس نمونهٔ مدل به‌صورت پیش‌فرض حفظ می‌شود')
            ->assertSee('ویدیو جداگانه به گالری کارت آگهی افزوده می‌شود')
            ->assertSee('<details open', false)
            ->assertSee('رسانه‌های مربوط به');

        $this->post(route('admin.listing-imports.test.store', ['seller' => $seller->id]), [
            'token' => $preview->viewData('token'),
            'listing_date' => $preview->viewData('listingDate'),
            'rows' => [['enabled' => 1]],
            'telegram_media' => [[0, 1]],
        ])->assertRedirect(route('admin.listings.index'));

        $listing = Listing::query()->where('user_id', $seller->id)->sole();
        $this->assertSame('pending', $listing->status->value);
        $this->assertDatabaseCount('listing_images', 1);
        $this->assertDatabaseCount('listing_videos', 1);
        $this->assertSame('offer.mp4', $listing->videos()->with('media')->sole()->media->file_name);
        $this->assertDatabaseHas('telegram_price_messages', ['id' => $message->id, 'status' => 'imported']);
        $listing->update(['status' => 'approved', 'published_at' => now()]);
        $this->get(route('listings.show', $listing))->assertOk()
            ->assertSee('ویدیوهای آگهی')->assertSee('<video', false)->assertSee('offer.mp4');
        $this->get(route('home'))->assertOk()
            ->assertSee('data-listing-card-gallery', false)
            ->assertSee('<video', false)
            ->assertSee('offer.mp4');
    }

    public function test_preview_prefills_catalog_image_as_editable_default(): void
    {
        Storage::fake('public');
        $this->seed(CatalogSeeder::class);
        $user = User::factory()->create(['can_post_listings' => true]);
        SellerStore::create(['user_id' => $user->id, 'slug' => 'import-store-media-'.$user->id, 'name' => 'فروشگاه رسانه', 'is_active' => true, 'approval_status' => 'approved']);
        $parser = ListingImportParser::query()->where('key', 'unified_price_list')->firstOrFail();
        $user->storefront()->update(['listing_import_parser_id' => $parser->id]);
        $parsed = app(ListingImportParserRegistry::class)->make($parser)->parse("💙13Pro 256g CH 92Bt\n💰165/000m");
        $source = $parsed['items'][0];
        $gallery = app(DefaultListingImage::class);
        $image = imagecreatetruecolor(16, 16);
        ob_start();
        imagewebp($image);
        $imageBytes = ob_get_clean();
        imagedestroy($image);
        Storage::disk('public')->put($gallery->path($source['phone_model_id'], ''), $imageBytes);

        $response = $this->actingAs($user)->post(route('listings.import.preview'), [
            'text' => "💙13Pro 256g CH 92Bt\n💰165/000m",
            'listing_date' => '2026-11-18',
        ]);
        $response->assertOk()
            ->assertSee('media_id\\u0022:null', false)
            ->assertSee('device-gallery', false);

        $this->actingAs($user)->post(route('listings.import.store'), [
            'token' => $response->viewData('token'),
            'listing_date' => '2026-11-18',
            'rows' => [['enabled' => 1, 'price' => 165000000]],
        ])->assertRedirect(route('dashboard'));

        $this->assertDatabaseCount('listing_images', 1);
    }
}
