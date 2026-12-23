<?php

namespace Tests\Feature;

use Tests\TestCase;

class PhaseTwoHundredTwentyFourFlowbitePublicNavigationTest extends TestCase
{
    public function test_public_navigation_uses_one_accessible_drawer_controller_and_active_states(): void
    {
        $sidebar = file_get_contents(resource_path('views/components/sidebar.blade.php'));
        $topBar = file_get_contents(resource_path('views/components/top-bar.blade.php'));
        $bottomNav = file_get_contents(resource_path('views/components/bottom-nav.blade.php'));
        $stylesheet = file_get_contents(resource_path('css/app.css'));
        $javascript = file_get_contents(resource_path('js/app.js'));

        $this->assertStringContainsString('data-public-drawer data-open="false"', $sidebar);
        $this->assertStringContainsString('role="dialog"', $sidebar);
        $this->assertStringContainsString("publicDrawer.setAttribute('aria-modal', 'true')", $javascript);
        $this->assertStringContainsString('data-public-drawer-toggle', $topBar);
        $this->assertStringContainsString('aria-expanded="false"', $topBar);
        $this->assertStringContainsString("routeIs('profile.*')", $sidebar);
        $this->assertStringNotContainsString("routeIs('profile.*')", $topBar);
        $this->assertStringContainsString("routeIs('notifications.*')", $topBar);
        $this->assertStringContainsString('MutationObserver(syncPublicDrawerToggle)', $javascript);
        $this->assertStringContainsString('window.addEventListener(\'pageshow\', resetPublicDrawer)', $javascript);
        $this->assertStringContainsString('window.addEventListener(\'pagehide\', resetPublicDrawer)', $javascript);
        $this->assertStringContainsString('publicDrawerToggle?.focus({ preventScroll: true })', $javascript);
        $this->assertStringContainsString('!publicDrawer.contains(link)', $javascript);
        $this->assertStringNotContainsString('Close the public drawer before navigating', $javascript);
        $this->assertStringContainsString("publicDrawer.dataset.open = 'false'", $javascript);
        $this->assertStringContainsString("publicDrawer.dataset.open = 'true'", $javascript);
        $this->assertStringContainsString('data-public-drawer-backdrop', $javascript);
        $this->assertStringNotContainsString('data-drawer-show="public-sidebar"', $topBar);
        $this->assertStringContainsString('overflow-x: clip', $stylesheet);
        $this->assertStringContainsString('aria-current="page"', $bottomNav);
        $this->assertStringContainsString('h-16 w-[calc(100%-1.5rem)]', $bottomNav);
        $this->assertStringContainsString('h-5 w-5 group-hover:text-primary', $bottomNav);
        $this->assertStringContainsString('min-height: 44px', $stylesheet);
        $this->assertStringContainsString(".public-bottom-navigation > div > a[aria-current='page']", $stylesheet);
        $this->assertStringContainsString('#public-sidebar nav > a', $stylesheet);
        $this->assertStringContainsString('#public-sidebar {', $stylesheet);
        $this->assertStringContainsString('--public-sidebar-edge-offset: max(0px, calc(50vw - 14rem))', $stylesheet);
        $this->assertStringContainsString("#public-sidebar[data-open='true']", $stylesheet);
        $this->assertStringContainsString('transform: translate3d(calc(100% + var(--public-sidebar-edge-offset)), 0, 0)', $stylesheet);
        $this->assertStringContainsString('@media (max-width: 448px)', $stylesheet);
        $this->assertStringContainsString("#public-sidebar[data-open='true'] { transform: translate3d(0, 0, 0); }", $stylesheet);
        $this->assertStringContainsString('transform: translate3d(100%, 0, 0)', $stylesheet);
        $this->assertStringContainsString('background: rgb(255 255 255 / 0.12)', $stylesheet);
        $this->assertStringContainsString('html.dark #public-sidebar', $stylesheet);
        $this->assertStringContainsString('background: rgb(2 6 23 / 0.28)', $stylesheet);
        $this->assertStringContainsString('0 0 12px rgb(235 7 63 / 0.075)', $stylesheet);
        $this->assertStringContainsString('0 0 14px rgb(255 127 158 / 0.16)', $stylesheet);
        $this->assertStringContainsString("#public-sidebar nav > a[aria-current='page']", $stylesheet);
        $this->assertStringContainsString("data-sidebar-active-tone=\"admin\"", $sidebar);
        $this->assertStringContainsString('class="sidebar-label"', $sidebar);
        $this->assertStringContainsString('#public-sidebar nav > a:hover > .sidebar-label', $stylesheet);
        $this->assertStringContainsString('color: #eb073f;', $stylesheet);
        $this->assertStringContainsString("#public-sidebar nav > a[data-sidebar-active-tone='admin']:hover > .sidebar-label", $stylesheet);
        $this->assertStringContainsString('color: #7c3aed;', $stylesheet);
        $this->assertStringContainsString('color: #c084fc;', $stylesheet);
    }
}
