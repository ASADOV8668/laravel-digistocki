<?php

namespace App\Http\Middleware;

use App\Services\AdminPermissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminRouteArea
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = (string) ($request->route()?->getName() ?? '');
        if ($route === 'admin.dashboard') {
            return $next($request);
        }

        $area = AdminPermissions::areaForRoute($route);
        abort_unless($area !== '' && app(AdminPermissions::class)->allows($request->user(), $area), 403);

        return $next($request);
    }
}
