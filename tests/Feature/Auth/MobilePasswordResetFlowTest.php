<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MobilePasswordResetFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_otp_password_reset_shows_edit_password_step_and_logs_the_user_in(): void
    {
        $user = User::factory()->create([
            'mobile' => '09123456789',
            'password' => 'OldPass1',
            'password_set_at' => now()->subDay(),
        ]);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee(route('password.request'), false);

        $this->get(route('password.request'))->assertOk();

        $this->post(route('password.mobile.otp'), ['mobile' => $user->mobile])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('password_reset_mobile', $user->mobile);

        $this->post(route('password.mobile.otp.verify'), ['otp' => '۰۰۰۰۰'])
            ->assertRedirect(route('password.reset.mobile'))
            ->assertSessionHas('password_reset_verified', true);

        $this->get(route('password.reset.mobile'))
            ->assertOk()
            ->assertSee('ویرایش رمز عبور')
            ->assertSee('رمز عبور جدید')
            ->assertSee('تکرار رمز عبور جدید')
            ->assertSee('autocomplete="new-password"', false)
            ->assertSee('autocomplete="username"', false);

        $this->post(route('password.reset.mobile.update'), [
            'password' => 'NewSecurePass1',
            'password_confirmation' => 'NewSecurePass1',
        ])
            ->assertRedirect(route('home'))
            ->assertSessionMissing('password_reset_verified');

        $this->assertAuthenticatedAs($user);

        $this->assertTrue(Hash::check('NewSecurePass1', $user->fresh()->password));
        $this->assertNotNull($user->fresh()->password_set_at);
    }

    public function test_mobile_password_reset_rejects_mismatched_confirmation(): void
    {
        $user = User::factory()->create(['mobile' => '09123456789']);

        $this->withSession([
            'password_reset_mobile' => $user->mobile,
            'password_reset_verified' => true,
        ])->post(route('password.reset.mobile.update'), [
            'password' => 'NewSecurePass1',
            'password_confirmation' => 'DifferentPass1',
        ])->assertSessionHasErrors('password');

        $this->assertGuest();
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }
}
