<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\ListingImportParser;
use App\Models\User;
use App\Services\ListingArchiveService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    use Concerns\InteractsWithAdminPagination;

    public function edit(User $user)
    {
        abort_if($user->isSeniorAdmin(), 403);
        $importParsers = ListingImportParser::query()->where('is_active', true)->orderBy('title')->get();
        $firstName = $user->first_name ?? '';
        $lastName = $user->last_name ?? ($user->first_name === null ? $user->name : '');

        return view('admin.users.edit', compact('user', 'importParsers', 'firstName', 'lastName'));
    }

    public function update(UpdateUserRequest $request, User $user)
    {
        abort_if($user->isSeniorAdmin(), 403);
        abort_if($request->user()->is($user) && $request->input('role') !== 'admin', 422, 'نقش حساب خودتان را نمی‌توانید حذف کنید.');
        abort_if($request->user()->is($user) && ! $request->boolean('is_active'), 422, 'حساب خودتان را نمی‌توانید غیرفعال کنید.');
        abort_if(
            $user->isSuperAdmin()
            && ! in_array($request->input('role'), ['admin', 'super_admin'], true)
            && User::query()->whereIn('role', ['admin', 'super_admin'])->count() <= 1,
            422,
            'حداقل یک مدیر ارشد باید در سیستم باقی بماند.'
        );

        $validated = $request->validated();
        abort_unless($validated['role'] === $user->administrationRole() || $request->user()->isSeniorAdmin(), 403);
        $data = collect($validated)->except(['first_name', 'last_name', 'name', 'password', 'role', 'is_active', 'can_post_listings', 'can_delete_attributes', 'listing_import_parser_id'])->all();
        $data += User::personalNameAttributes($validated['first_name'] ?? null, $validated['last_name'] ?? null, $validated['name'] ?? null);
        if (! empty($validated['password'])) {
            $data['password'] = $validated['password'];
            $data['password_set_at'] = now();
        }
        $user->update($data);
        $user->forceFill([
            ...User::attributesForAdministrationRole($validated['role']),
            'is_active' => (bool) ($validated['is_active'] ?? false),
            'can_post_listings' => (bool) ($validated['can_post_listings'] ?? false),
            'can_delete_attributes' => $request->user()->isSuperAdmin()
                && $validated['role'] === 'technical'
                && (bool) ($validated['can_delete_attributes'] ?? false),
            'listing_import_parser_id' => $validated['listing_import_parser_id'] ?? null,
        ])->save();

        return redirect()->route('admin.users.index')->with('status', 'اطلاعات کاربر به‌روزرسانی شد.');
    }

    public function destroy(Request $request, User $user, ListingArchiveService $archive): RedirectResponse|JsonResponse
    {
        abort_if($request->user()->is($user), 422, 'حساب کاربری خودتان را نمی‌توانید حذف کنید.');
        abort_if($user->isSeniorAdmin(), 403);
        abort_if($user->listings()->exists(), 422, 'این کاربر آگهی دارد و تا زمان حذف آگهی‌ها قابل حذف نیست.');
        abort_if($user->isAdmin() && User::query()->where('role', 'admin')->count() <= 1, 422, 'آخرین مدیر سیستم قابل حذف نیست.');

        $archive->removeAccount($user);

        $message = 'کاربر بدون آگهی با موفقیت حذف شد.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return redirect()->route('admin.users.index')->with('status', $message);
    }

    public function create()
    {
        $importParsers = ListingImportParser::query()->where('is_active', true)->orderBy('title')->get();

        return view('admin.users.create', compact('importParsers'));
    }

    public function store(StoreUserRequest $request)
    {
        $validated = $request->validated();
        abort_if($validated['role'] !== 'user' && ! $request->user()->isSeniorAdmin(), 403);
        $user = User::create([
            ...User::personalNameAttributes($validated['first_name'] ?? null, $validated['last_name'] ?? null, $validated['name'] ?? null),
            'mobile' => $validated['mobile'],
            'national_id' => $validated['national_id'] ?? null,
            'email' => $validated['email'] ?? null,
            'password' => $validated['password'],
            'password_set_at' => now(),
        ]);
        $user->forceFill([
            ...User::attributesForAdministrationRole($validated['role']),
            'is_active' => (bool) ($validated['is_active'] ?? false),
            'can_post_listings' => (bool) ($validated['can_post_listings'] ?? false),
            'can_delete_attributes' => $request->user()->isSuperAdmin()
                && $validated['role'] === 'technical'
                && (bool) ($validated['can_delete_attributes'] ?? false),
            'listing_import_parser_id' => $validated['listing_import_parser_id'] ?? null,
            'mobile_verified_at' => now(),
        ])->save();

        return redirect()->route('admin.users.index')->with('status', 'کاربر جدید با موفقیت ایجاد شد.');
    }

    public function index(Request $request)
    {
        $perPage = $this->adminPerPage($request);
        $perPageOptions = $this->adminPerPageOptions();
        $role = $request->input('role');
        $role = is_string($role) && in_array($role, [
            'user', 'admin', 'technical', 'accounting', 'super_admin',
        ], true) ? $role : null;
        $filter = $request->input('filter');
        $filter = is_string($filter) && in_array($filter, ['active', 'admins', 'can_post', 'sellers', 'regular'], true) ? $filter : null;
        $activeOnly = $request->input('active') === '1' || $filter === 'active';
        $sort = $request->input('sort', 'created_at');
        $sort = is_string($sort) && in_array($sort, ['name', 'created_at', 'listings'], true) ? $sort : 'created_at';
        $direction = $request->input('direction', 'desc') === 'asc' ? 'asc' : 'desc';
        $sortColumn = ['name' => 'name', 'created_at' => 'created_at', 'listings' => 'listings_count'][$sort];

        $userStats = [
            'total' => User::query()->count(),
            'active' => User::query()->where('is_active', true)->count(),
            'admins' => User::query()->where(fn (Builder $query) => $query->whereIn('role', ['admin', 'super_admin'])->orWhereIn('department_role', ['technical', 'accounting']))->count(),
            'can_post' => User::query()->where('can_post_listings', true)->count(),
            'sellers' => User::query()->whereHas('storefront')->count(),
            'regular' => User::query()->where('role', 'user')->whereDoesntHave('storefront')->count(),
        ];

        $users = User::query()
            ->withCount('listings')
            ->when($request->filled('q'), function (Builder $query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(function (Builder $search) use ($term) {
                    $search->where('name', 'like', $term)
                        ->orWhere('mobile', 'like', $term)
                        ->orWhere('email', 'like', $term);
                });
            })
            ->when($activeOnly, fn (Builder $query) => $query->where('is_active', true))
            ->when($role !== null, function (Builder $query) use ($role) {
                if ($role === 'admin') {
                    $query->whereIn('role', ['admin', 'super_admin']);
                } elseif ($role === 'super_admin') {
                    $query->where('role', $role);
                } else {
                    $attributes = User::attributesForAdministrationRole($role);
                    $query->where('role', $attributes['role']);
                    $query->where('department_role', $attributes['department_role']);
                }
            })
            ->when($filter === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($filter === 'admins', fn (Builder $query) => $query->where(fn (Builder $admins) => $admins->whereIn('role', ['admin', 'super_admin'])->orWhereIn('department_role', ['technical', 'accounting'])))
            ->when($filter === 'can_post', fn (Builder $query) => $query->where('can_post_listings', true))
            ->when($filter === 'sellers', fn (Builder $query) => $query->whereHas('storefront'))
            ->when($filter === 'regular', fn (Builder $query) => $query->where('role', 'user')->whereDoesntHave('storefront'))
            ->orderBy($sortColumn, $direction)
            ->paginate($perPage)
            ->withQueryString();
        $cardQuery = $request->only(['q', 'per_page']);

        return view('admin.users.index', compact('users', 'userStats', 'perPageOptions', 'activeOnly', 'role', 'filter', 'sort', 'direction', 'cardQuery'));
    }

    public function toggleActive(Request $request, User $user): RedirectResponse|JsonResponse
    {
        abort_if($request->user()->is($user), 422, 'حساب کاربری خودتان را نمی‌توانید غیرفعال کنید.');
        abort_if($user->isSeniorAdmin(), 403);
        $user->forceFill(['is_active' => ! $user->is_active])->save();
        $message = $user->is_active ? 'کاربر فعال شد.' : 'کاربر غیرفعال شد.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'is_active' => $user->is_active]);
        }

        return back()->with('status', $message);
    }

    public function toggleRole(Request $request, User $user): RedirectResponse|JsonResponse
    {
        abort_if($user->isSeniorAdmin(), 403);
        abort_unless($request->user()->isSeniorAdmin(), 403);
        abort_if($request->user()->is($user), 422, 'نقش حساب خودتان را نمی‌توانید تغییر دهید.');
        $data = $request->validate(['role' => ['sometimes', 'required', \Illuminate\Validation\Rule::in(array_keys(User::ADMINISTRABLE_ROLES))]]);
        $role = $data['role'] ?? ($user->isAdmin() ? 'user' : 'admin');
        abort_if($role !== 'admin' && $user->isAdmin() && User::query()->where('role', 'admin')->count() <= 1, 422, 'حداقل یک مدیر باید در سیستم باقی بماند.');

        $user->forceFill(User::attributesForAdministrationRole($role))->save();
        $message = 'نقش کاربر به «'.User::ADMINISTRABLE_ROLES[$role].'» تغییر کرد.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'role' => $user->administrationRole()]);
        }

        return back()->with('status', $message);
    }

    public function toggleListingPermission(Request $request, User $user): RedirectResponse|JsonResponse
    {
        abort_if($user->isSeniorAdmin(), 403);
        $user->forceFill(['can_post_listings' => ! $user->can_post_listings])->save();
        $message = $user->can_post_listings ? 'مجوز ثبت آگهی فعال شد.' : 'مجوز ثبت آگهی غیرفعال شد.';

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'can_post_listings' => $user->can_post_listings])
            : back()->with('status', $message);
    }

    public function toggleAttributeDeletePermission(Request $request, User $user): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->isSeniorAdmin(), 403);
        abort_if($user->isSeniorAdmin(), 403);
        abort_unless($user->isTechnicalAdmin(), 422, 'این دسترسی فقط برای مدیر فنی قابل تنظیم است.');
        $user->forceFill(['can_delete_attributes' => ! $user->can_delete_attributes])->save();
        $message = $user->can_delete_attributes ? 'دسترسی حذف ویژگی برای مدیر فنی فعال شد.' : 'دسترسی حذف ویژگی برای مدیر فنی غیرفعال شد.';

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'can_delete_attributes' => $user->can_delete_attributes])
            : back()->with('status', $message);
    }
}
