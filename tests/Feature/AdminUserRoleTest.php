<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\SellerStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_and_regular_user_cards_filter_by_store_ownership(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $seller = User::factory()->create(['role' => 'user']);
        $applicant = User::factory()->create(['role' => 'user']);
        $regular = User::factory()->create(['role' => 'user']);
        SellerStore::create(['user_id' => $seller->id, 'slug' => 'seller-card', 'name' => 'Store', 'approval_status' => 'approved']);
        SellerStore::create(['user_id' => $applicant->id, 'slug' => 'applicant-card', 'name' => 'Pending', 'approval_status' => 'pending']);

        $this->actingAs($admin)->get(route('admin.users.index', ['filter' => 'sellers']))
            ->assertOk()->assertViewHas('userStats', fn ($stats) => $stats['sellers'] === 2 && $stats['regular'] === 1)
            ->assertViewHas('users', fn ($users) => $users->total() === 2 && collect($users->items())->every(fn ($user) => in_array($user->id, [$seller->id, $applicant->id], true)));
        $this->get(route('admin.users.index', ['filter' => 'regular']))
            ->assertOk()->assertViewHas('users', fn ($users) => $users->total() === 1 && $users->items()[0]->is($regular));
    }

    public function test_only_senior_admin_can_assign_department_and_system_roles(): void
    {
        $senior = User::factory()->create(['role' => 'admin', 'is_senior_admin' => true]);
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $route = route('admin.users.role.update', $user);

        $this->actingAs($admin)->patch($route, ['role' => 'technical'])->assertForbidden();
        $this->actingAs($senior)->get(route('admin.users.index'))->assertOk()
            ->assertSee('مدیر فنی')->assertSee('مدیر حسابداری')->assertSee('مدیر سیستم');

        foreach (['technical', 'accounting', 'admin', 'user'] as $role) {
            $this->patch($route, ['role' => $role])->assertRedirect();
            $this->assertSame($role, $user->fresh()->administrationRole());
            $this->assertSame($role === 'admin', $user->fresh()->isAdmin());
        }

        $this->patch($route, ['role' => 'senior'])->assertSessionHasErrors('role');
        $this->assertFalse($user->fresh()->isSeniorAdmin());
    }

    public function test_super_admin_counts_as_remaining_admin_when_demoting_last_regular_admin(): void
    {
        $senior = User::factory()->create(['role' => 'super_admin', 'is_senior_admin' => true]);
        $lastRegularAdmin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($senior)
            ->patch(route('admin.users.role.update', $lastRegularAdmin), ['role' => 'technical'])
            ->assertRedirect();

        $this->assertSame('technical', $lastRegularAdmin->fresh()->administrationRole());
        $this->assertTrue($senior->fresh()->isSeniorAdmin());
    }

    public function test_summary_cards_link_to_filtered_user_lists(): void
    {
        $senior = User::factory()->create(['role' => 'admin', 'is_senior_admin' => true, 'is_active' => true]);
        $systemAdmin = User::factory()->create(['role' => 'admin', 'is_active' => false]);
        User::factory()->create(['name' => 'حساب نمونه', 'is_active' => true]);
        User::factory()->create(['name' => 'حساب نمونه غیرفعال', 'is_active' => false]);

        $this->actingAs($senior)->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee(route('admin.users.index', ['active' => '1']))
            ->assertSee(route('admin.users.index', ['role' => 'admin']))
            ->assertViewHas('users', fn ($users) => $users->total() === 4);

        $this->get(route('admin.users.index', ['active' => '1', 'q' => 'حساب نمونه', 'per_page' => 25]))
            ->assertOk()
            ->assertSee('aria-current="true"', false)
            ->assertSee(route('admin.users.index', ['q' => 'حساب نمونه', 'per_page' => 25]))
            ->assertViewHas('users', fn ($users) => $users->total() === 1 && $users->items()[0]->is_active);

        $this->get(route('admin.users.index', ['role' => 'admin']))
            ->assertOk()
            ->assertViewHas('users', fn ($users) => $users->total() === 2
                && collect($users->items())->contains(fn ($user) => $user->is($senior))
                && collect($users->items())->contains(fn ($user) => $user->is($systemAdmin)))
            ->assertViewHas('userStats', fn ($stats) => $stats['admins'] === 2);
    }

    public function test_regular_admin_cannot_change_role_using_general_edit_form(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['mobile' => '09121234567', 'department_role' => 'technical']);
        $data = ['name' => 'نام جدید', 'mobile' => $user->mobile, 'role' => 'accounting', 'is_active' => true];

        $this->actingAs($admin)->put(route('admin.users.update', $user), $data)->assertForbidden();
        $this->put(route('admin.users.update', $user), [...$data, 'role' => 'technical'])->assertRedirect();
        $this->assertSame('technical', $user->fresh()->administrationRole());
        $this->assertSame('نام جدید', $user->fresh()->name);
        $this->actingAs($user->fresh())->get(route('admin.dashboard'))->assertOk();
    }
}
