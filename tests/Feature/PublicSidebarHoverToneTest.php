<?php

namespace Tests\Feature;

use Tests\TestCase;

class PublicSidebarHoverToneTest extends TestCase
{
    public function test_light_mode_uses_purple_for_admin_icon_and_red_for_listings_icon_on_hover(): void
    {
        $sidebar = file_get_contents(resource_path('views/components/sidebar.blade.php'));
        $stylesheet = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('data-sidebar-active-tone="admin"', $sidebar);
        $this->assertStringContainsString('data-sidebar-active-tone="listings"', $sidebar);
        $this->assertStringContainsString("html:not(.dark) #public-sidebar nav > a[data-sidebar-active-tone='admin']:hover > svg", $stylesheet);
        $this->assertStringContainsString("html:not(.dark) #public-sidebar nav > a[data-sidebar-active-tone='listings']:hover > svg", $stylesheet);
        $this->assertStringContainsString('color: #7c3aed;', $stylesheet);
        $this->assertStringContainsString('color: #eb073f;', $stylesheet);
    }
}
