<?php

namespace App\View\Components;

use App\Services\Rbac\AccessControl;
use Illuminate\View\Component;

/**
 * The dashboard sidebar. Its groups and pages come from the database
 * (menu_items, managed under System Admin → Menu) filtered by the user's
 * permissions, via the access snapshot loaded at login (AccessControl).
 */
class Sidebar extends Component
{
    /**
     * @var list<array{name: string, icon: string, hasActiveChild: bool, children: list<array{name: string, icon: string, href: string, active: bool}>}>
     */
    public array $groups = [];

    public function __construct(AccessControl $access)
    {
        $user = auth()->user();

        if (! $user) {
            return;
        }

        foreach ($access->forUser($user)['menu'] as $group) {
            $children = array_map(fn (array $item) => [
                'name' => $item['label'],
                'icon' => $item['icon'],
                'href' => route($item['route']),
                'active' => request()->routeIs($item['pattern']),
            ], $group['items']);

            $this->groups[] = [
                'name' => $group['label'],
                'icon' => $group['icon'],
                'children' => $children,
                'hasActiveChild' => collect($children)->contains('active', true),
            ];
        }
    }

    public function render()
    {
        return view('components.sidebar');
    }
}

// TODO: None
