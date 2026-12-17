<?php

namespace App\Services\Rbac;

use App\Models\MenuItem;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

/**
 * Applies the catalogue in config/rbac.php to the database. Safe to run any
 * number of times: it only adds what is missing and refreshes code-owned
 * fields, so admins' changes survive.
 *
 * - Permissions: added when missing; group, label, description and order follow the config.
 * - Roles: added when missing; only the system flags are enforced on existing roles.
 * - Grants: a role gets a permission's default grant only when one of the two is new.
 * - Menu: groups and pages added when missing; a page's route, active pattern and
 *   permission follow the config, while label, icon, order, group and visibility stay as edited.
 * - ADMIN always holds system.roles.manage.
 */
class RbacSync
{
    public function __construct(private readonly AccessControl $access) {}

    /**
     * @return array{permissions: int, roles: int, grants: int, menu: int} Rows created.
     */
    public function sync(): array
    {
        $created = ['permissions' => 0, 'roles' => 0, 'grants' => 0, 'menu' => 0];

        DB::transaction(function () use (&$created) {
            [$permissionIds, $newPermissions] = $this->syncPermissions();
            [$roleIds, $newRoles] = $this->syncRoles();
            $created['permissions'] = count($newPermissions);
            $created['roles'] = count($newRoles);
            $created['grants'] = $this->grantDefaults($permissionIds, $roleIds, $newPermissions, $newRoles);
            $created['menu'] = $this->syncMenu($permissionIds);
        });

        $this->access->bumpVersion();

        return $created;
    }

    /**
     * @return array{0: array<string, int>, 1: list<string>} Ids by key, and keys created now.
     */
    private function syncPermissions(): array
    {
        $existing = Permission::pluck('id', 'key')->all();
        $new = [];
        $order = 0;

        foreach (config('rbac.permissions') as $key => [$group, $name, $description]) {
            $attributes = ['group' => $group, 'name' => $name, 'description' => $description, 'sort_order' => $order++];

            if (isset($existing[$key])) {
                Permission::whereKey($existing[$key])->update($attributes);

                continue;
            }

            $existing[$key] = Permission::create(['key' => $key] + $attributes)->id;
            $new[] = $key;
        }

        return [$existing, $new];
    }

    /**
     * @return array{0: array<string, int>, 1: list<string>} Ids by code, and codes created now.
     */
    private function syncRoles(): array
    {
        $existing = Role::pluck('id', 'code')->all();
        $new = [];

        foreach (config('rbac.roles') as $role) {
            $flags = ['is_system' => $role['system'], 'district_scoped' => $role['district_scoped'] ?? false];

            if (isset($existing[$role['code']])) {
                // Code depends on these, so the config wins over edits.
                if ($role['system']) {
                    Role::whereKey($existing[$role['code']])->update($flags);
                }

                continue;
            }

            $existing[$role['code']] = Role::create([
                'code' => $role['code'], 'name' => $role['name'], 'color' => $role['color'], 'description' => $role['description'],
            ] + $flags)->id;
            $new[] = $role['code'];
        }

        return [$existing, $new];
    }

    /**
     * @param  array<string, int>  $permissionIds
     * @param  array<string, int>  $roleIds
     * @param  list<string>  $newPermissions
     * @param  list<string>  $newRoles
     * @return int Grants added.
     */
    private function grantDefaults(array $permissionIds, array $roleIds, array $newPermissions, array $newRoles): int
    {
        $rows = [];

        foreach (config('rbac.permissions') as $key => [, , , $roles]) {
            foreach ($roles as $code) {
                if (isset($roleIds[$code]) && (in_array($key, $newPermissions, true) || in_array($code, $newRoles, true))) {
                    $rows[] = ['role_id' => $roleIds[$code], 'permission_id' => $permissionIds[$key]];
                }
            }
        }

        if (isset($roleIds[Role::ADMIN])) {
            $rows[] = ['role_id' => $roleIds[Role::ADMIN], 'permission_id' => $permissionIds[AccessControl::MANAGE_PERMISSION]];
        }

        return $rows ? DB::table('permission_role')->insertOrIgnore($rows) : 0;
    }

    /**
     * @param  array<string, int>  $permissionIds
     * @return int Menu rows created.
     */
    private function syncMenu(array $permissionIds): int
    {
        $existing = MenuItem::all()->keyBy('key');
        $created = 0;

        foreach (config('rbac.menu') as $groupIndex => $group) {
            $groupRow = $existing->get($group['key']) ?? tap(MenuItem::create([
                'key' => $group['key'], 'label' => $group['label'], 'icon' => $group['icon'], 'sort_order' => ($groupIndex + 1) * 10,
            ]), function () use (&$created) {
                $created++;
            });

            foreach ($group['items'] as $itemIndex => $item) {
                $codeOwned = [
                    'route_name' => $item['route'],
                    'active_pattern' => $item['pattern'],
                    'permission_id' => $permissionIds[$item['permission']],
                ];

                if ($row = $existing->get($item['key'])) {
                    $row->update($codeOwned);

                    continue;
                }

                MenuItem::create([
                    'key' => $item['key'], 'parent_id' => $groupRow->id, 'label' => $item['label'], 'icon' => $item['icon'],
                    'sort_order' => ($itemIndex + 1) * 10,
                ] + $codeOwned);
                $created++;
            }
        }

        return $created;
    }
}

// TODO: None
