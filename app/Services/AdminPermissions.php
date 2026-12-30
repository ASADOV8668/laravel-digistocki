<?php

namespace App\Services;

use App\Models\User;

class AdminPermissions
{
    public const AREAS = [
        'users' => 'کاربران',
        'storefronts' => 'فروشگاه‌ها',
        'locations' => 'استان‌ها و شهرها',
        'reports' => 'گزارش‌ها',
        'media' => 'رسانه‌ها',
        'listing-imports' => 'ایمپورت آگهی',
        'listings' => 'آگهی‌ها',
        'catalog' => 'کاتالوگ و ویژگی‌ها',
        'search' => 'مدیریت جستجو',
    ];

    private const LANDING_ROUTES = [
        'listings' => 'admin.listings.index',
        'users' => 'admin.users.index',
        'storefronts' => 'admin.storefronts.index',
        'locations' => 'admin.locations.index',
        'reports' => 'admin.reports.index',
        'media' => 'admin.media.index',
        'listing-imports' => 'admin.listing-imports.index',
        'catalog' => 'admin.brands.index',
        'search' => 'admin.search.index',
    ];

    public function __construct(private SystemOptions $options) {}

    public function forDepartment(string $role): array
    {
        if (! in_array($role, ['technical', 'accounting'], true)) {
            return [];
        }

        $defaults = $role === 'technical' ? array_keys(self::AREAS) : [];
        $saved = json_decode((string) $this->options->get('admin_permissions_'.$role), true);

        return is_array($saved) ? array_values(array_intersect(array_keys(self::AREAS), $saved)) : $defaults;
    }

    public function allows(User $user, string $area): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($area === 'roles') {
            return $user->isSeniorAdmin();
        }

        if ($user->isAdmin()) {
            return true;
        }

        $areas = $this->forDepartment($user->administrationRole());

        return $areas !== [] && (in_array($area, $areas, true) || $area === 'notifications');
    }

    public function landingRoute(User $user): string
    {
        if ($user->isAdmin() || ($this->allows($user, 'listings') && $this->allows($user, 'users') && $this->allows($user, 'reports'))) {
            return 'admin.dashboard';
        }

        foreach (self::LANDING_ROUTES as $area => $route) {
            if ($this->allows($user, $area)) {
                return $route;
            }
        }

        return 'home';
    }

    public static function areaForRoute(string $route): string
    {
        if (str_starts_with($route, 'admin.price-lists.')) {
            return 'listing-imports';
        }
        if (str_starts_with($route, 'admin.listings.import.')) {
            return 'listing-imports';
        }
        if ($route === 'admin.users.search') {
            return 'listings';
        }
        if (in_array($route, ['admin.users.role.update', 'admin.users.toggle-role'], true)) {
            return 'roles';
        }

        $area = explode('.', $route)[1] ?? '';

        if (in_array($area, ['brands', 'phone-models', 'phone-series', 'attributes'], true)) {
            return 'catalog';
        }
        if (in_array($area, ['search'], true)) {
            return 'search';
        }

        return $area;
    }
}
