<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Jobs\SendBaleListingAlert;
use App\Models\Brand;
use App\Models\Listing;
use App\Models\Report;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class BaleAdminBotTest extends TestCase
{
    use RefreshDatabase;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();

        $this->secret = str_repeat('a', 64);
        config(['services.bale.token' => 'test-token', 'services.bale.webhook_secret' => $this->secret, 'services.bale.admin_mobile' => '09123456789', 'services.bale.admin_user_id' => '7']);
        Http::preventStrayRequests();
        Http::fake(['https://tapi.bale.ai/*' => Http::response(['ok' => true])]);
    }

    public function test_pairing_requires_an_admin_and_access_ends_when_the_role_is_removed(): void
    {
        $this->update('/start', 1, 'group')->assertNoContent();
        $this->update('/start', 1, 'private', str_repeat('b', 64))->assertNotFound();
        $this->update('/report', 1, sender: 70)->assertNoContent();
        Http::assertNothingSent();

        $this->update('/start', 1)->assertNoContent();
        preg_match('/\b[a-f0-9]{32}\b/', $this->lastReply(), $matches);
        $code = $matches[0];

        $this->actingAs(User::factory()->create())->post(route('admin.bale.store'), ['code' => $code, 'mobile' => '09123456789', 'password' => 'password'])->assertForbidden();
        $admin = User::factory()->create(['mobile' => '09123456789']);
        $admin->forceFill(['role' => 'admin'])->save();
        $this->actingAs($admin)->post(route('admin.bale.store'), [
            'code' => $code, 'mobile' => '09123456789', 'password' => 'wrong-password',
        ])->assertSessionHasErrors('mobile');
        $this->assertDatabaseMissing('bale_admin_connections', ['user_id' => $admin->id]);

        $this->actingAs($admin)->post(route('admin.bale.store'), ['code' => $code, 'mobile' => '09123456789', 'password' => 'password'])->assertRedirect();
        $this->assertDatabaseHas('bale_admin_connections', ['user_id' => $admin->id, 'code_hash' => null]);

        $this->update('/start', 4)->assertNoContent();
        $this->assertStringContainsString(route('admin.users.index'), $this->lastReply());

        $this->update('/report', 2)->assertNoContent();
        $this->assertStringContainsString('آگهی‌های جدید امروز', $this->lastReply());
        $this->artisan('bale:daily-report')->assertSuccessful();
        $this->assertStringContainsString('آگهی‌های جدید امروز', $this->lastReply());

        $admin->forceFill(['role' => 'user'])->save();
        $this->update('/report', 3)->assertNoContent();
        $this->assertStringNotContainsString('آگهی‌های جدید امروز', $this->lastReply());
        Http::assertSentCount(5);
    }

    public function test_listing_review_uses_the_admin_account_and_replayed_updates_cannot_change_it_again(): void
    {
        $this->seed(CatalogSeeder::class);
        $brand = Brand::firstOrFail();
        $owner = User::factory()->create();
        $listing = Listing::create([
            'user_id' => $owner->id,
            'brand_id' => $brand->id,
            'phone_model_id' => $brand->phoneModels()->firstOrFail()->id,
            'title' => 'آگهی آزمایشی',
            'slug' => Str::uuid(),
            'status' => ListingStatus::Pending,
        ]);
        $admin = User::factory()->create(['mobile' => '09123456789']);
        $admin->forceFill(['role' => 'admin'])->save();
        $this->update('/start', 1)->assertNoContent();
        preg_match('/\b[a-f0-9]{32}\b/', $this->lastReply(), $matches);
        $this->actingAs($admin)->post(route('admin.bale.store'), ['code' => $matches[0], 'mobile' => '09123456789', 'password' => 'password'])->assertRedirect();

        $this->update('/pending', 2)->assertNoContent();
        $this->assertStringContainsString($listing->title, $this->lastReply());

        $this->update("/reject {$listing->id} اطلاعات آگهی ناقص است", 3)->assertNoContent();
        $this->assertSame(ListingStatus::Rejected, $listing->refresh()->status);
        $this->assertSame('اطلاعات آگهی ناقص است', $listing->rejection_reason);
        $this->assertDatabaseHas('bale_admin_actions', ['admin_id' => $admin->id, 'listing_id' => $listing->id, 'action' => 'reject']);

        $listing->update(['status' => ListingStatus::Pending]);
        $this->update("/approve {$listing->id}", 3)->assertNoContent();
        $this->assertSame(ListingStatus::Pending, $listing->refresh()->status);
        $this->update("/approve {$listing->id}", 4)->assertNoContent();
        $this->assertSame(ListingStatus::Approved, $listing->refresh()->status);
        $this->assertDatabaseCount('bale_admin_actions', 2);
        $this->assertSame(2, $owner->notifications()->count());
    }

    public function test_webhook_registration_uses_the_configured_https_site(): void
    {
        config(['app.url' => 'http://127.0.0.1:8015', 'services.bale.webhook_origin' => 'https://stage.example.test']);

        $this->artisan('bale:register-webhook')->assertSuccessful();

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/setWebhook'));
        $this->assertSame("https://stage.example.test/integrations/bale/{$this->secret}", Http::recorded()->sole()[0]['url']);
    }

    public function test_expired_codes_are_rejected_and_disconnect_stops_reports(): void
    {
        $admin = User::factory()->create(['mobile' => '09123456789']);
        $admin->forceFill(['role' => 'admin'])->save();

        $this->update('/start', 1)->assertNoContent();
        preg_match('/\b[a-f0-9]{32}\b/', $this->lastReply(), $matches);
        $this->travel(11)->minutes();

        $this->actingAs($admin)->post(route('admin.bale.store'), ['code' => $matches[0], 'mobile' => '09123456789', 'password' => 'password'])
            ->assertSessionHasErrors('code');

        $this->update('/start', 2)->assertNoContent();
        preg_match('/\b[a-f0-9]{32}\b/', $this->lastReply(), $matches);
        $this->post(route('admin.bale.store'), ['code' => $matches[0], 'mobile' => '09123456789', 'password' => 'password'])->assertSessionHasNoErrors();
        $this->delete(route('admin.bale.destroy'))->assertRedirect();

        $this->update('/report', 3)->assertNoContent();
        $this->assertStringNotContainsString('آگهی‌های جدید امروز', $this->lastReply());
        $this->artisan('bale:daily-report')->assertSuccessful();
        Http::assertSentCount(3);
    }

    public function test_additional_admin_can_only_pair_with_their_own_bale_account(): void
    {
        config(['services.bale.additional_admins' => '09123456780:70']);
        $primary = User::factory()->create(['mobile' => '09123456789', 'role' => 'admin']);
        $additional = User::factory()->create(['mobile' => '09123456780', 'role' => 'admin']);

        $this->update('/start', 1, sender: 70)->assertNoContent();
        preg_match('/\b[a-f0-9]{32}\b/', $this->lastReply(), $matches);
        $this->actingAs($primary)->post(route('admin.bale.store'), [
            'code' => $matches[0], 'mobile' => $primary->mobile, 'password' => 'password',
        ])->assertSessionHasErrors('code');
        $this->actingAs($additional)->post(route('admin.bale.store'), [
            'code' => $matches[0], 'mobile' => $additional->mobile, 'password' => 'password',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('bale_admin_connections', ['bale_user_id' => '70', 'user_id' => $additional->id]);
        $this->update('/report', 2, sender: 70)->assertNoContent();
        $this->assertStringContainsString('آگهی‌های جدید امروز', $this->lastReply());
    }

    public function test_mini_app_requires_a_verified_connection_and_only_reviews_pending_listings(): void
    {
        $this->seed(CatalogSeeder::class);
        $brand = Brand::firstOrFail();
        $owner = User::factory()->create();
        $listing = Listing::create([
            'user_id' => $owner->id,
            'brand_id' => $brand->id,
            'phone_model_id' => $brand->phoneModels()->firstOrFail()->id,
            'title' => 'آگهی آزمایشی مینی‌اپ',
            'slug' => Str::uuid(),
            'status' => ListingStatus::Pending,
        ]);
        $admin = User::factory()->create(['mobile' => '09123456789', 'role' => 'admin']);
        $dashboard = route('admin.bale.mini');
        $mini = route('admin.bale.mini.queue');
        $reject = route('admin.bale.mini.review', [$listing, 'reject']);
        $approve = route('admin.bale.mini.review', [$listing, 'approve']);

        $this->get($dashboard)->assertRedirect(route('login'));
        $this->post(route('login'), ['mobile' => $admin->mobile, 'password' => 'password'])->assertRedirect($dashboard);
        $this->get($dashboard)->assertForbidden();
        $this->get($mini)->assertForbidden();
        $this->patch($approve)->assertForbidden();

        $this->update('/start', 1)->assertNoContent();
        preg_match('/\b[a-f0-9]{32}\b/', $this->lastReply(), $matches);
        $this->post(route('admin.bale.store'), [
            'code' => $matches[0], 'mobile' => $admin->mobile, 'password' => 'password',
        ])->assertSessionHasNoErrors();
        $this->update('/start', 2)->assertNoContent();
        $this->assertStringContainsString($dashboard, $this->lastReply());

        $this->get($dashboard)->assertOk()->assertSee('روند ثبت آگهی')->assertSee('tailadmin-v2');
        $this->get(route('admin.bale.mini', ['listing' => $listing->id]))
            ->assertRedirect(route('admin.bale.mini.queue', ['listing' => $listing->id]));
        foreach (['listings' => 'admin.listings.index', 'reports' => 'admin.reports.index', 'stores' => 'admin.storefronts.index'] as $section => $route) {
            $panel = $this->get(route('admin.bale.mini.panel', $section))->assertOk();
            $original = $this->get(route($route))->assertOk();
            preg_match('/<title>(.*?)<\/title>/s', $original->getContent(), $title);
            $panel->assertSee($title[1], false)->assertSee('tailadmin-v2');
        }
        $this->get($mini)->assertOk()->assertSee($listing->title);
        $this->get(route('admin.bale.mini.queue', ['q' => 'نتیجه‌ای ندارد']))->assertOk()->assertDontSee($listing->title);
        $this->from($mini)->patch($reject, ['rejection_reason' => 'کم'])
            ->assertRedirect($mini)->assertSessionHasErrorsIn('reject_'.$listing->id, 'rejection_reason');
        $this->patch($reject, ['rejection_reason' => 'توضیحات ناقص است'])->assertRedirect($mini);
        $this->assertSame(ListingStatus::Rejected, $listing->refresh()->status);
        $this->assertSame('توضیحات ناقص است', $listing->rejection_reason);
        $this->patch($approve)->assertConflict();

        $listing->update(['status' => ListingStatus::Pending]);
        $next = $listing->replicate()->fill(['title' => 'آگهی بعدی', 'slug' => Str::uuid()]);
        $next->save();
        $this->patch($approve)->assertRedirect(route('admin.bale.mini.queue', ['listing' => $next->id]));
        $this->assertSame(ListingStatus::Approved, $listing->refresh()->status);
        $this->assertSame(2, $owner->notifications()->count());
        $this->get($mini)->assertSee('توضیحات ناقص است')->assertSee($admin->name);
        $this->patch(route('admin.bale.mini.review', [$next, 'reject']), ['reason_preset' => 'photo'])
            ->assertRedirect($mini);
        $this->assertSame('عکس آگهی نامناسب است.', $next->refresh()->rejection_reason);
        $this->delete(route('admin.bale.destroy'))->assertRedirect();
        $this->get($mini)->assertForbidden();
    }

    public function test_pending_listing_alert_links_to_the_exact_listing_and_checks_connection_again(): void
    {
        Queue::fake();
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['mobile' => '09123456789', 'role' => 'admin']);
        $this->update('/start', 1)->assertNoContent();
        preg_match('/\b[a-f0-9]{32}\b/', $this->lastReply(), $matches);
        $this->actingAs($admin)->post(route('admin.bale.store'), [
            'code' => $matches[0], 'mobile' => $admin->mobile, 'password' => 'password',
        ])->assertSessionHasNoErrors();
        config(['services.bale.listing_alerts' => true, 'app.url' => 'https://example.test']);
        $brand = Brand::firstOrFail();
        $listing = Listing::create([
            'user_id' => User::factory()->create()->id,
            'brand_id' => $brand->id,
            'phone_model_id' => $brand->phoneModels()->firstOrFail()->id,
            'title' => 'آگهی برای اعلان',
            'slug' => Str::uuid(),
            'status' => ListingStatus::Pending,
        ]);
        $listing->update(['title' => 'عنوان ویرایش‌شده']);
        Queue::assertPushed(SendBaleListingAlert::class, 1);
        Queue::assertPushedOn('bale-alerts', SendBaleListingAlert::class);
        $job = new SendBaleListingAlert($listing->id, $admin->id);
        app()->call([$job, 'handle']);
        $this->assertSame(
            "https://example.test/admin/bale/mini/queue?listing={$listing->id}",
            Http::recorded()->last()[0]['reply_markup']['inline_keyboard'][0][0]['url'],
        );
        $this->delete(route('admin.bale.destroy'))->assertRedirect();
        app()->call([$job, 'handle']);
        Http::assertSentCount(2);
    }

    public function test_mini_inbox_records_report_decisions_and_rejects_stale_forms(): void
    {
        $this->seed(CatalogSeeder::class);
        $brand = Brand::firstOrFail();
        $owner = User::factory()->create();
        $listing = Listing::create([
            'user_id' => $owner->id,
            'brand_id' => $brand->id,
            'phone_model_id' => $brand->phoneModels()->firstOrFail()->id,
            'title' => 'آگهی گزارش‌شده',
            'slug' => Str::uuid(),
            'status' => ListingStatus::Pending,
        ]);
        $report = Report::create([
            'listing_id' => $listing->id,
            'user_id' => User::factory()->create()->id,
            'reason' => 'مغایرت آگهی',
            'description' => 'توضیحات کاربر برای بررسی',
            'status' => 'pending',
        ]);
        $admin = User::factory()->create(['mobile' => '09123456789', 'role' => 'admin']);
        $inbox = route('admin.bale.mini.reports');
        $update = route('admin.bale.mini.reports.update', $report);
        $this->get($inbox)->assertRedirect(route('login'));
        $this->post(route('login'), ['mobile' => $admin->mobile, 'password' => 'password'])->assertRedirect($inbox);
        $this->get($inbox)->assertForbidden();
        $this->patch($update)->assertForbidden();

        $this->update('/start', 1)->assertNoContent();
        preg_match('/\b[a-f0-9]{32}\b/', $this->lastReply(), $matches);
        $this->post(route('admin.bale.store'), [
            'code' => $matches[0], 'mobile' => $admin->mobile, 'password' => 'password',
        ])->assertSessionHasNoErrors();
        $this->get($inbox)->assertOk()->assertSee($report->description)->assertSee($listing->title);
        $this->get(route('admin.bale.mini.stores'))->assertOk();
        $this->from($inbox)->patch($update, ['expected_status' => 'pending', 'status' => 'reviewed'])
            ->assertSessionHasErrorsIn('report_'.$report->id, 'note');
        $this->patch($update, [
            'expected_status' => 'pending', 'status' => 'reviewed', 'note' => 'گزارش و عکس‌های آگهی بررسی شد.',
        ])->assertRedirect($inbox);
        $this->patch($update, [
            'expected_status' => 'pending', 'status' => 'resolved', 'note' => 'ارسال دوباره از فرم قدیمی',
        ])->assertConflict();
        $this->assertSame('reviewed', $report->refresh()->status);
        $this->assertDatabaseCount('bale_mini_report_updates', 1);
        $this->assertDatabaseHas('bale_mini_report_updates', ['report_id' => $report->id, 'admin_id' => $admin->id, 'status' => 'reviewed']);
        $this->get($inbox)->assertOk()->assertSee('گزارش و عکس‌های آگهی بررسی شد.')->assertSee($admin->name);
        $this->get(route('admin.bale.mini.reports', ['status' => 'resolved']))->assertOk()->assertDontSee($report->reason);
        $this->patch($update, [
            'expected_status' => 'reviewed', 'status' => 'resolved', 'note' => 'رسیدگی تکمیل شد.',
        ])->assertRedirect($inbox);
        $this->patch($update, [
            'expected_status' => 'resolved', 'status' => 'rejected', 'note' => 'تلاش برای تغییر مجدد',
        ])->assertUnprocessable();
    }

    private function update(string $text, int $updateId, string $type = 'private', ?string $secret = null, int $sender = 7)
    {
        return $this->postJson(route('bale.webhook', ['secret' => $secret ?? $this->secret]), [
            'update_id' => $updateId,
            'message' => ['from' => ['id' => $sender], 'chat' => ['id' => 8, 'type' => $type], 'text' => $text],
        ]);
    }

    private function lastReply(): string
    {
        return Http::recorded()->last()[0]['text'];
    }
}
