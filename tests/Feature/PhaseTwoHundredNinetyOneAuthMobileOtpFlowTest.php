<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PhaseTwoHundredNinetyOneAuthMobileOtpFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_sends_otp_after_profile_submission_and_creates_account_after_verification(): void
    {
        $mobile = '09124445566';

        $this->post(route('register'), [
            'mobile' => '۰۹۱۲۴۴۴۵۵۶۶',
            'name' => 'آزمایشی',
            'last_name' => 'کاربر',
            'password' => 'SecurePass1',
            'password_confirmation' => 'SecurePass1',
        ])
            ->assertRedirect(route('register'))
            ->assertSessionHas('registration_mobile', $mobile)
            ->assertSessionHas('registration_pending_profile');

        $this->assertDatabaseHas('mobile_otps', ['mobile' => $mobile, 'purpose' => 'register']);
        $this->assertDatabaseMissing('users', ['mobile' => $mobile]);

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('کد تأیید پیامکی')
            ->assertSee('تأیید کد و ایجاد حساب')
            ->assertSee('name="otp"', false)
            ->assertSee('inputmode="numeric"', false)
            ->assertSee('maxlength="6"', false)
            ->assertSee(route('register.otp.verify'), false)
            ->assertSee('ویرایش شماره تماس');

        $this->post(route('register.mobile.change'))
            ->assertRedirect(route('register'))
            ->assertSessionMissing('registration_mobile')
            ->assertSessionHas('registration_pending_profile');

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('name="mobile"', false);

        $this->post(route('register'), [
            'mobile' => '09127778899',
            'name' => 'آزمایشی',
            'last_name' => 'کاربر',
            'password' => 'SecurePass1',
            'password_confirmation' => 'SecurePass1',
        ])->assertRedirect(route('register'))
            ->assertSessionHas('registration_mobile', '09127778899');

        $this->post(route('register.otp.verify'), ['mobile' => '09127778899', 'otp' => '۰۰۰۰۰'])
            ->assertRedirect(route('home'));

        $user = User::query()->where('mobile', '09127778899')->firstOrFail();
        $this->assertSame('آزمایشی کاربر', $user->name);
        $this->assertNotNull($user->mobile_verified_at);
        $this->assertTrue(Hash::check('SecurePass1', $user->password));
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_phone_and_registration_phone_inputs_are_numeric_and_limited_to_eleven_digits(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('name="mobile"', false)
            ->assertSee('inputmode="numeric"', false)
            ->assertSee('maxlength="11"', false)
            ->assertSee('pattern="09[0-9۰-۹٠-٩]{9}"', false);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('name="mobile"', false)
            ->assertSee('inputmode="numeric"', false)
            ->assertSee('maxlength="11"', false)
            ->assertSee('pattern="09[0-9۰-۹٠-٩]{9}"', false)
            ->assertSee(route('login', ['identifier' => 'username']), false);

        $this->get(route('login', ['identifier' => 'username']))
            ->assertOk()
            ->assertSee('name="username"', false)
            ->assertSee('type="text"', false);
    }

    public function test_login_otp_screen_can_verify_code_entered_with_persian_digits(): void
    {
        $mobile = '09123334444';
        $user = User::factory()->create(['mobile' => $mobile]);

        $this->post(route('login.otp.request'), ['mobile' => $mobile])
            ->assertRedirect(route('login'))
            ->assertSessionHas('login_otp_mobile', $mobile);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('name="otp"', false)
            ->assertSee('inputmode="numeric"', false)
            ->assertSee('id="otp-resend-form"', false)
            ->assertSee('ارسال مجدد کد');

        $this->post(route('login.otp.verify'), ['mobile' => $mobile, 'otp' => '۰۰۰۰۰'])
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_mobile_and_username_password_login_paths_remain_available(): void
    {
        $mobileUser = User::factory()->create(['mobile' => '09120001122']);
        $this->post(route('login'), ['mobile' => '۰۹۱۲۰۰۰۱۱۲۲', 'password' => 'password'])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($mobileUser);

        auth()->logout();
        $usernameUser = User::factory()->create(['username' => 'testuser91']);
        $this->post(route('login'), ['username' => 'testuser91', 'password' => 'password'])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($usernameUser);
    }

    public function test_contact_numbers_with_more_or_fewer_than_eleven_digits_are_rejected(): void
    {
        foreach (['0912444556', '091244455667'] as $mobile) {
            $this->post(route('register'), ['mobile' => $mobile])->assertSessionHasErrors('mobile');
            $this->post(route('login'), ['mobile' => $mobile, 'password' => 'password'])->assertSessionHasErrors('mobile');
        }
    }
}
