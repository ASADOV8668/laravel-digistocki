<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create(['mobile' => '09121234567']);

        $response = $this->post('/login', [
            'login' => $user->mobile,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('home'));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create(['mobile' => '09129876543']);

        $this->post('/login', [
            'login' => $user->mobile,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_password_step_allows_changing_the_mobile_number(): void
    {
        $user = User::factory()->create(['mobile' => '09121234567']);

        $this->post(route('login'), ['mobile' => $user->mobile])
            ->assertRedirect(route('login'));

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('تغییر شماره موبایل')
            ->assertSee(route('login', ['change' => 1]), false);

        $this->get(route('login', ['change' => 1]))
            ->assertOk()
            ->assertSee('شماره تماس')
            ->assertDontSee('ورود با رمز عبور');
    }

    public function test_unregistered_mobile_is_kept_when_redirected_to_registration(): void
    {
        $mobile = '09121112233';

        $this->post(route('login'), ['mobile' => $mobile])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['mobile' => 'شماره در سامانه ثبت نشده، ابتدا ثبت نام کنید.'])
            ->assertSessionHasInput('mobile', $mobile);
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}
