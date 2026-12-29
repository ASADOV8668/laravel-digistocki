<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Brand;
use App\Models\Listing;
use App\Models\SellerStore;
use App\Models\StoreChannel;
use App\Models\StoreChannelPost;
use App\Models\StoreChannelReport;
use App\Models\User;
use App\Notifications\StoreChannelPostPublished;
use App\Services\StoreChannelListingAnnouncements;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StoreChannelFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['store_channels.enabled' => true]);
    }

    public function test_discovery_only_shows_public_channels_of_approved_active_stores_and_search_normalizes_persian_letters(): void
    {
        $visible = $this->channel('کانال کافه', 'kafe-phones');
        $visible->storefront->update(['name' => 'فروشگاه کافه']);
        $this->channel('خصوصی', 'hidden-channel', false);
        $disabledStoreChannel = $this->channel('تعلیق شده', 'disabled-channel');
        $disabledStoreChannel->storefront->update(['is_admin_disabled' => true]);

        $this->get(route('channels.index', ['q' => 'کافه']))->assertOk()->assertSee('کانال کافه')->assertDontSee('خصوصی')->assertDontSee('تعلیق شده');
        $this->get(route('channels.index', ['q' => 'كافه']))->assertOk()->assertSee('کانال کافه');
    }

    public function test_join_is_idempotent_and_member_can_mute_then_leave(): void
    {
        $channel = $this->channel('کانال تست', 'channel-test');
        $member = User::factory()->create();

        $this->actingAs($member)->post(route('channels.join', $channel->slug))->assertRedirect();
        $this->post(route('channels.join', $channel->slug))->assertRedirect();
        $this->assertDatabaseCount('store_channel_memberships', 1);

        $this->patch(route('channels.notifications.toggle', $channel->slug))->assertRedirect();
        $this->assertDatabaseHas('store_channel_memberships', ['store_channel_id' => $channel->id, 'user_id' => $member->id, 'notifications_muted' => true]);
        $this->delete(route('channels.leave', $channel->slug))->assertRedirect();
        $this->assertDatabaseMissing('store_channel_memberships', ['store_channel_id' => $channel->id, 'user_id' => $member->id]);
    }

    public function test_private_channel_is_not_discoverable_and_is_hidden_from_non_members(): void
    {
        $channel = $this->channel('کانال خصوصی', 'private-channel', false);
        $channel->update(['invite_code' => str_repeat('a', 48)]);
        $this->get(route('channels.index'))->assertOk()->assertDontSee('کانال خصوصی');
        $member = User::factory()->create();
        $this->actingAs($member)->get(route('channels.show', $channel->slug))->assertForbidden();
        $this->get(route('channels.invite', $channel->invite_code))->assertOk()->assertSee('پذیرفتن دعوت و عضویت');
        $this->assertDatabaseCount('store_channel_memberships', 0);
        $this->post(route('channels.invite.join', $channel->invite_code))->assertRedirect(route('channels.show', $channel->slug));
        $this->get(route('channels.show', $channel->slug))->assertOk()->assertSee('کانال خصوصی');
    }

    public function test_member_sees_channel_unread_posts_in_chat_list(): void
    {
        $channel = $this->channel('کانال خوانده‌نشده', 'unread-channel');
        $member = User::factory()->create();
        $channel->memberships()->create(['user_id' => $member->id]);
        $channel->posts()->create(['author_id' => $channel->storefront->user_id, 'body' => 'پست تازه', 'published_at' => now()]);

        $this->actingAs($member)->get(route('chats.index'))->assertOk()->assertSee('کانال خوانده‌نشده')->assertSee('۱');
    }

    public function test_user_can_report_channel_post_and_admin_can_review_and_disable_channel(): void
    {
        $channel = $this->channel('کانال گزارش‌شده', 'reported-channel');
        $post = $channel->posts()->create(['author_id' => $channel->storefront->user_id, 'body' => 'محتوای گزارش‌شده', 'published_at' => now()]);
        $reporter = User::factory()->create();

        $this->actingAs($reporter)->post(route('channels.posts.reports.store', [$channel->slug, $post->id]), [
            'reason' => 'spam', 'details' => 'توضیح آزمایشی',
        ])->assertRedirect();
        $this->assertDatabaseHas('store_channel_reports', ['store_channel_id' => $channel->id, 'store_channel_post_id' => $post->id, 'status' => 'pending']);
        $this->post(route('channels.posts.reports.store', [$channel->slug, $post->id]), ['reason' => 'spam'])->assertStatus(409);
        $this->post(route('channels.reports.store', $channel->slug), ['reason' => 'other'])->assertRedirect();
        $this->assertDatabaseHas('store_channel_reports', ['store_channel_id' => $channel->id, 'store_channel_post_id' => null, 'status' => 'pending']);

        $admin = User::factory()->create(['role' => 'admin']);
        $report = StoreChannelReport::firstOrFail();
        $this->actingAs($admin)->get(route('admin.store-channels.index'))->assertOk()->assertSee('کانال گزارش‌شده');
        $this->patch(route('admin.store-channel-reports.review', $report), ['status' => 'reviewed'])->assertRedirect();
        $this->patch(route('admin.store-channels.status.update', $channel), ['is_active' => false])->assertRedirect();
        $this->assertDatabaseHas('store_channels', ['id' => $channel->id, 'is_active' => false]);
    }

    public function test_automatic_price_and_availability_posts_require_explicit_store_opt_in(): void
    {
        $channel = $this->channel('کانال اطلاعیه', 'auto-channel');
        $owner = $channel->storefront->user;
        $listing = $this->listing($owner, 'آگهی آزمایش خودکار', 1250000);
        $listing->update(['status' => ListingStatus::Approved, 'published_at' => now()]);
        $this->assertDatabaseCount('store_channel_posts', 0);

        $channel->update(['auto_listing_updates' => true]);
        $listing->update(['price' => 1190000]);
        app(StoreChannelListingAnnouncements::class)->publish($listing, 'price_change');
        $this->assertDatabaseCount('store_channel_posts', 1);
        $listing->update(['price' => 1170000]);
        app(StoreChannelListingAnnouncements::class)->publish($listing, 'price_change');
        $this->assertDatabaseCount('store_channel_posts', 2);
        $this->assertDatabaseCount('store_channel_listing_announcements', 2);
    }

    public function test_only_store_owner_can_manage_channel_and_publish_own_listings(): void
    {
        $channel = $this->channel('کانال فروشگاه', 'shop-channel');
        $owner = $channel->storefront->user;
        $otherSeller = User::factory()->create();
        $ownListing = $this->listing($owner, 'آگهی خود فروشگاه', 1200000);
        $otherListing = $this->listing($otherSeller, 'آگهی فروشگاه دیگر', 950000);
        $member = User::factory()->create();
        $channel->memberships()->create(['user_id' => $member->id]);

        $this->actingAs($otherSeller)->get(route('channels.manage'))->assertForbidden();
        $channel->managers()->attach($otherSeller->id);
        $this->actingAs($otherSeller)->get(route('channels.manage'))->assertOk()->assertSee('مدیریت کانال فروشگاه');
        $this->actingAs($owner)->post(route('channels.posts.publish'), [
            'type' => 'product_list', 'body' => 'موجودی امروز', 'listing_ids' => [$ownListing->id],
        ])->assertRedirect(route('channels.manage'))->assertSessionHasNoErrors();

        $post = StoreChannelPost::query()->with('products')->firstOrFail();
        $this->assertSame($ownListing->id, $post->products->first()->listing_id);
        $this->assertSame(1200000, $post->products->first()->price_at_publish);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $member->id, 'type' => StoreChannelPostPublished::class]);

        $channel->memberships()->where('user_id', $member->id)->update(['notifications_muted' => true]);
        $this->actingAs($owner)->post(route('channels.posts.publish'), [
            'type' => 'text', 'body' => 'پست بی‌صدا شده',
        ])->assertRedirect();
        $this->assertSame(1, $member->notifications()->count());

        $this->actingAs($owner)->post(route('channels.posts.publish'), [
            'type' => 'product_list', 'body' => 'نباید منتشر شود', 'listing_ids' => [$otherListing->id],
        ])->assertUnprocessable();
        $this->assertDatabaseCount('store_channel_posts', 2);
    }

    public function test_migration_rollback_refuses_to_drop_channel_content(): void
    {
        $channel = $this->channel('ماندگار', 'keep-channel');
        $channel->posts()->create(['author_id' => $channel->storefront->user_id, 'body' => 'محتوای پایدار', 'published_at' => now()]);
        $migration = require database_path('migrations/2026_12_30_000100_create_store_channels_tables.php');

        try {
            $migration->down();
            $this->fail('Rollback must stop when channel data exists.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('contains data', $exception->getMessage());
        }

        $this->assertDatabaseHas('store_channel_posts', ['body' => 'محتوای پایدار']);
    }

    private function channel(string $name, string $slug, bool $public = true): StoreChannel
    {
        $owner = User::factory()->create();
        $store = SellerStore::create([
            'user_id' => $owner->id, 'slug' => 'store-'.$owner->id, 'name' => $name,
            'approval_status' => 'approved', 'is_enabled' => true, 'is_admin_disabled' => false,
        ]);

        return $store->channel()->create(['slug' => $slug, 'name' => $name, 'is_public' => $public, 'is_active' => true]);
    }

    private function listing(User $owner, string $title, int $price): Listing
    {
        $this->seed(CatalogSeeder::class);
        $brand = Brand::firstOrFail();

        return Listing::create([
            'user_id' => $owner->id, 'brand_id' => $brand->id,
            'phone_model_id' => $brand->phoneModels()->firstOrFail()->id,
            'title' => $title, 'slug' => (string) Str::uuid(), 'price' => $price,
            'status' => ListingStatus::Approved, 'published_at' => now(),
        ]);
    }
}
