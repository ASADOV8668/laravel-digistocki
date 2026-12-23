<?php

namespace Tests\Feature;

use App\Models\SellerStore;
use App\Models\TelegramPriceMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->assertOk()->assertJson(['accepted' => 1, 'created' => 1]);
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
}
