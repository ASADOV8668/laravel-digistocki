<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminPreviewModulesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    public function test_admin_can_save_an_srs_module_as_a_non_operational_draft(): void
    {
        $response = $this->actingAs($this->admin)->post(route('admin.preview.save', 'campaigns'), [
            'title' => 'کمپین نوروزی پیشنهادی',
            'reason' => 'ثبت طراحی اولیه برای بررسی تیم محصول',
            'data' => [
                'code' => 'NOWRUZ-TEST',
                'discount_type' => 'percentage',
                'value' => 15,
                'cap' => 500000,
                'minimum' => 1000000,
                'sample_amount' => 2000000,
                'usage_limit' => 100,
                'per_store' => 1,
                'starts_at' => '2026-12-01',
                'ends_at' => '2026-12-31',
                'first_only' => 'yes',
                'audience' => 'بسته‌های پیشنهادی فروشگاه‌های جدید',
            ],
        ]);

        $response->assertRedirect(route('admin.preview.index', 'campaigns'))
            ->assertSessionHas('status');

        $draft = DB::table('admin_preview_drafts')->where('section', 'campaigns')->first();
        $this->assertNotNull($draft);
        $this->assertSame('کمپین نوروزی پیشنهادی', $draft->title);
        $this->assertSame(1, $draft->version);
        $this->assertDatabaseHas('admin_preview_revisions', [
            'draft_id' => $draft->id,
            'version' => 1,
            'reason' => 'ثبت طراحی اولیه برای بررسی تیم محصول',
        ]);
        $this->assertDatabaseCount('store_wallet_transactions', 0);
        $this->assertDatabaseCount('listing_package_orders', 0);
    }

    public function test_editing_a_draft_creates_a_new_revision(): void
    {
        $draftId = DB::table('admin_preview_drafts')->insertGetId([
            'reference' => '11111111-1111-4111-8111-111111111111',
            'section' => 'packages',
            'title' => 'بسته آزمایشی',
            'payload' => json_encode([
                'code' => 'BASIC', 'type' => 'quantity', 'quota' => 10,
                'active_limit' => 2, 'duration' => 30, 'price' => 1000,
                'sale_price' => 900, 'categories' => null, 'features' => null,
                'description' => null,
            ], JSON_THROW_ON_ERROR),
            'version' => 1,
            'created_by' => $this->admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($this->admin)->post(route('admin.preview.save', 'packages'), [
            'id' => $draftId,
            'version' => 1,
            'title' => 'بسته آزمایشی ویرایش‌شده',
            'reason' => 'اصلاح سهمیه بر اساس بازخورد تیم',
            'data' => [
                'code' => 'BASIC', 'type' => 'quantity', 'quota' => 20,
                'active_limit' => 3, 'duration' => 30, 'price' => 1000,
                'sale_price' => 900, 'categories' => null, 'features' => null,
                'description' => null,
            ],
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('admin_preview_drafts', [
            'id' => $draftId,
            'version' => 2,
            'title' => 'بسته آزمایشی ویرایش‌شده',
        ]);
        $this->assertDatabaseHas('admin_preview_revisions', [
            'draft_id' => $draftId,
            'version' => 2,
            'reason' => 'اصلاح سهمیه بر اساس بازخورد تیم',
        ]);
    }

    public function test_non_admin_cannot_access_srs_preview_modules(): void
    {
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $this->actingAs($user)->get(route('admin.preview.index', 'packages'))
            ->assertForbidden();
    }
}
