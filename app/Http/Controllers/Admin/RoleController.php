<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Rbac\AccessControl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * System Admin → Roles & Permissions: create, edit and delete roles and
 * choose each role's permissions. Guarded by system.roles.manage.
 *
 * - A role's code is fixed once created (users.role stores it).
 * - System roles (ADMIN, SUPERVISOR, CSA) cannot be deleted, and their
 *   district scope follows config/rbac.php.
 * - A role still held by users cannot be deleted.
 * - ADMIN always keeps system.roles.manage, so this screen cannot be locked.
 * Every change bumps the RBAC version, so users' menus and access refresh on
 * their next request.
 */
class RoleController extends Controller
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditLogService $auditLog,
    ) {}

    public function index(): View
    {
        $userCounts = User::select('role', DB::raw('COUNT(*) as total'))->groupBy('role')->pluck('total', 'role');

        $roles = Role::withCount('permissions')->orderByDesc('is_system')->orderBy('name')->get()
            ->each(fn (Role $role) => $role->users_count = (int) ($userCounts[$role->code] ?? 0));

        return view('system.roles.index', [
            'roles' => $roles,
            'colors' => config('rbac.colors'),
            'permissionTotal' => Permission::count(),
        ]);
    }

    /**
     * Create a role, optionally starting with another role's permissions.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Z][A-Z0-9_]*$/', Rule::unique('roles', 'code')],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'color' => ['required', Rule::in(config('rbac.colors'))],
            'district_scoped' => ['boolean'],
            'copy_from' => ['nullable', 'exists:roles,id'],
        ], [
            'code.regex' => 'Use capital letters, digits and underscores, starting with a letter (e.g. AREA_MANAGER).',
        ]);

        $role = DB::transaction(function () use ($validated) {
            $role = Role::create([
                'code' => $validated['code'],
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'color' => $validated['color'],
                'district_scoped' => (bool) ($validated['district_scoped'] ?? false),
                'is_system' => false,
            ]);

            if (! empty($validated['copy_from'])) {
                $role->permissions()->sync(Role::find($validated['copy_from'])->permissions()->pluck('permissions.id'));
            }

            return $role;
        });

        $this->access->bumpVersion();
        $this->auditLog->log('CREATE', "Role {$role->code} created", ['role_id' => $role->id, 'copied_from' => $validated['copy_from'] ?? null]);

        return redirect()->route('systems.roles.edit', $role)->with('success', "Role {$role->name} created. Choose its permissions below.");
    }

    /**
     * The role's details and its permission checklist, grouped like the menu.
     */
    public function edit(Role $role): View
    {
        return view('system.roles.edit', [
            'role' => $role,
            'colors' => config('rbac.colors'),
            'groups' => Permission::orderBy('sort_order')->get()->groupBy('group'),
            'granted' => $role->permissions()->pluck('permissions.id')->all(),
            'userCount' => User::where('role', $role->code)->count(),
            'lockedPermission' => $role->code === Role::ADMIN ? AccessControl::MANAGE_PERMISSION : null,
        ]);
    }

    /**
     * Update name, description, colour and (for non-system roles) district scope.
     */
    public function update(Request $request, Role $role): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'color' => ['required', Rule::in(config('rbac.colors'))],
            'district_scoped' => ['boolean'],
        ]);

        if ($role->is_system) {
            unset($validated['district_scoped']);
        } else {
            $validated['district_scoped'] = $request->boolean('district_scoped');
        }

        $role->update($validated);

        $this->access->bumpVersion();
        $this->auditLog->log('UPDATE', "Role {$role->code} updated", ['role_id' => $role->id, 'changes' => $role->getChanges()]);

        return back()->with('success', "Role {$role->name} saved.");
    }

    /**
     * Replace the role's permissions with the ticked ones.
     */
    public function updatePermissions(Request $request, Role $role): RedirectResponse
    {
        $validated = $request->validate([
            'permissions' => ['array'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ]);

        $ids = collect($validated['permissions'] ?? [])->map(fn ($id) => (int) $id);

        if ($role->code === Role::ADMIN) {
            $ids->push(Permission::where('key', AccessControl::MANAGE_PERMISSION)->value('id'));
        }

        $before = $role->permissions()->pluck('permissions.key');
        $role->permissions()->sync($ids->filter()->unique()->values());
        $after = $role->permissions()->pluck('permissions.key');

        $this->access->bumpVersion();
        $this->auditLog->log('UPDATE', "Permissions of role {$role->code} changed", [
            'role_id' => $role->id,
            'added' => $after->diff($before)->values()->all(),
            'removed' => $before->diff($after)->values()->all(),
        ]);

        return back()->with('success', "Permissions of {$role->name} saved.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        if ($role->is_system) {
            return back()->with('error', "{$role->name} is a system role and cannot be deleted.");
        }

        $users = User::where('role', $role->code)->count();

        if ($users > 0) {
            return back()->with('error', "{$role->name} is held by {$users} user(s). Move them to another role first.");
        }

        $role->delete();

        $this->access->bumpVersion();
        $this->auditLog->log('DELETE', "Role {$role->code} deleted", ['role_id' => $role->id]);

        return redirect()->route('systems.roles.index')->with('success', "Role {$role->name} deleted.");
    }
}

// TODO: None
