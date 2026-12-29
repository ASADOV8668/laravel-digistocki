<?php

namespace Tests\Feature;

use App\Models\SellerStore;
use App\Models\StoreChannel;
use App\Models\StoreChannelGroup;
use App\Models\StoreChannelGroupMessage;
use App\Models\StoreChannelView;
use App\Models\User;
use App\Notifications\StoreChannelGroupMessagePublished;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreChannelGroupFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['store_channels.enabled' => true]);
    }

    public function test_owner_can_enable_group_members_can_chat_and_manager_can_restrict_and_pin_messages(): void
    {
        $channel = $this->channel();
        $owner = $channel->storefront->user;
        $member = User::factory()->create();

        $this->actingAs($owner)->post(route('channels.groups.save', $channel->slug), [
            'name' => 'گروه تست', 'description' => 'گفت‌وگوی فروشگاه', 'rules' => 'با احترام گفتگو کنید.', 'is_active' => true,
        ])->assertRedirect(route('channels.manage'));
        $group = StoreChannelGroup::query()->where('store_channel_id', $channel->id)->firstOrFail();
        $this->assertTrue($group->is_active);
        $this->assertDatabaseHas('store_channel_group_memberships', ['store_channel_group_id' => $group->id, 'user_id' => $owner->id]);

        $this->actingAs($member)->post(route('channels.groups.join', $channel->slug))->assertRedirect(route('channels.groups.show', $channel->slug));
        $this->assertDatabaseHas('store_channel_memberships', ['store_channel_id' => $channel->id, 'user_id' => $member->id]);
        $this->post(route('channels.groups.messages.store', $channel->slug), ['body' => 'سلام گروه'])->assertRedirect();
        $message = StoreChannelGroupMessage::query()->firstOrFail();
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $owner->id, 'type' => StoreChannelGroupMessagePublished::class]);

        $this->actingAs($owner)->patch(route('channels.groups.messages.pin', [$channel->slug, $message->id]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('store_channel_group_messages', ['id' => $message->id, 'is_pinned' => true]);

        $this->patch(route('channels.groups.members.moderate', [$channel->slug, $member->id]), ['action' => 'restrict'])->assertRedirect();
        $this->actingAs($member)->post(route('channels.groups.messages.store', $channel->slug), ['body' => 'پیام محدودشده'])->assertForbidden();
        $this->assertDatabaseCount('store_channel_group_messages', 1);

        $this->get(route('channels.groups.show', $channel->slug))->assertOk()->assertSee('گروه تست')->assertSee('سنجاق‌شده');
        $this->assertNotNull($group->memberships()->where('user_id', $member->id)->firstOrFail()->last_read_at);
    }

    public function test_channel_views_count_unique_authenticated_visitors_per_day_and_exclude_store_managers(): void
    {
        $channel = $this->channel();
        $visitor = User::factory()->create();
        $this->actingAs($visitor)->get(route('channels.show', $channel->slug))->assertOk();
        $this->get(route('channels.show', $channel->slug))->assertOk();
        $this->assertSame(1, StoreChannelView::query()->where('store_channel_id', $channel->id)->count());

        $owner = $channel->storefront->user;
        $this->actingAs($owner)->get(route('channels.show', $channel->slug))->assertOk();
        $this->assertSame(1, StoreChannelView::query()->where('store_channel_id', $channel->id)->count());
        $this->actingAs(User::factory()->create())->get(route('channels.show', $channel->slug))->assertOk();
        $this->assertSame(2, StoreChannelView::query()->where('store_channel_id', $channel->id)->count());
        $this->actingAs($owner);
        $this->get(route('channels.manage'))->assertOk()->assertSee('آمار بازدید کانال');
        $this->assertDatabaseHas('store_channels', ['id' => $channel->id]);
    }

    public function test_group_routes_are_hidden_when_feature_flag_is_disabled(): void
    {
        $channel = $this->channel();
        $this->actingAs($channel->storefront->user)->get(route('channels.groups.show', $channel->slug))->assertNotFound();
    }

    public function test_rollback_stops_if_group_or_view_data_exists(): void
    {
        $channel = $this->channel();
        $this->actingAs($channel->storefront->user)->post(route('channels.groups.save', $channel->slug), [
            'name' => 'گروه ماندگار', 'is_active' => true,
        ])->assertRedirect();

        $migration = require database_path('migrations/2026_12_30_000400_create_store_channel_groups_and_views.php');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('contains data');
        $migration->down();
    }

    private function channel(): StoreChannel
    {
        $owner = User::factory()->create();
        $store = SellerStore::create([
            'user_id' => $owner->id,
            'slug' => 'store-'.$owner->id,
            'name' => 'فروشگاه آزمایشی',
            'approval_status' => 'approved',
            'is_enabled' => true,
            'is_admin_disabled' => false,
        ]);

        return $store->channel()->create([
            'slug' => 'store-channel-'.$owner->id,
            'name' => 'کانال آزمایشی',
            'is_public' => true,
            'is_active' => true,
        ]);
    }
}
