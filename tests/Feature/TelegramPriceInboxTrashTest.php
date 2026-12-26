<?php

namespace Tests\Feature;

use App\Models\TelegramPriceMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TelegramPriceInboxTrashTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbox_actions_return_json_without_redirecting_for_ajax_requests(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $message = TelegramPriceMessage::create([
            'channel_id' => 123, 'channel_username' => 'testchannel', 'message_id' => 3,
            'message_date' => now(), 'text' => 'پیام آزمایشی', 'status' => 'new',
        ]);

        $this->actingAs($admin)->patchJson(route('admin.listing-imports.automatic.dismiss', $message))
            ->assertOk()->assertJsonPath('message', 'پیام به سطل زباله منتقل شد.');
        $this->assertDatabaseHas('telegram_price_messages', ['id' => $message->id, 'status' => 'dismissed']);
        $this->patchJson(route('admin.listing-imports.automatic.restore', $message))
            ->assertOk()->assertJsonPath('message', 'پیام به صف بررسی بازگردانده شد.');
        $this->assertDatabaseHas('telegram_price_messages', ['id' => $message->id, 'status' => 'new']);
        $this->deleteJson(route('admin.listing-imports.automatic.destroy', $message))->assertStatus(409);
        $this->patchJson(route('admin.listing-imports.automatic.dismiss', $message))->assertOk();
        $this->deleteJson(route('admin.listing-imports.automatic.destroy', $message))
            ->assertOk()->assertJsonPath('message', 'پیام برای همیشه حذف شد.');
        $this->assertDatabaseMissing('telegram_price_messages', ['id' => $message->id]);
    }

    public function test_inbox_tabs_separate_active_sent_and_trashed_messages(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        foreach (['new', 'previewing', 'imported', 'dismissed'] as $index => $status) {
            TelegramPriceMessage::create([
                'channel_id' => 123, 'channel_username' => 'testchannel', 'message_id' => $index + 10,
                'message_date' => now(), 'text' => 'message-'.$status, 'status' => $status,
            ]);
        }
        $url = route('admin.listing-imports.automatic.index');
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertSee('message-new')->assertSee('message-previewing')
            ->assertDontSee('message-imported')->assertDontSee('message-dismissed');
        $this->get($url.'?status=imported')->assertOk()->assertSee('message-imported')->assertDontSee('message-new');
        $this->get($url.'?status=dismissed')->assertOk()->assertSee('message-dismissed')->assertDontSee('message-new');
    }

    public function test_permanent_deletion_requires_a_trashed_message(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $message = TelegramPriceMessage::create([
            'channel_id' => 123,
            'channel_username' => 'testchannel',
            'message_id' => 2,
            'message_date' => now(),
            'text' => 'پیام حذف دائمی',
            'status' => 'new',
        ]);

        $this->actingAs($admin)->delete(route('admin.listing-imports.automatic.destroy', $message))->assertStatus(409);
        $this->patch(route('admin.listing-imports.automatic.dismiss', $message))->assertRedirect();
        $this->get(route('admin.listing-imports.automatic.index', ['status' => 'dismissed']))->assertOk()->assertSee('حذف دائمی');
        $this->delete(route('admin.listing-imports.automatic.destroy', $message))->assertRedirect();
        $this->assertDatabaseMissing('telegram_price_messages', ['id' => $message->id]);
    }

    public function test_admin_can_trash_and_restore_a_message(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $message = TelegramPriceMessage::create([
            'channel_id' => 123,
            'channel_username' => 'testchannel',
            'message_id' => 1,
            'message_date' => now(),
            'text' => 'پیام آزمایشی سطل زباله',
            'status' => 'new',
        ]);

        $this->actingAs($admin)->patch(route('admin.listing-imports.automatic.dismiss', $message))->assertRedirect();
        $this->assertDatabaseHas('telegram_price_messages', ['id' => $message->id, 'status' => 'dismissed', 'reviewed_by' => $admin->id]);
        $this->get(route('admin.listing-imports.automatic.index'))->assertOk()->assertDontSee($message->text);
        $this->get(route('admin.listing-imports.automatic.index', ['status' => 'dismissed']))->assertOk()->assertSee($message->text);
        $this->patch(route('admin.listing-imports.automatic.restore', $message))->assertRedirect();
        $this->assertDatabaseHas('telegram_price_messages', ['id' => $message->id, 'status' => 'new']);
        $this->get(route('admin.listing-imports.automatic.index'))->assertOk()->assertSee($message->text);
    }
}
