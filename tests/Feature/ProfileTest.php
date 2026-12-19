<?php

namespace Tests\Feature;

use App\Models\SellerStore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk()
            ->assertSee('ثبت فروشگاه')
            ->assertSee('اطلاعات شخصی')
            ->assertSee('id="profile-mobile"', false)
            ->assertSee('readonly', false)
            ->assertSee('disabled', false)
            ->assertSee('امنیت حساب')
            ->assertSee('راهنما و پشتیبانی')
            ->assertSee('ثبت تیکت پشتیبانی')
            ->assertSee('درخواست‌های پشتیبانی من')
            ->assertSee(route('support.tickets.create'), false)
            ->assertSee(route('support.tickets.index'), false)
            ->assertDontSee('href="'.route('support.index').'"', false)
            ->assertDontSee('name="mobile"', false)
            ->assertDontSee('حذف حساب کاربری');
        $this->assertSame(5, substr_count($response->getContent(), 'profile-glass-surface'));
    }

    public function test_profile_shows_my_store_for_users_with_a_storefront(): void
    {
        $user = User::factory()->create();
        SellerStore::create([
            'user_id' => $user->id,
            'slug' => 'profile-store',
            'name' => 'فروشگاه پروفایل',
        ]);

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('فروشگاه من')
            ->assertDontSee('ثبت فروشگاه');
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_profile_update_does_not_allow_changing_mobile_number(): void
    {
        $user = User::factory()->create(['mobile' => '09121112233']);

        $this->actingAs($user)->patch('/profile', [
            'name' => 'Test User',
            'last_name' => 'Updated',
            'email' => null,
            'mobile' => '09129998877',
        ])->assertSessionHasNoErrors()->assertRedirect('/profile');

        $this->assertSame('09121112233', $user->fresh()->mobile);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_deleting_an_account_preserves_the_disabled_storefront(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('stores/account-logo.webp', 'logo');
        Storage::disk('public')->put('business-licenses/account-license.webp', 'license');
        $user = User::factory()->create();
        $store = SellerStore::create([
            'user_id' => $user->id,
            'slug' => 'account-store',
            'name' => 'فروشگاه حساب',
            'logo_path' => 'stores/account-logo.webp',
            'business_license_path' => 'business-licenses/account-license.webp',
        ]);

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertRedirect('/');

        $this->assertDatabaseHas('seller_stores', ['id' => $store->id, 'user_id' => null, 'is_enabled' => false, 'is_admin_disabled' => true]);
        Storage::disk('public')->assertExists('stores/account-logo.webp');
        Storage::disk('public')->assertExists('business-licenses/account-license.webp');
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }
}
