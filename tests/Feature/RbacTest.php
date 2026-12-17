<?php

/**
 * Database RBAC: roles, permissions and the menu (config/rbac.php installed
 * by rbac:sync), the dashboard middleware, the loading screen after login,
 * and the Roles & Permissions and Menu screens.
 */

use App\Models\MenuItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Rbac\AccessControl;
use Illuminate\Support\Facades\Schema;

function rbacUser(string $role, ?string $name = null): User
{
    static $n = 0;
    $n++;

    return User::forceCreate([
        'name' => $name ?? "{$role} user {$n}", 'email' => "rbac{$n}@example.test", 'username' => "rbac{$n}",
        'password' => bcrypt('password'), 'role' => $role, 'status' => 'ACTIVE',
    ]);
}

function grant(string $roleCode, string ...$keys): void
{
    $role = Role::where('code', $roleCode)->firstOrFail();
    $role->permissions()->syncWithoutDetaching(Permission::whereIn('key', $keys)->pluck('id'));
    app(AccessControl::class)->bumpVersion();
}

test('the migration installs the catalogue and today\'s access', function () {
    expect(Permission::count())->toBe(count(config('rbac.permissions')))
        ->and(Role::where('is_system', true)->pluck('code')->sort()->values()->all())->toBe(['ADMIN', 'CSA', 'SUPERVISOR'])
        ->and(Role::where('code', 'SUPERVISOR')->value('district_scoped'))->toBeTrue()
        ->and(Role::where('code', 'CSA')->first()->permissions()->count())->toBe(0)
        ->and(MenuItem::whereNull('parent_id')->count())->toBe(4);

    $admin = rbacUser('ADMIN');
    $it = rbacUser('IT');
    $supervisor = rbacUser('SUPERVISOR');
    $commercial = rbacUser('COMMERCIAL');

    expect($admin->can('system.roles.manage'))->toBeTrue()
        ->and($it->can('system.users.view'))->toBeTrue()
        ->and($it->can('system.users.edit'))->toBeFalse()
        ->and($it->can('system.roles.manage'))->toBeFalse()
        ->and($supervisor->can('readings.csas.view'))->toBeTrue()
        ->and($supervisor->can('readings.meter-readings.verify'))->toBeTrue()
        ->and($supervisor->can('management.cycles.view'))->toBeFalse()
        ->and($commercial->can('management.zones.manage'))->toBeTrue()
        ->and($commercial->can('management.zones.delete'))->toBeFalse();
});

test('running rbac:sync again changes nothing an admin set', function () {
    Role::where('code', 'IT')->first()->permissions()->detach();
    MenuItem::where('key', 'users')->update(['label' => 'People', 'is_visible' => false]);

    $this->artisan('rbac:sync')->assertSuccessful();

    expect(Role::where('code', 'IT')->first()->permissions()->count())->toBe(0)
        ->and(MenuItem::where('key', 'users')->first()->only(['label', 'is_visible']))->toBe(['label' => 'People', 'is_visible' => false])
        ->and(Permission::count())->toBe(count(config('rbac.permissions')));
});

test('routes are guarded by permissions', function () {
    $supervisor = rbacUser('SUPERVISOR');
    $it = rbacUser('IT');

    $this->actingAs($supervisor)->get(route('readings.csas.index'))->assertOk();
    $this->actingAs($supervisor)->get(route('systems.users.index'))->assertForbidden()->assertSee('have access to this page', false);
    $this->actingAs($it)->get(route('systems.users.index'))->assertOk();
    $this->actingAs($it)->get(route('systems.roles.index'))->assertForbidden();

    // An action without the permission goes back with a message.
    $this->actingAs($it)->from(route('systems.users.index'))
        ->delete(route('systems.users.destroy', $supervisor))
        ->assertRedirect(route('systems.users.index'))
        ->assertSessionHas('error', 'Insufficient permissions.');
    expect(User::find($supervisor->id))->not->toBeNull();
});

test('a role without dashboard permissions is logged out', function () {
    $csa = rbacUser('CSA');

    $this->actingAs($csa)->get(route('readings.csas.index'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('login');

    $this->assertGuest();
});

test('the sidebar comes from the database and follows permissions', function () {
    $admin = rbacUser('ADMIN');
    $supervisor = rbacUser('SUPERVISOR');

    $this->actingAs($admin)->get(route('readings.csas.index'))
        ->assertSee('Roles &amp; Permissions', false)
        ->assertSee(route('systems.users.index'), false);

    $this->actingAs($supervisor)->get(route('readings.csas.index'))
        ->assertDontSee(route('systems.users.index'), false)
        ->assertSee(route('readings.meter-readings.index'), false);

    // A renamed or hidden page shows on the next request (version bump).
    $csas = MenuItem::where('key', 'csas')->first();
    $this->actingAs($admin)->put(route('systems.menu.update', $csas), [
        'label' => 'Field Agents', 'icon' => 'users', 'sort_order' => 5, 'is_visible' => 1, 'parent_id' => $csas->parent_id,
    ])->assertSessionHas('success');

    $this->actingAs($supervisor)->get(route('readings.meter-readings.index'))->assertSee('Field Agents');

    $issues = MenuItem::where('key', 'issues')->first();
    $this->actingAs($admin)->put(route('systems.menu.update', $issues), [
        'label' => $issues->label, 'icon' => $issues->icon, 'sort_order' => $issues->sort_order, 'is_visible' => 0, 'parent_id' => $issues->parent_id,
    ]);

    $this->actingAs($supervisor)->get(route('readings.meter-readings.index'))->assertDontSee(route('readings.issues.index').'"', false);
});

test('granting a permission takes effect on the next request', function () {
    $supervisor = rbacUser('SUPERVISOR');
    $admin = rbacUser('ADMIN');

    $this->actingAs($supervisor)->get(route('management.zones.index'))->assertForbidden();

    $role = Role::where('code', 'SUPERVISOR')->first();
    $ids = $role->permissions()->pluck('permissions.id')->push(Permission::where('key', 'management.zones.view')->value('id'));

    $this->actingAs($admin)->put(route('systems.roles.permissions', $role), ['permissions' => $ids->all()])->assertSessionHas('success');

    $this->actingAs($supervisor)->get(route('management.zones.index'))->assertOk();
});

test('admins create custom roles, and users can hold them', function () {
    $admin = rbacUser('ADMIN');

    $this->actingAs($admin)->post(route('systems.roles.store'), [
        'code' => 'AREA_MANAGER', 'name' => 'Area Manager', 'color' => 'teal', 'district_scoped' => 1,
        'copy_from' => Role::where('code', 'SUPERVISOR')->value('id'),
    ])->assertRedirect();

    $role = Role::where('code', 'AREA_MANAGER')->first();
    expect($role->district_scoped)->toBeTrue()
        ->and($role->permissions()->count())->toBe(Role::where('code', 'SUPERVISOR')->first()->permissions()->count());

    $manager = rbacUser('AREA_MANAGER');
    $this->actingAs($manager)->get(route('readings.csas.index'))->assertOk()->assertSee('Area Manager');

    $this->actingAs($admin)->post(route('systems.roles.store'), ['code' => 'bad code', 'name' => 'X', 'color' => 'gray'])
        ->assertSessionHasErrors('code');
});

test('system roles and roles in use cannot be deleted', function () {
    $admin = rbacUser('ADMIN');
    $custom = Role::create(['code' => 'TEMP', 'name' => 'Temp', 'color' => 'gray']);
    $holder = rbacUser('TEMP');

    $this->actingAs($admin)->delete(route('systems.roles.destroy', Role::where('code', 'SUPERVISOR')->first()))->assertSessionHas('error');
    $this->actingAs($admin)->delete(route('systems.roles.destroy', $custom))->assertSessionHas('error');

    $holder->forceFill(['role' => 'IT'])->save();
    $this->actingAs($admin)->delete(route('systems.roles.destroy', $custom))->assertSessionHas('success');

    expect(Role::where('code', 'TEMP')->exists())->toBeFalse()
        ->and(Role::where('code', 'SUPERVISOR')->exists())->toBeTrue();
});

test('the Administrator role always keeps the roles screen', function () {
    $admin = rbacUser('ADMIN');
    $role = Role::where('code', 'ADMIN')->first();

    $this->actingAs($admin)->put(route('systems.roles.permissions', $role), ['permissions' => []]);

    expect($role->permissions()->pluck('key')->all())->toBe(['system.roles.manage']);
    $this->actingAs($admin)->get(route('systems.roles.index'))->assertOk();
});

test('login goes through the loading screen to the page asked for', function () {
    $supervisor = rbacUser('SUPERVISOR');

    $this->get(route('readings.csas.index'))->assertRedirect(route('login'));

    $this->post(route('login'), ['login' => $supervisor->username, 'password' => 'password'])
        ->assertRedirect(route('access.loading', ['next' => route('readings.csas.index')]));

    $this->get(route('access.loading', ['next' => route('readings.csas.index')]))
        ->assertOk()
        ->assertSee('Loading...')
        ->assertSee('Failed to load dashboard');

    $this->postJson(route('access.load'), ['next' => route('readings.csas.index')])
        ->assertOk()
        ->assertJson(['redirect' => route('readings.csas.index')]);

    // Without a target: the first page in the user's menu; other sites are ignored.
    $this->postJson(route('access.load'), ['next' => 'https://example.com/steal'])
        ->assertJson(['redirect' => route('dashboard.dashboard.index')]);
});

test('a role with no dashboard access is signed out by the loading screen', function () {
    $this->actingAs(rbacUser('CSA'))->postJson(route('access.load'))
        ->assertOk()
        ->assertJson(['redirect' => route('login')]);

    $this->assertGuest();
});

test('when access cannot be loaded the failure screen is shown', function () {
    $admin = rbacUser('ADMIN');

    Schema::drop('permission_role');
    app(AccessControl::class)->bumpVersion();

    $this->actingAs($admin)->get(route('readings.csas.index'))
        ->assertStatus(503)
        ->assertSee('Failed to load dashboard')
        ->assertSee('Retry');

    $this->actingAs($admin)->postJson(route('access.load'))->assertStatus(503);
});

test('a view-only role opens every page it has and sees no action buttons', function () {
    $role = Role::create(['code' => 'AUDITOR', 'name' => 'Auditor', 'color' => 'gray']);
    $role->permissions()->sync(Permission::where('key', 'like', '%.view')->pluck('id'));
    app(AccessControl::class)->bumpVersion();
    $auditor = rbacUser('AUDITOR');

    $pages = collect(app(AccessControl::class)->forRole('AUDITOR')['menu'])->flatMap(fn ($group) => $group['items'])->pluck('route');
    expect($pages)->toContain('systems.flags.index')->not->toContain('systems.roles.index');

    foreach ($pages as $page) {
        $response = $this->actingAs($auditor)->get(route($page));
        expect($response->status())->toBe(200);

        foreach (['New Device', 'New Code', 'Import file', 'Run Flag Evaluation', 'New Rule', 'Schedule Sync', 'Bulk Assign', 'Add New Zone', 'Save All Changes', 'Allow download'] as $action) {
            expect(str_contains($response->getContent(), $action))->toBeFalse("{$page} shows \"{$action}\"");
        }
    }
});

test('the roles and menu screens render', function () {
    $admin = rbacUser('ADMIN');

    $this->actingAs($admin)->get(route('systems.roles.index'))->assertOk()->assertSee('Customer Service Agent');
    $this->actingAs($admin)->get(route('systems.roles.edit', Role::where('code', 'ADMIN')->first()))
        ->assertOk()
        ->assertSee('system.roles.manage')
        ->assertSee('Always kept by Administrator');
    $this->actingAs($admin)->get(route('systems.menu.index'))->assertOk()->assertSee('Balance Sync');
});

// TODO: None
