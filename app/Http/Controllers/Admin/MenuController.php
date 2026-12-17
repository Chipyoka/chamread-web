<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MenuItem;
use App\Services\AuditLogService;
use App\Services\Rbac\AccessControl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * System Admin → Menu: rename, re-icon, reorder, regroup and hide sidebar
 * entries, and add or remove groups. Guarded by system.roles.manage.
 *
 * Pages come from config/rbac.php, tied to a route and a permission, so they
 * can be hidden but not added or deleted here. Who sees a page is decided by
 * the roles holding its permission. Every change bumps the RBAC version.
 */
class MenuController extends Controller
{
    private const ICON_RULE = ['required', 'string', 'max:50', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/'];

    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditLogService $auditLog,
    ) {}

    public function index(): View
    {
        return view('system.menu.index', [
            'groups' => MenuItem::whereNull('parent_id')
                ->with(['children.permission.roles:id,code'])
                ->orderBy('sort_order')->orderBy('id')
                ->get(),
        ]);
    }

    public function storeGroup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:50'],
            'icon' => self::ICON_RULE,
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
        ]);

        $group = MenuItem::create($validated + ['key' => 'group-'.Str::slug($validated['label']).'-'.Str::lower(Str::random(6))]);

        $this->access->bumpVersion();
        $this->auditLog->log('CREATE', "Menu group {$group->label} created", ['menu_item_id' => $group->id]);

        return back()->with('success', "Group {$group->label} added.");
    }

    /**
     * Update a group (label, icon, order, visibility) or a page (the same,
     * plus the group it sits in).
     */
    public function update(Request $request, MenuItem $menuItem): RedirectResponse
    {
        $rules = [
            'label' => ['required', 'string', 'max:50'],
            'icon' => self::ICON_RULE,
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_visible' => ['boolean'],
        ];

        if (! $menuItem->isGroup()) {
            $rules['parent_id'] = ['required', Rule::exists('menu_items', 'id')->whereNull('parent_id')];
        }

        $validated = $request->validate($rules);
        $validated['is_visible'] = $request->boolean('is_visible');

        $menuItem->update($validated);

        $this->access->bumpVersion();
        $this->auditLog->log('UPDATE', "Menu entry {$menuItem->label} updated", ['menu_item_id' => $menuItem->id, 'changes' => $menuItem->getChanges()]);

        return back()->with('success', "{$menuItem->label} saved.");
    }

    /**
     * Delete an empty group. Pages cannot be deleted; hide them instead.
     */
    public function destroy(MenuItem $menuItem): RedirectResponse
    {
        if (! $menuItem->isGroup()) {
            return back()->with('error', 'Pages cannot be deleted. Untick "Visible" to hide one.');
        }

        if ($menuItem->children()->exists()) {
            return back()->with('error', "Move the pages out of {$menuItem->label} before deleting it.");
        }

        $menuItem->delete();

        $this->access->bumpVersion();
        $this->auditLog->log('DELETE', "Menu group {$menuItem->label} deleted", ['menu_item_id' => $menuItem->id]);

        return back()->with('success', "Group {$menuItem->label} deleted.");
    }
}

// TODO: None
