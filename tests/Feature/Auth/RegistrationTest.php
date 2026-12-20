<?php

namespace Tests\Feature\Auth;

use App\Models\MobileOtp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200)->assertSee('رمز عبور باید حداقل ۸ کاراکتر باشد.');
    }

    public function test_new_users_can_register(): void
    {
        $this->post('/register', ['mobile' => '09121234567'])->assertRedirect(route('register'));
        MobileOtp::latest()->firstOrFail()->update(['code_hash' => Hash::make('123456')]);
        $this->post(route('register.otp.verify'), ['mobile' => '09121234567', 'otp' => '123456'])->assertRedirect(route('register'));
        $response = $this->post('/register', ['name' => 'Test User']);

        $this->assertAuthenticated();
        $response->assertRedirect(route('home'));
    }

    public function test_registration_accepts_eight_matching_characters_without_complexity_requirements(): void
    {
        $profile = [
            'mobile' => '09121234567', 'name' => 'Test', 'last_name' => 'User',
            'password' => 'abcdefgh', 'password_confirmation' => 'abcdefgh',
        ];

        $this->post('/register', [...$profile, 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        $this->post('/register', [...$profile, 'password_confirmation' => 'different'])
            ->assertSessionHasErrors('password');
        $this->post('/register', $profile)->assertSessionHasNoErrors();
        MobileOtp::latest()->firstOrFail()->update(['code_hash' => Hash::make('123456')]);
        $this->post(route('register.otp.verify'), ['mobile' => '09121234567', 'otp' => '123456']);
        $this->assertAuthenticated();
        $this->assertTrue(Hash::check('abcdefgh', auth()->user()->password));
    }

    public function test_verified_registration_also_accepts_eight_matching_characters(): void
    {
        $this->withSession(['registration_mobile_verified' => '09121234567'])
            ->post('/register', [
                'name' => 'Test', 'last_name' => 'User', 'username' => 'testuser',
                'password' => 'abcdefgh', 'password_confirmation' => 'abcdefgh',
            ])->assertSessionHasNoErrors();
        $this->assertAuthenticated();
        $this->assertTrue(Hash::check('abcdefgh', auth()->user()->password));
    }
}
