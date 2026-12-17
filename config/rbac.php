<?php

/**
 * Role-based access control catalogue.
 *
 * The database (roles, permissions, permission_role, menu_items) is the source
 * of truth at runtime and is managed under System Admin → Roles & Permissions.
 * This file only defines what the code knows about, and is applied by
 * `php artisan rbac:sync` (also run by the RBAC migration):
 *
 * - permissions: every ability the code checks (routes `can:`, `@can`,
 *   Gate::allows). Sync adds new ones and refreshes their labels; it never
 *   removes a permission an admin has granted.
 * - roles: created when missing, never changed afterwards. System roles cannot
 *   be deleted because code depends on them (CSA is the mobile app role).
 * - defaults: which roles get a permission when that permission is first
 *   created. They reproduce the access the hardcoded checks gave before RBAC.
 * - menu: sidebar groups and pages, created when missing by key; an admin's
 *   later edits (label, icon, order, group, visibility) are kept.
 */
$staff = ['SUPERVISOR', 'ADMIN', 'IT', 'COMMERCIAL'];
$office = ['ADMIN', 'IT', 'COMMERCIAL'];
$system = ['ADMIN', 'IT'];

return [

    /*
     * Cache key holding the RBAC version. Any change to roles, grants or the
     * menu bumps it, so cached role snapshots and users' sessions reload.
     */
    'version_cache_key' => 'rbac:version',

    /*
     * Badge colours an admin can choose for a role (see <x-role-badge>).
     */
    'colors' => ['gray', 'red', 'orange', 'yellow', 'green', 'teal', 'blue', 'indigo', 'purple', 'pink'],

    'roles' => [
        ['code' => 'ADMIN', 'name' => 'Administrator', 'color' => 'red', 'system' => true, 'description' => 'Full access, including roles and permissions.'],
        ['code' => 'IT', 'name' => 'IT', 'color' => 'purple', 'system' => false, 'description' => 'System administration.'],
        ['code' => 'SUPERVISOR', 'name' => 'Supervisor', 'color' => 'blue', 'system' => true, 'district_scoped' => true, 'description' => 'Field supervision; sees only their district.'],
        ['code' => 'COMMERCIAL', 'name' => 'Commercial', 'color' => 'yellow', 'system' => false, 'description' => 'Billing, cycles and ERP.'],
        ['code' => 'TECHNICAL', 'name' => 'Technical', 'color' => 'orange', 'system' => false, 'description' => 'Technical dashboards.'],
        ['code' => 'MD', 'name' => 'Managing Director', 'color' => 'indigo', 'system' => false, 'description' => null],
        ['code' => 'FINANCE', 'name' => 'Finance', 'color' => 'green', 'system' => false, 'description' => null],
        ['code' => 'HR', 'name' => 'Human Resources', 'color' => 'pink', 'system' => false, 'description' => null],
        ['code' => 'OTHER', 'name' => 'Other', 'color' => 'gray', 'system' => false, 'description' => null],
        ['code' => 'CSA', 'name' => 'Customer Service Agent', 'color' => 'teal', 'system' => true, 'description' => 'Captures readings with the mobile app; no dashboard access.'],
    ],

    /*
     * key => [group, label, description, default roles]
     */
    'permissions' => [
        'dashboard.overview.view' => ['Dashboards', 'Overview dashboard', null, [...$staff, 'TECHNICAL']],
        'dashboard.supervisor.view' => ['Dashboards', 'Supervisor dashboard', null, $staff],
        'dashboard.technical.view' => ['Dashboards', 'Technical dashboard', null, [...$staff, 'TECHNICAL']],
        'dashboard.performance.view' => ['Dashboards', 'Performance dashboard', null, $office],
        'search.use' => ['Dashboards', 'Global search', 'Search accounts and CSAs from the top bar.', $staff],

        'readings.meter-readings.view' => ['Readings', 'View meter readings', null, $staff],
        'readings.meter-readings.export' => ['Readings', 'Export meter readings', null, $staff],
        'readings.meter-readings.review' => ['Readings', 'Request re-reads and resolve readings', null, $staff],
        'readings.meter-readings.verify' => ['Readings', 'Verify flagged readings', null, ['ADMIN', 'SUPERVISOR']],
        'readings.unmetered.view' => ['Readings', 'View unmetered captures', 'Includes their export.', $staff],
        'readings.issues.view' => ['Readings', 'View field issues', null, $staff],
        'readings.issues.export' => ['Readings', 'Export field issues', null, $office],
        'readings.issues.update' => ['Readings', 'Complete field issues', null, $system],
        'readings.accounts.view' => ['Readings', 'View customer accounts', 'Includes the single-account export.', $staff],
        'readings.accounts.edit' => ['Readings', 'Create, edit and delete customer accounts', null, $staff],
        'readings.accounts.export' => ['Readings', 'Export customer accounts', null, $office],
        'readings.csas.view' => ['Readings', 'View CSAs', 'Includes their readings, accounts and pending downloads.', $staff],
        'readings.csas.create' => ['Readings', 'Create CSAs', null, $system],
        'readings.csas.edit' => ['Readings', 'Edit CSAs', null, $system],
        'readings.csas.delete' => ['Readings', 'Delete CSAs', null, $system],
        'readings.csas.assign' => ['Readings', 'Assign CSAs to zones', 'Includes bulk assignment.', $staff],
        'readings.districts.view' => ['Readings', 'View districts', 'Includes district exports.', $office],

        'management.erp.view' => ['Management', 'View ERP imports', null, $office],
        'management.erp.manage' => ['Management', 'Upload ERP templates and export readings', null, $office],
        'management.cycles.view' => ['Management', 'View billing cycles', null, $office],
        'management.cycles.manage' => ['Management', 'Create and change billing cycles', 'Create, edit, open/close, upload and download switches, deadlines.', $office],
        'management.zones.view' => ['Management', 'View zones', null, $office],
        'management.zones.manage' => ['Management', 'Create, edit and import zones', null, $office],
        'management.zones.delete' => ['Management', 'Delete zones', null, $system],
        'management.reports.view' => ['Management', 'View reports', null, $office],

        'system.users.view' => ['System Admin', 'View users', null, $system],
        'system.users.create' => ['System Admin', 'Create users', null, $system],
        'system.users.edit' => ['System Admin', 'Edit, suspend and activate users', null, ['ADMIN']],
        'system.users.delete' => ['System Admin', 'Delete users', null, ['ADMIN']],
        'system.mrc.view' => ['System Admin', 'View meter reading codes', null, $system],
        'system.mrc.manage' => ['System Admin', 'Create and edit meter reading codes', null, ['ADMIN']],
        'system.mrc.delete' => ['System Admin', 'Delete meter reading codes', null, $system],
        'system.devices.view' => ['System Admin', 'View devices', null, $system],
        'system.devices.manage' => ['System Admin', 'Create, edit and delete devices', null, $system],
        'system.flags.view' => ['System Admin', 'View flags and rules', null, $system],
        'system.flags.manage' => ['System Admin', 'Manage flags and rules', 'Includes running the evaluation.', $system],
        'system.balance-sync.view' => ['System Admin', 'View balance sync runs', 'Includes the run export.', $system],
        'system.balance-sync.manage' => ['System Admin', 'Schedule, pause and resume balance sync', null, $system],
        'system.roles.manage' => ['System Admin', 'Manage roles, permissions and the menu', 'Always kept by the Administrator role.', ['ADMIN']],
    ],

    /*
     * Sidebar: groups in order, each with pages in order. `key` identifies a
     * group or page across syncs; `pattern` marks the page active.
     */
    'menu' => [
        ['key' => 'dashboards', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'items' => [
            ['key' => 'overview', 'label' => 'Overview', 'icon' => 'layout-dashboard', 'route' => 'dashboard.dashboard.index', 'pattern' => 'dashboard.dashboard.*', 'permission' => 'dashboard.overview.view'],
            ['key' => 'supervisor', 'label' => 'Supervisor', 'icon' => 'hard-hat', 'route' => 'dashboard.supervisor.index', 'pattern' => 'dashboard.supervisor.*', 'permission' => 'dashboard.supervisor.view'],
            ['key' => 'technical', 'label' => 'Technical', 'icon' => 'wrench', 'route' => 'dashboard.technical.index', 'pattern' => 'dashboard.technical.*', 'permission' => 'dashboard.technical.view'],
            ['key' => 'performance', 'label' => 'Performance', 'icon' => 'chart-no-axes-combined', 'route' => 'dashboard.performance.index', 'pattern' => 'dashboard.performance.*', 'permission' => 'dashboard.performance.view'],
        ]],
        ['key' => 'readings', 'label' => 'Readings', 'icon' => 'layout-dashboard', 'items' => [
            ['key' => 'meter-readings', 'label' => 'Meter Readings', 'icon' => 'list-todo', 'route' => 'readings.meter-readings.index', 'pattern' => 'readings.meter-readings.*', 'permission' => 'readings.meter-readings.view'],
            ['key' => 'unmetered', 'label' => 'Unmetered', 'icon' => 'droplets', 'route' => 'readings.unmetered.index', 'pattern' => 'readings.unmetered.*', 'permission' => 'readings.unmetered.view'],
            ['key' => 'issues', 'label' => 'Field Issues', 'icon' => 'octagon-alert', 'route' => 'readings.issues.index', 'pattern' => 'readings.issues.*', 'permission' => 'readings.issues.view'],
            ['key' => 'accounts', 'label' => 'Accounts', 'icon' => 'file-text', 'route' => 'readings.accounts.index', 'pattern' => 'readings.accounts.*', 'permission' => 'readings.accounts.view'],
            ['key' => 'csas', 'label' => 'CSAs', 'icon' => 'users', 'route' => 'readings.csas.index', 'pattern' => 'readings.csas.*', 'permission' => 'readings.csas.view'],
            ['key' => 'districts', 'label' => 'Districts', 'icon' => 'house', 'route' => 'readings.districts.index', 'pattern' => 'readings.districts.*', 'permission' => 'readings.districts.view'],
        ]],
        ['key' => 'management', 'label' => 'Management', 'icon' => 'layout-dashboard', 'items' => [
            ['key' => 'erp', 'label' => 'ERP', 'icon' => 'layers', 'route' => 'management.erp.index', 'pattern' => 'management.erp.*', 'permission' => 'management.erp.view'],
            ['key' => 'cycles', 'label' => 'Billing Cycles', 'icon' => 'calendar', 'route' => 'management.cycles.index', 'pattern' => 'management.cycles.*', 'permission' => 'management.cycles.view'],
            ['key' => 'zones', 'label' => 'Zones', 'icon' => 'map', 'route' => 'management.zones.index', 'pattern' => 'management.zones.*', 'permission' => 'management.zones.view'],
            ['key' => 'reports', 'label' => 'Reports', 'icon' => 'file-text', 'route' => 'management.analytics.index', 'pattern' => 'management.analytics.*', 'permission' => 'management.reports.view'],
        ]],
        ['key' => 'system', 'label' => 'System Admin', 'icon' => 'layout-dashboard', 'items' => [
            ['key' => 'users', 'label' => 'Users', 'icon' => 'users', 'route' => 'systems.users.index', 'pattern' => 'systems.users.*', 'permission' => 'system.users.view'],
            ['key' => 'roles', 'label' => 'Roles & Permissions', 'icon' => 'shield-check', 'route' => 'systems.roles.index', 'pattern' => 'systems.roles.*', 'permission' => 'system.roles.manage'],
            ['key' => 'menu', 'label' => 'Menu', 'icon' => 'list', 'route' => 'systems.menu.index', 'pattern' => 'systems.menu.*', 'permission' => 'system.roles.manage'],
            ['key' => 'mrc', 'label' => 'MRC', 'icon' => 'sliders-horizontal', 'route' => 'systems.mrc.index', 'pattern' => 'systems.mrc.*', 'permission' => 'system.mrc.view'],
            ['key' => 'devices', 'label' => 'Devices', 'icon' => 'smartphone', 'route' => 'systems.devices.index', 'pattern' => 'systems.devices.*', 'permission' => 'system.devices.view'],
            ['key' => 'flags', 'label' => 'Flags', 'icon' => 'flag', 'route' => 'systems.flags.index', 'pattern' => 'systems.flags.*', 'permission' => 'system.flags.view'],
            ['key' => 'balance-sync', 'label' => 'Balance Sync', 'icon' => 'wallet', 'route' => 'systems.balance-sync.index', 'pattern' => 'systems.balance-sync.*', 'permission' => 'system.balance-sync.view'],
        ]],
    ],
];

// TODO: None
