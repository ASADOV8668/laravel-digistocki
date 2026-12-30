<?php

namespace Tests\Feature;

use App\Models\SellerStore;
use App\Models\TelegramPriceMessage;
use App\Models\User;
use App\Services\TelegramMediaOptimizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TelegramPriceMessageIngestTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_ingestion_is_idempotent_by_channel_and_message(): void
    {
        config(['services.telegram_price_reader.token' => 'test-only-token', 'services.telegram_price_reader.channels' => ['legacychannel']]);
        $owner = User::factory()->create();
        SellerStore::create([
            'user_id' => $owner->id,
            'slug' => 'authorized-price-channel',
            'name' => 'فروشگاه مجاز',
            'approval_status' => 'approved',
            'is_enabled' => true,
            'is_admin_disabled' => false,
            'telegram_channel' => 'pricechannel',
            'telegram_bot_authorized' => true,
        ]);
        $payload = ['messages' => [[
            'channel_id' => 123456,
            'channel_username' => 'PriceChannel',
            'message_id' => 77,
            'date_utc' => '2026-12-24T08:30:00+00:00',
            'text' => "گوشی نمونه\n۱۲۸ گیگابایت",
        ]]];

        $this->withToken('test-only-token')->postJson('/integrations/telegram/price-messages', $payload)
            ->assertOk()->assertJson(['accepted' => 1, 'created' => 1])
            ->assertHeader('X-DigiStocki-Ingest-Ack', 'v1; accepted=1');
        $this->withToken('test-only-token')->postJson('/integrations/telegram/price-messages', $payload)
            ->assertOk()->assertJson(['accepted' => 1, 'created' => 0]);

        $this->assertSame(1, TelegramPriceMessage::query()->count());
        $this->assertDatabaseHas('telegram_price_messages', [
            'channel_id' => 123456,
            'channel_username' => 'pricechannel',
            'message_id' => 77,
            'status' => 'new',
        ]);
    }

    public function test_ingestion_rejects_missing_or_invalid_bearer_token(): void
    {
        config(['services.telegram_price_reader.token' => 'test-only-token']);

        $this->postJson('/integrations/telegram/price-messages', ['messages' => []])->assertUnauthorized();
        $this->withToken('wrong-token')->postJson('/integrations/telegram/price-messages', ['messages' => []])->assertUnauthorized();
    }

    public function test_ingestion_is_disabled_until_server_token_is_configured(): void
    {
        config(['services.telegram_price_reader.token' => null]);

        $this->withToken('test-only-token')->postJson('/integrations/telegram/price-messages', ['messages' => []])->assertServiceUnavailable();
    }

    public function test_only_admin_authorized_approved_store_channels_are_listed_and_accepted(): void
    {
        config([
            'services.telegram_price_reader.token' => 'test-only-token',
            'services.telegram_price_reader.channels' => ['legacychannel'],
        ]);
        $owner = User::factory()->create();
        SellerStore::create([
            'user_id' => $owner->id,
            'slug' => 'telegram-channel-store',
            'name' => 'فروشگاه دارای کانال',
            'approval_status' => 'approved',
            'is_enabled' => true,
            'is_admin_disabled' => false,
            'telegram_channel' => 'shopchannel',
            'telegram_bot_authorized' => true,
        ]);

        $this->withToken('test-only-token')->getJson('/integrations/telegram/price-channels')
            ->assertOk()->assertJsonPath('channels.0.channel_username', 'shopchannel');

        $this->withToken('test-only-token')->postJson('/integrations/telegram/price-messages', ['messages' => [[
            'channel_id' => 999123,
            'channel_username' => 'shopchannel',
            'message_id' => 5,
            'date_utc' => '2026-12-24T08:30:00+00:00',
            'text' => 'متن آزمایشی فهرست کانال فروشگاه',
        ]]])->assertOk()->assertJson(['accepted' => 1, 'created' => 1]);

        $this->assertDatabaseHas('telegram_price_messages', [
            'channel_id' => 999123,
            'channel_username' => 'shopchannel',
            'message_id' => 5,
        ]);

        $unauthorizedOwner = User::factory()->create();
        SellerStore::create([
            'user_id' => $unauthorizedOwner->id,
            'slug' => 'telegram-channel-not-authorized',
            'name' => 'فروشگاه بدون مجوز',
            'approval_status' => 'approved',
            'is_enabled' => true,
            'is_admin_disabled' => false,
            'telegram_channel' => 'legacychannel',
            'telegram_bot_authorized' => false,
        ]);

        $this->withToken('test-only-token')->getJson('/integrations/telegram/price-channels')
            ->assertOk()->assertJsonCount(1, 'channels');

        $this->withToken('test-only-token')->postJson('/integrations/telegram/price-messages', ['messages' => [[
            'channel_id' => 999124,
            'channel_username' => 'legacychannel',
            'message_id' => 6,
            'date_utc' => '2026-12-24T08:30:00+00:00',
            'text' => 'این کانال مجاز نیست',
        ]]])->assertForbidden();
    }

    public function test_channel_registry_requires_the_reader_bearer_token(): void
    {
        config(['services.telegram_price_reader.token' => 'test-only-token']);

        $this->getJson('/integrations/telegram/price-channels')->assertUnauthorized();
        $this->withToken('wrong-token')->getJson('/integrations/telegram/price-channels')->assertUnauthorized();
    }

    public function test_video_message_is_saved_to_private_storage_and_kept_in_review_queue(): void
    {
        Storage::fake('local');
        config(['services.telegram_price_reader.token' => 'test-only-token']);
        $owner = User::factory()->create();
        SellerStore::create([
            'user_id' => $owner->id, 'slug' => 'video-price-store', 'name' => 'فروشگاه ویدیویی',
            'approval_status' => 'approved', 'is_enabled' => true, 'is_admin_disabled' => false,
            'telegram_channel' => 'videochannel', 'telegram_bot_authorized' => true,
        ]);

        $this->withToken('test-only-token')->post('/integrations/telegram/price-messages', [
            'messages' => json_encode([[
                'channel_id' => 7878, 'channel_username' => 'videochannel', 'message_id' => 91,
                'date_utc' => '2026-12-26T08:30:00+00:00', 'text' => '',
            ]]),
            'video' => UploadedFile::fake()->create('offer.mp4', 128, 'video/mp4'),
        ])->assertOk()->assertJson(['accepted' => 1, 'created' => 1]);

        $message = TelegramPriceMessage::query()->firstOrFail();
        $this->assertSame('new', $message->status);
        $this->assertNotEmpty($message->video_path);
        Storage::disk('local')->assertExists($message->video_path);
    }

    public function test_supported_image_is_webp_compressed_before_storage_and_records_original_and_stored_sizes(): void
    {
        Storage::fake('local');
        $upload = UploadedFile::fake()->image('catalog-phone.png', 1600, 1200, 'blue');

        $item = app(TelegramMediaOptimizer::class)->storeForReview($upload);

        $this->assertSame('image/webp', $item['mime_type']);
        $this->assertSame('compressed', $item['compression_status']);
        $this->assertLessThan($item['original_size_bytes'], $item['size_bytes']);
        $this->assertSame($item['size_bytes'], Storage::disk('local')->size($item['path']));
        Storage::disk('local')->assertExists($item['path']);
    }

    public function test_ingest_api_persists_optimized_image_metadata_for_admin_review(): void
    {
        Storage::fake('local');
        config(['services.telegram_price_reader.token' => 'test-only-token']);
        $owner = User::factory()->create();
        SellerStore::create([
            'user_id' => $owner->id, 'slug' => 'compressed-photo-store', 'name' => 'فروشگاه عکس فشرده',
            'approval_status' => 'approved', 'is_enabled' => true, 'is_admin_disabled' => false,
            'telegram_channel' => 'compressedphoto', 'telegram_bot_authorized' => true,
        ]);

        $response = $this->withToken('test-only-token')->post('/integrations/telegram/price-messages', [
            'messages' => json_encode([[
                'channel_id' => 7877, 'channel_username' => 'compressedphoto', 'message_id' => 90,
                'date_utc' => '2026-12-26T08:30:00+00:00', 'text' => 'عکس آزمایشی',
            ]]),
            'media' => [UploadedFile::fake()->image('catalog-phone.png', 1600, 1200, 'blue')],
        ])->assertOk()->assertJson(['media_compressed' => 1]);

        $media = TelegramPriceMessage::query()->sole()->reviewMediaItems()[0];
        $this->assertSame('image/webp', $media['mime_type']);
        $this->assertSame('compressed', $media['compression_status']);
        $this->assertLessThan($media['original_size_bytes'], $media['size_bytes']);
        $this->assertSame($media['size_bytes'], Storage::disk('local')->size($media['path']));
        $this->assertGreaterThan(0, $response->json('media_original_bytes'));
        $this->assertLessThan($response->json('media_original_bytes'), $response->json('media_stored_bytes'));
        Storage::disk('local')->assertExists($media['path']);
    }

    public function test_video_is_preserved_and_marked_when_ffmpeg_cannot_run(): void
    {
        Storage::fake('local');
        config(['telegram_media_optimizer.ffmpeg_binary' => 'digistocki-missing-ffmpeg-binary']);
        $upload = UploadedFile::fake()->createWithContent('unencoded.mp4', str_repeat('x', 128 * 1024));

        $item = app(TelegramMediaOptimizer::class)->storeForReview($upload);

        $this->assertContains($item['compression_status'], ['unsupported', 'failed']);
        $this->assertSame($item['original_size_bytes'], $item['size_bytes']);
        Storage::disk('local')->assertExists($item['path']);
    }

    public function test_photo_and_video_are_saved_together_as_private_review_media(): void
    {
        Storage::fake('local');
        config(['services.telegram_price_reader.token' => 'test-only-token']);
        $owner = User::factory()->create();
        SellerStore::create([
            'user_id' => $owner->id, 'slug' => 'mixed-media-price-store', 'name' => 'فروشگاه رسانه‌ای',
            'approval_status' => 'approved', 'is_enabled' => true, 'is_admin_disabled' => false,
            'telegram_channel' => 'mixedchannel', 'telegram_bot_authorized' => true,
        ]);

        $this->withToken('test-only-token')->post('/integrations/telegram/price-messages', [
            'messages' => json_encode([[
                'channel_id' => 7880, 'channel_username' => 'mixedchannel', 'message_id' => 93,
                'date_utc' => '2026-12-26T08:30:00+00:00', 'text' => str_repeat('آگهی آزمایشی ', 50),
            ]]),
            'media' => [
                UploadedFile::fake()->create('phone.jpg', 128, 'image/jpeg'),
                UploadedFile::fake()->create('offer.mp4', 256, 'video/mp4'),
            ],
        ])->assertOk()->assertJson(['accepted' => 1, 'created' => 1]);

        $message = TelegramPriceMessage::query()->sole();
        $this->assertCount(2, $message->reviewMediaItems());
        $this->assertSame(['image', 'video'], array_column($message->reviewMediaItems(), 'kind'));
        foreach ($message->reviewMediaItems() as $item) {
            Storage::disk('local')->assertExists($item['path']);
        }
        $this->assertSame($message->reviewMediaItems()[1]['path'], $message->video_path);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.listing-imports.automatic.media', [$message, 0]))
            ->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($admin)->get(route('admin.listing-imports.automatic.index'))
            ->assertOk()->assertDontSee('رسانه‌های پیوست')->assertSee('role="tablist"', false)
            ->assertSee('>عکس</button>', false)->assertSee('>فیلم</button>', false)
            ->assertSee("mediaTab = 'image'", false)->assertSee("mediaTab = 'video'", false)
            ->assertSee('telegram-inbox-surface')->assertSee('telegram-inbox-copy')
            ->assertSee('telegram-inbox-media')->assertSee('telegram-inbox-tab')
            ->assertSee('<img', false)->assertSee('<video', false)
            ->assertSee('phone.jpg')->assertSee('offer.mp4')
            ->assertSee('حجم فعلی')
            ->assertSee('xl:grid-cols-5', false)->assertSee('xl:col-span-3', false)
            ->assertSee('xl:col-span-2', false)->assertSee('grid grid-cols-1 gap-2', false)
            ->assertSee('max-h-[28rem]', false)->assertSee('telegram-text-toggle', false);
    }

    public function test_media_replay_backfills_an_existing_text_only_message_without_replacing_saved_media(): void
    {
        Storage::fake('local');
        config(['services.telegram_price_reader.token' => 'test-only-token']);
        $owner = User::factory()->create();
        SellerStore::create([
            'user_id' => $owner->id, 'slug' => 'backfill-media-store', 'name' => 'فروشگاه آزمایشی رسانه',
            'approval_status' => 'approved', 'is_enabled' => true, 'is_admin_disabled' => false,
            'telegram_channel' => 'backfillchannel', 'telegram_bot_authorized' => true,
        ]);
        $message = [
            'channel_id' => 7881, 'channel_username' => 'backfillchannel', 'message_id' => 94,
            'date_utc' => '2026-12-26T08:30:00+00:00', 'text' => 'فهرست آزمایشی',
        ];

        $this->withToken('test-only-token')->postJson('/integrations/telegram/price-messages', ['messages' => [$message]])
            ->assertOk()->assertJson(['accepted' => 1, 'created' => 1, 'media_received' => 0, 'media_stored' => 0]);

        $this->withToken('test-only-token')->post('/integrations/telegram/price-messages', [
            'messages' => json_encode([$message]),
            'media' => [UploadedFile::fake()->create('backfill.jpg', 128, 'image/jpeg')],
        ])->assertOk()->assertJson(['accepted' => 1, 'created' => 0, 'media_received' => 1, 'media_stored' => 1, 'media_backfilled' => 1]);

        $savedPath = TelegramPriceMessage::query()->sole()->reviewMediaItems()[0]['path'];
        Storage::disk('local')->assertExists($savedPath);

        $this->withToken('test-only-token')->post('/integrations/telegram/price-messages', [
            'messages' => json_encode([$message]),
            'media' => [UploadedFile::fake()->create('duplicate.jpg', 128, 'image/jpeg')],
        ])->assertOk()->assertJson(['created' => 0, 'media_received' => 1, 'media_stored' => 0, 'media_backfilled' => 0]);

        Storage::disk('local')->assertExists($savedPath);
        $this->assertCount(1, TelegramPriceMessage::query()->sole()->reviewMediaItems());
    }

    public function test_video_playback_route_requires_admin_access_and_streams_private_file(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('telegram-price-videos/clip.mp4', 'video bytes');
        $message = TelegramPriceMessage::query()->create([
            'channel_id' => 7879, 'channel_username' => 'videochannel', 'message_id' => 92,
            'message_date' => now(), 'text' => '', 'status' => 'new',
            'video_path' => 'telegram-price-videos/clip.mp4', 'video_mime_type' => 'video/mp4',
            'video_original_name' => 'clip.mp4', 'video_size_bytes' => 11,
        ]);
        $url = route('admin.listing-imports.automatic.video', $message);

        $this->get($url)->assertRedirect(route('login'));
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'video/mp4')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
    }
}
