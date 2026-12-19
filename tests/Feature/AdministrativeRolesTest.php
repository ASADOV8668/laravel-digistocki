<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AdminPriorityModules;
use App\Services\SystemOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdministrativeRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_senior_and_technical_roles_have_the_expected_capabilities(): void
    {
        $senior = User::factory()->create(['role' => 'super_admin']);
        $technical = User::factory()->create(['role' => 'user', 'department_role' => 'technical']);
        $modules = app(AdminPriorityModules::class);

        $this->assertTrue($senior->isSeniorAdmin());
        $this->assertSame('admin', $senior->administrationRole());
        $this->assertSame('مدیر ارشد', $senior->administrationRoleLabel());
        $this->assertTrue($modules->allows($senior, 'finance'));
        $this->assertTrue($modules->allows($senior, 'listing-packages'));

        $this->assertFalse($technical->isSeniorAdmin());
        $this->assertSame('technical', $technical->administrationRole());
        $this->assertSame('مدیر فنی', $technical->administrationRoleLabel());
    }

    public function test_legacy_technical_role_is_converted_to_department_permissions(): void
    {
        $technical = User::factory()->create(['role' => 'technical_admin']);
        $existing = User::factory()->create(['role' => 'user', 'department_role' => 'technical']);
        $migration = require database_path('migrations/2026_12_20_000100_merge_legacy_technical_role.php');
        $migration->up();

        $this->assertSame('user', $technical->refresh()->role);
        $this->assertSame('technical', $technical->department_role);
        $this->assertSame('technical', $existing->refresh()->department_role);
        $this->assertArrayNotHasKey('technical_admin', User::ADMINISTRABLE_ROLES);
        app(SystemOptions::class)->set('admin_permissions_technical', json_encode(['reports']));
        $this->assertTrue($technical->canAccessAdminArea('reports'));
        $this->assertFalse($technical->canAccessAdminArea('users'));
    }

    public function test_senior_admin_can_be_changed_between_legacy_and_explicit_senior_roles(): void
    {
        $senior = User::factory()->create(['role' => 'admin']);
        $actor = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($actor)
            ->put(route('admin.users.update', $senior), [
                'name' => $senior->name,
                'mobile' => $senior->mobile,
                'email' => $senior->email,
                'role' => 'super_admin',
                'is_active' => 1,
                'can_post_listings' => 1,
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertSame('super_admin', $senior->refresh()->role);
    }

    public function test_department_admin_is_redirected_from_dashboard_to_an_allowed_area(): void
    {
        $technical = User::factory()->create([
            'role' => 'user',
            'department_role' => 'technical',
        ]);

        app(SystemOptions::class)->set('admin_permissions_technical', json_encode(['reports']));

        $this->actingAs($technical)
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.reports.index'));
    }
}
