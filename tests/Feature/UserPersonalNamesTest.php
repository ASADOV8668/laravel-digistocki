<?php

namespace Tests\Feature;

use App\Models\MobileOtp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserPersonalNamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_name_is_shown_in_the_last_name_field_and_can_be_edited(): void
    {
        $user = User::factory()->create(['name' => 'امیر محمد اسدالهی', 'first_name' => null, 'last_name' => 'امیر محمد اسدالهی']);

        $this->actingAs($user)->get(route('profile.edit'))
            ->assertOk()->assertSee('name="first_name"', false)
            ->assertSee('name="last_name"', false)->assertSee('امیر محمد اسدالهی')
            ->assertDontSee('نام خانوادگی:');

        $this->patch(route('profile.update'), [
            'first_name' => 'امیر محمد', 'last_name' => 'اسدالهی',
            'mobile' => $user->mobile, 'email' => $user->email,
        ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));

        $this->assertDatabaseHas('users', [
            'id' => $user->id, 'name' => 'امیر محمد اسدالهی',
            'first_name' => 'امیر محمد', 'last_name' => 'اسدالهی',
        ]);
        $this->get(route('profile.edit'))->assertOk()
            ->assertSee('امیر محمد اسدالهی')->assertDontSee('نام: امیر محمد');
    }

    public function test_admin_edits_the_stored_parts_without_splitting_the_legacy_name(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['name' => 'نام چند بخشی', 'first_name' => null, 'last_name' => 'نام چند بخشی']);

        $this->actingAs($admin)->get(route('admin.users.edit', $user))->assertOk()
            ->assertViewHas('firstName', '')->assertViewHas('lastName', 'نام چند بخشی');

        $this->put(route('admin.users.update', $user), [
            'first_name' => 'نام چند', 'last_name' => 'بخشی', 'mobile' => $user->mobile,
            'role' => 'user', 'is_active' => 1, 'can_post_listings' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'نام چند بخشی', 'first_name' => 'نام چند', 'last_name' => 'بخشی']);
        $this->get(route('admin.users.index'))->assertOk()
            ->assertSee('نام چند بخشی')->assertDontSee('نام خانوادگی: بخشی');
    }

    public function test_registration_saves_both_name_parts(): void
    {
        $this->post(route('register'), [
            'mobile' => '09121234567', 'name' => 'امیر محمد', 'last_name' => 'اسدالهی',
            'password' => 'StrongPass123', 'password_confirmation' => 'StrongPass123',
        ])->assertSessionHasNoErrors()->assertRedirect(route('register'));
        MobileOtp::latest()->firstOrFail()->update(['code_hash' => Hash::make('123456')]);
        $this->post(route('register.otp.verify'), ['mobile' => '09121234567', 'otp' => '123456'])
            ->assertSessionHasNoErrors()->assertRedirect(route('home'));

        $this->assertDatabaseHas('users', ['mobile' => '09121234567', 'name' => 'امیر محمد اسدالهی', 'first_name' => 'امیر محمد', 'last_name' => 'اسدالهی']);
    }
}
