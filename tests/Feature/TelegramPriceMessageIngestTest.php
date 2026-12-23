<?php

namespace Tests\Feature;

use App\Models\TelegramPriceMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TelegramPriceMessageIngestTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_ingestion_is_idempotent_by_channel_and_message(): void
    {
        config(['services.telegram_price_reader.token' => 'test-only-token', 'services.telegram_price_reader.channels' => ['pricechannel']]);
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
}
