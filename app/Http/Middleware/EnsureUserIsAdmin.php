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
        abort_unless($actor?->canAccessAdminArea(AdminPermissions::areaForRoute($name)), 403);

        $target = $route?->parameter('user');
        if ($name === 'admin.users.edit' && $target instanceof User) {
            $this->authorizeAccountManagement($actor, $target);
        }
        if ($target instanceof User && in_array($name, [
            'admin.users.update', 'admin.users.destroy', 'admin.users.toggle-active', 'admin.users.toggle-listing-permission',
            'admin.users.role.update', 'admin.users.toggle-role',
        ], true)) {
            return DB::transaction(function () use ($target, $route, $actor, $next, $request): Response {
                $locked = User::query()->lockForUpdate()->findOrFail($target->id);
                $this->authorizeAccountManagement($actor, $locked);
                $route->setParameter('user', $locked);

                return $next($request);
            });
        }

        return $next($request);
    }

    private function authorizeAccountManagement(User $actor, User $target): void
    {
        // Regular admins may edit profile fields for department admins. The
        // controller still prevents changing their role; senior accounts
        // remain fully protected.
        $isProfileUpdate = request()->routeIs('admin.users.update');
        abort_if($target->isSeniorAdmin() || (! $isProfileUpdate && $target->administrationRole() !== 'user' && ! $actor->isSeniorAdmin()), 403);
    }
}
