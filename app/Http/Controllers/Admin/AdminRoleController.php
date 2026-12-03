<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminPermissions;
use App\Services\SystemOptions;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminRoleController extends Controller
{
    public function index(Request $request, AdminPermissions $permissions)
    {
        abort_unless($request->user()?->isSeniorAdmin(), 403);

        $query = $request->string('q')->trim()->toString();
        $users = User::query()->where('is_senior_admin', false)
            ->when($query !== '', fn ($users) => $users->where(fn ($search) => $search
                ->where('name', 'like', '%'.$query.'%')->orWhere('mobile', 'like', '%'.$query.'%')))
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('admin.users.roles', [
            'users' => $users,
            'areas' => AdminPermissions::AREAS,
            'departments' => array_intersect_key(User::ADMINISTRABLE_ROLES, array_flip(['technical', 'accounting'])),
            'permissions' => $permissions,
        ]);
    }

    public function update(Request $request, string $department, SystemOptions $options)
    {
        abort_unless($request->user()?->isSeniorAdmin(), 403);

        abort_unless(in_array($department, ['technical', 'accounting'], true), 404);
        $data = $request->validate([
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(array_keys(AdminPermissions::AREAS))],
        ]);
        $options->set('admin_permissions_'.$department, json_encode(array_values($data['permissions'] ?? [])));

        return back()->with('status', 'دسترسی‌های نقش ذخیره شد.');
    }
}
