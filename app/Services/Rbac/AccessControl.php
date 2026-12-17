<?php

namespace App\Services\Rbac;

use App\Models\MenuItem;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Answers "what may this user do and see" from the database RBAC tables.
 *
 * Each role's access (role details, permission keys, visible menu) is built
 * once into a snapshot and cached under the current RBAC version. A web user's
 * snapshot is also kept in their session (key `rbac`), filled by the loading
 * screen after login, so a page costs no RBAC queries. Any change to roles,
 * grants or the menu calls bumpVersion(): snapshots are rebuilt and sessions
 * refresh on their next request. A user whose role changed refreshes too.
 *
 * Snapshot shape:
 *   version: int, role: {code, name, color, district_scoped},
 *   permissions: list<string>,
 *   menu: list<{label, icon, items: list<{label, icon, route, pattern}>}>
 */
class AccessControl
{
    /** The permission that guards the RBAC screens; ADMIN can never lose it. */
    public const MANAGE_PERMISSION = 'system.roles.manage';

    private const SESSION_KEY = 'rbac';

    /** @var array<string, array> Snapshots already resolved in this request, by role code. */
    private array $resolved = [];

    private ?int $version = null;

    /** Current RBAC version; changes whenever roles, grants or the menu change. */
    public function version(): int
    {
        return $this->version ??= (int) Cache::rememberForever(config('rbac.version_cache_key'), fn () => (int) (microtime(true) * 1000));
    }

    /** Invalidate every cached snapshot and session copy. Call after any RBAC change. */
    public function bumpVersion(): void
    {
        $next = max($this->version() + 1, (int) (microtime(true) * 1000));
        Cache::forever(config('rbac.version_cache_key'), $next);
        $this->version = $next;
        $this->resolved = [];
    }

    /**
     * The user's access snapshot: from the session when current, otherwise
     * from the role cache (and then stored in the session for web users).
     *
     * @throws \Throwable When the RBAC tables cannot be read.
     */
    public function forUser(User $user): array
    {
        $isSessionUser = $this->isSessionUser($user);

        if ($isSessionUser) {
            $stored = session(self::SESSION_KEY);

            if ($this->isCurrent($stored, $user)) {
                return $stored;
            }
        }

        $snapshot = $this->forRole($user->role);

        if ($isSessionUser) {
            session([self::SESSION_KEY => $snapshot]);
        }

        return $snapshot;
    }

    /**
     * Rebuild the user's snapshot from the database and store it in the
     * session. Used by the loading screen after login.
     *
     * @throws \Throwable When the RBAC tables cannot be read.
     */
    public function load(User $user): array
    {
        session()->forget(self::SESSION_KEY);
        Cache::forget($this->cacheKey($user->role));
        unset($this->resolved[$user->role]);

        return $this->forUser($user);
    }

    /** Whether the user's session already holds a current snapshot. */
    public function isLoaded(User $user): bool
    {
        return $this->isSessionUser($user) && $this->isCurrent(session(self::SESSION_KEY), $user);
    }

    /** Whether the user's role grants $ability. ADMIN always holds MANAGE_PERMISSION. */
    public function allows(User $user, string $ability): bool
    {
        if ($ability === self::MANAGE_PERMISSION && $user->role === Role::ADMIN) {
            return true;
        }

        return in_array($ability, $this->forUser($user)['permissions'], true);
    }

    /** Whether $ability is a permission in the catalogue (others are left to Laravel's gates). */
    public function isPermission(string $ability): bool
    {
        return array_key_exists($ability, config('rbac.permissions'));
    }

    /** Whether the user only sees data of their own district. */
    public function isDistrictScoped(User $user): bool
    {
        return (bool) ($this->forUser($user)['role']['district_scoped'] ?? false);
    }

    /** The first page in the user's menu, or null when they have none. */
    public function homeUrl(User $user): ?string
    {
        foreach ($this->forUser($user)['menu'] as $group) {
            foreach ($group['items'] as $item) {
                return route($item['route']);
            }
        }

        return null;
    }

    /**
     * All roles, for badges and pickers, cached under the RBAC version.
     *
     * @return Collection<string, array{code: string, name: string, color: string}> Keyed by code.
     */
    public function roles(): Collection
    {
        $rows = Cache::remember('rbac:roles:'.$this->version(), now()->addDay(), fn () => Role::orderBy('name')
            ->get(['code', 'name', 'color'])
            ->map(fn (Role $role) => $role->only(['code', 'name', 'color']))
            ->all());

        return collect($rows)->keyBy('code');
    }

    /** The cached snapshot of one role (empty access when the role does not exist). */
    public function forRole(string $code): array
    {
        return $this->resolved[$code] ??= Cache::remember($this->cacheKey($code), now()->addDay(), fn () => $this->build($code));
    }

    private function build(string $code): array
    {
        $role = Role::where('code', $code)->first();

        $permissions = $role
            ? DB::table('permission_role')
                ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
                ->where('permission_role.role_id', $role->id)
                ->pluck('permissions.key')
                ->all()
            : [];

        if ($code === Role::ADMIN && ! in_array(self::MANAGE_PERMISSION, $permissions, true)) {
            $permissions[] = self::MANAGE_PERMISSION;
        }

        return [
            'version' => $this->version(),
            'role' => [
                'code' => $code,
                'name' => $role->name ?? $code,
                'color' => $role->color ?? 'gray',
                'district_scoped' => (bool) ($role->district_scoped ?? false),
            ],
            'permissions' => array_values($permissions),
            'menu' => $this->buildMenu($permissions),
        ];
    }

    /**
     * Visible groups and the pages in them the permissions allow, in order.
     * Pages whose route no longer exists are skipped; empty groups are dropped.
     */
    private function buildMenu(array $permissions): array
    {
        $rows = MenuItem::with('permission:id,key')->orderBy('sort_order')->orderBy('id')->get();
        $pages = $rows->whereNotNull('parent_id')->groupBy('parent_id');
        $menu = [];

        foreach ($rows->whereNull('parent_id')->where('is_visible', true) as $group) {
            $items = collect($pages->get($group->id, []))
                ->filter(fn (MenuItem $page) => $page->is_visible
                    && $page->route_name
                    && Route::has($page->route_name)
                    && (! $page->permission || in_array($page->permission->key, $permissions, true)))
                ->map(fn (MenuItem $page) => [
                    'label' => $page->label,
                    'icon' => $page->icon,
                    'route' => $page->route_name,
                    'pattern' => $page->active_pattern ?: $page->route_name,
                ])
                ->values()
                ->all();

            if ($items) {
                $menu[] = ['label' => $group->label, 'icon' => $group->icon, 'items' => $items];
            }
        }

        return $menu;
    }

    private function isCurrent(mixed $stored, User $user): bool
    {
        return is_array($stored)
            && ($stored['version'] ?? null) === $this->version()
            && ($stored['role']['code'] ?? null) === $user->role;
    }

    private function isSessionUser(User $user): bool
    {
        $request = request();

        return $request->hasSession() && $request->user()?->is($user);
    }

    private function cacheKey(string $code): string
    {
        return "rbac:role:{$code}:".$this->version();
    }
}

// TODO: None
