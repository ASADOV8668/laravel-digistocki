<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhaseOneHundredNinetyThreeAdminAccessibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_shell_exposes_navigation_relationships_for_mobile_and_screen_readers(): void
    {
        $view = file_get_contents(resource_path('views/layouts/admin.blade.php'));

        $this->assertNotFalse($view);
        $this->assertStringContainsString('x-data="adminLayout()"', $view);
        $adminScript = file_get_contents(resource_path('js/admin.js'));
        $this->assertNotFalse($adminScript);
        $this->assertStringContainsString('sidebarOpen: desktop.matches', $adminScript);
        $this->assertStringContainsString('this.sidebarOpen = event.matches', $adminScript);
        $this->assertStringContainsString('toggleSidebar()', $adminScript);
        $this->assertStringContainsString('if (this.isDesktop) return;', $adminScript);
        $this->assertStringContainsString('id="admin-sidebar"', $view);
        $this->assertStringNotContainsString('<aside id="admin-sidebar" x-cloak', $view);
        $this->assertStringContainsString('role="navigation"', $view);
        $this->assertStringContainsString('aria-label="ناوبری مدیریت"', $view);
        $this->assertStringContainsString('aria-controls="admin-sidebar"', $view);
        $this->assertStringContainsString(':aria-expanded="sidebarOpen.toString()"', $view);
        $this->assertStringContainsString(':data-open="sidebarOpen.toString()"', $view);
        $this->assertStringContainsString('@click="toggleSidebar()"', $view);
        $this->assertStringContainsString('@click="closeSidebar()"', $view);
        $this->assertStringContainsString('@click="desktopCollapsed = !desktopCollapsed"', $view);
        $this->assertStringContainsString('x-ref="sidebarToggle"', $view);
        $this->assertStringContainsString('x-ref="sidebarClose"', $view);
        $this->assertStringContainsString('x-cloak', $view);
        $this->assertStringContainsString('aria-hidden="true"', $view);
    }
}
