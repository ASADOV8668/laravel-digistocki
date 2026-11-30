<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AdminPriorityModules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdministrativeRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_senior_and_technical_roles_have_the_expected_capabilities(): void
    {
        $senior = User::factory()->create(['role' => 'super_admin']);
        $technical = User::factory()->create(['role' => 'technical_admin']);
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
}
