<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MobilePasswordResetFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_unregistered_mobile_is_kept_and_redirected_to_registration(): void
    {
        $mobile = '09121112233';

        $this->from(route('password.request'))
            ->post(route('password.mobile.otp'), ['mobile' => $mobile])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['mobile' => 'شماره در سامانه ثبت نشده، ابتدا ثبت نام کنید.'])
            ->assertSessionHasInput('mobile', $mobile);
    }

    public function test_mobile_otp_password_reset_shows_edit_password_step_and_logs_the_user_in(): void
    {
        $user = User::factory()->create([
            'mobile' => '09123456789',
            'password' => 'OldPass1',
            'password_set_at' => now()->subDay(),
        ]);
        User::factory()->create(['mobile' => '09129998877']);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee(route('password.request'), false);

        $this->get(route('password.request'))->assertOk();

        $this->post(route('password.mobile.otp'), ['mobile' => $user->mobile])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('password_reset_mobile', $user->mobile);

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('ویرایش شماره تماس');

        $this->post(route('password.mobile.change'))
            ->assertRedirect(route('password.request'))
            ->assertSessionMissing('password_reset_mobile')
            ->assertSessionMissing('password_reset_verified');

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('name="mobile"', false);

        $this->post(route('password.mobile.otp'), ['mobile' => '09129998877'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('password_reset_mobile', '09129998877');

        // Continue the recovery flow using the replacement number.
        $this->post(route('password.mobile.change'))->assertRedirect(route('password.request'));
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
