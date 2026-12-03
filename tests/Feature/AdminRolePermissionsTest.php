<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminRolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_senior_administrators_can_assign_roles_and_edit_department_permissions(): void
    {
        $senior = User::factory()->create(['role' => 'admin', 'is_senior_admin' => true]);
        $admin = User::factory()->create(['role' => 'admin']);
        $account = User::factory()->create();

        $this->actingAs($admin)->get(route('admin.roles.index'))->assertForbidden();
        $this->put(route('admin.roles.update', 'technical'), ['permissions' => ['users']])->assertForbidden();
        $this->patch(route('admin.users.role.update', $account), ['role' => 'technical'])->assertForbidden();

        $this->actingAs($senior)->get(route('admin.roles.index'))->assertOk()->assertSee('تعریف نقش کاربران');
        $this->patch(route('admin.users.role.update', $account), ['role' => 'technical'])->assertRedirect();
        $account->refresh();
        $this->assertSame('technical', $account->administrationRole());
        $this->assertTrue($account->isAdmin());
        $this->assertFalse($account->isSeniorAdmin());

        $seller = User::factory()->create(['mobile' => '09123456789']);
        $this->actingAs($account)->get(route('admin.locations.index'))->assertOk();
        $this->get(route('admin.roles.index'))->assertForbidden();
        $this->get(route('admin.users.edit', $admin))->assertForbidden();
        $this->get(route('admin.settings.edit'))->assertForbidden();
        $payload = ['name' => 'فروشنده آزمایشی', 'mobile' => $seller->mobile, 'is_active' => true];
        $this->put(route('admin.users.update', $seller), $payload + ['role' => 'admin'])->assertForbidden();
        $this->put(route('admin.users.update', $seller), $payload + ['role' => 'user'])->assertRedirect(route('admin.users.index'));
        $this->assertSame('فروشنده آزمایشی', $seller->fresh()->name);

        $this->actingAs($senior)->put(route('admin.roles.update', 'technical'), ['permissions' => ['reports']])->assertRedirect();
        $this->actingAs($account)->get(route('admin.locations.index'))->assertForbidden();
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.reports.index'));
        $this->get(route('admin.reports.index'))->assertOk()->assertDontSee('تعریف نقش کاربران');
    }
}
