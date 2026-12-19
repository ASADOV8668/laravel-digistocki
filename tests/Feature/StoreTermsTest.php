<?php

namespace Tests\Feature;

use App\Models\SellerStore;
use App\Models\StoreTermsVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreTermsTest extends TestCase
{
    use RefreshDatabase;

    public function test_reviewed_terms_publish_without_overwriting_drafts_or_requiring_reacceptance(): void
    {
        $this->artisan('store-terms:publish-updated')->assertFailed();
        $this->artisan('store-terms:publish-updated --publish')->assertFailed();
        $original = $this->publishStoreTerms();
        $this->artisan('store-terms:publish-updated --publish')->assertSuccessful();
        $current = StoreTermsVersion::current();
        $this->assertSame($original->version + 1, $current->version);
        $this->assertFalse($current->reaccept_required);
        $this->assertStringContainsString('ممنوعیت واگذاری حساب و هویت', $current->body);
        $this->artisan('store-terms:publish-updated --publish')->assertSuccessful();
        $this->assertSame($current->id, StoreTermsVersion::current()->id);
    }

    public function test_initial_terms_are_a_draft_and_registration_requires_published_consent(): void
    {
        $this->assertNull(StoreTermsVersion::current());
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('storefront.edit'))->assertOk()
            ->assertSee('هنوز منتشر نشده است');
        $this->actingAs($user)->put(route('storefront.update'), [])
            ->assertSessionHasErrors(['accept_terms', 'terms_version_id']);

        $terms = $this->publishStoreTerms();
        $this->actingAs($user)->put(route('storefront.update'), [
            'accept_terms' => 1, 'terms_version_id' => $terms->id + 1,
        ])->assertSessionHasErrors('terms_version_id');
    }

    public function test_admin_can_publish_a_new_version_and_existing_seller_can_accept_it(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $seller = User::factory()->create();
        SellerStore::create(['user_id' => $seller->id, 'name' => 'فروشگاه آزمایشی', 'slug' => 'test_terms', 'approval_status' => 'approved']);
        $this->publishStoreTerms();

        $this->actingAs($admin)->get(route('admin.storefronts.terms.index'))->assertOk()
            ->assertSee('تاریخچه نسخه‌ها');
        $this->actingAs($admin)->put(route('admin.storefronts.terms.draft'), [
            'title' => 'قوانین جدید', 'body' => 'متن آزمایشی', 'reaccept_required' => 1,
        ])->assertSessionHasNoErrors();
        $draft = StoreTermsVersion::query()->whereNull('published_at')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.storefronts.terms.publish'), [
            'version_id' => $draft->id, 'confirm' => 1,
        ])->assertSessionHasNoErrors();

        $this->actingAs($seller)->get(route('dashboard'))->assertRedirect(route('store-terms.show'));
        $this->actingAs($seller)->get(route('store-terms.show'))->assertOk()->assertSee('متن آزمایشی');
        $this->actingAs($seller)->post(route('store-terms.accept'), [
            'version_id' => $draft->id, 'accept_terms' => 1,
        ])->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('store_terms_acceptances', [
            'user_id' => $seller->id, 'store_terms_version_id' => $draft->id,
        ]);
        $this->actingAs($seller)->get(route('dashboard'))->assertOk();
    }
}
