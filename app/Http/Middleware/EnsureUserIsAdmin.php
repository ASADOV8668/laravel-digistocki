<?php

namespace App\Http\Middleware;

use App\Services\AdminPermissions;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $name = $route?->getName() ?? '';
        $actor = $request->user();
        $canEnterDashboard = $name === 'admin.dashboard'
            && $actor
            && ($actor->isAdmin() || in_array($actor->administrationRole(), ['technical', 'accounting'], true));

        abort_unless($canEnterDashboard || $actor?->canAccessAdminArea(AdminPermissions::areaForRoute($name)), 403);

        $target = $route?->parameter('user');
        if ($name === 'admin.users.edit' && $target instanceof User) {
            $this->authorizeAccountManagement($actor, $target);
        }
        if ($target instanceof User && in_array($name, [
            'admin.users.update', 'admin.users.destroy', 'admin.users.toggle-active', 'admin.users.toggle-listing-permission',
            'admin.users.role.update', 'admin.users.toggle-role', 'admin.users.toggle-attribute-delete-permission',
        ], true)) {
            return DB::transaction(function () use ($name, $target, $route, $actor, $next, $request): Response {
                $locked = User::query()->lockForUpdate()->findOrFail($target->id);
                if (! ($name === 'admin.users.toggle-active' && $locked->is($actor))) {
                    $this->authorizeAccountManagement($actor, $locked, $request);
                }
                $route->setParameter('user', $locked);

                return $next($request);
            });
        }

        return $next($request);
    }

    private function authorizeAccountManagement(User $actor, User $target, ?Request $request = null): void
    {
        abort_if($target->isSeniorAdmin(), 403);

        if ($target->administrationRole() !== 'user' && ! $actor->isSeniorAdmin()) {
            $sameRoleUpdate = $request?->routeIs('admin.users.update')
                && $request->input('role') === $target->administrationRole();

            abort_unless($sameRoleUpdate, 403);
        }
    }
}
