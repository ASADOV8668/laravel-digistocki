<?php

namespace Tests\Feature;

use Tests\TestCase;

class PhaseTwoHundredTwentySixFlowbiteDashboardTabsTest extends TestCase
{
    public function test_dashboard_listing_filters_use_accessible_flowbite_tab_states(): void
    {
        $dashboard = file_get_contents(resource_path('views/dashboard.blade.php'));

        $this->assertStringContainsString('role="tablist"', $dashboard);
        $this->assertStringContainsString('aria-label="فیلتر وضعیت آگهی‌ها"', $dashboard);
        $this->assertStringContainsString('role="tab"', $dashboard);
        $this->assertMatchesRegularExpression('/aria-selected="\{\{\s*!\s*\$status\s*\?/', $dashboard);
        $this->assertStringContainsString('id="dashboard-listings"', $dashboard);
        $this->assertStringContainsString('role="tabpanel"', $dashboard);
        $this->assertStringContainsString('focus:ring-4 focus:ring-primary/20', $dashboard);
    }

    public function test_seller_dashboard_uses_glass_surfaces_with_day_and_night_styles(): void
    {
        $dashboard = file_get_contents(resource_path('views/dashboard.blade.php'));
        $stylesheet = file_get_contents(resource_path('css/app.css'));
        $glassTokens = file_get_contents(resource_path('css/admin/design-tokens.css'));

        $this->assertStringContainsString('class="seller-dashboard ', $dashboard);
        $this->assertStringContainsString('seller-dashboard-glass', $dashboard);
        $this->assertStringContainsString('seller-dashboard-glass-action', $dashboard);
        $this->assertStringContainsString('seller-dashboard-filter-control', $dashboard);
        $this->assertStringContainsString('.seller-dashboard .seller-dashboard-glass {', $stylesheet);
        $this->assertStringContainsString("@import './admin/design-tokens.css';", $stylesheet);
        $this->assertStringContainsString('background: var(--ds-glass-bg-strong);', $stylesheet);
        $this->assertStringContainsString('box-shadow: var(--ds-glass-shadow), var(--ds-glass-inner-shadow);', $stylesheet);
        $this->assertStringContainsString('--ds-glass-bg-strong: rgba(15, 23, 42, 0.72);', $glassTokens);
        $this->assertStringContainsString('html.dark .seller-dashboard .seller-dashboard-filter-control {', $stylesheet);
        $this->assertStringContainsString('color-scheme: dark;', $stylesheet);
    }

    public function test_store_actions_are_icon_only_and_accessibly_labeled(): void
    {
        $dashboard = file_get_contents(resource_path('views/dashboard.blade.php'));

        $this->assertStringContainsString('aria-label="مشاهده فروشگاه" title="مشاهده فروشگاه"', $dashboard);
        $this->assertStringContainsString('aria-label="اشتراک‌گذاری فروشگاه" title="اشتراک‌گذاری فروشگاه"', $dashboard);
        $this->assertStringContainsString('aria-label="ویرایش اطلاعات فروشگاه" title="ویرایش اطلاعات فروشگاه"', $dashboard);
        $this->assertStringContainsString('<x-heroicon-o-eye class="h-5 w-5" />', $dashboard);
        $this->assertStringContainsString('<x-heroicon-o-share class="h-5 w-5" />', $dashboard);
        $this->assertStringContainsString('<x-heroicon-o-pencil-square class="h-5 w-5" />', $dashboard);
    }

    public function test_seller_listing_status_cards_are_a_compact_vertical_list(): void
    {
        $dashboard = file_get_contents(resource_path('views/dashboard.blade.php'));

        $this->assertStringContainsString('class="seller-dashboard-status-list space-y-2"', $dashboard);
        $this->assertStringContainsString('seller-dashboard-status-row flex items-center justify-between', $dashboard);
        $this->assertStringContainsString("'heroicon-o-clock'", $dashboard);
        $this->assertStringContainsString("'heroicon-o-check-circle'", $dashboard);
        $this->assertStringContainsString("'heroicon-o-x-circle'", $dashboard);
        $this->assertStringContainsString("'heroicon-o-banknotes'", $dashboard);
        $this->assertStringContainsString("'heroicon-o-calendar-days'", $dashboard);
        $this->assertStringContainsString('items-center gap-3', $dashboard);
        $this->assertStringContainsString('text-xl font-black leading-none {{ $color }}', $dashboard);
        $this->assertStringNotContainsString('grid grid-cols-2 gap-3 sm:grid-cols-3', $dashboard);
    }
}
