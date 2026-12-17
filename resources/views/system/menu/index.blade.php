{{--
    Sidebar menu editor: groups in order, each with its pages. Labels, icons,
    order, group and visibility are editable; who sees a page is set by the
    roles holding its permission (Roles & Permissions).

    Rendered by Admin\MenuController::index(), which provides:
      $groups  Top-level menu items with children (pages), each with permission.roles
--}}
@php
    $updateUrl = route('systems.menu.update', '__ID__');
    $groupOptions = $groups->map(fn ($group) => ['id' => $group->id, 'label' => $group->label])->values();
@endphp

<x-app-layout>
    <x-slot:breadcrumb>
        <x-breadcrumb :items="[
            ['label' => 'System'],
            ['label' => 'Roles & Permissions', 'url' => route('systems.roles.index')],
            ['label' => 'Menu'],
        ]"/>
    </x-slot:breadcrumb>

    <div class="p-6 space-y-6"
         x-data="{
             item: { id: null, isGroup: false, label: '', icon: '', sort_order: 0, is_visible: true, parent_id: null },
             edit(item) { this.item = { ...item }; $dispatch('open-modal', 'edit-menu-item'); },
             get action() { return @js($updateUrl).replace('__ID__', this.item.id); },
         }">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-medium text-gray-500">Menu</h1>
                <p class="text-xs text-gray-500">The sidebar, in order. A page shows for roles that hold its permission; untick "Visible" to hide it from everyone. Icons are <a href="https://lucide.dev/icons" target="_blank" rel="noopener" class="link">Lucide</a> names.</p>
            </div>
            <x-button icon="plus" type="button" x-on:click="$dispatch('open-modal', 'create-menu-group')">New group</x-button>
        </div>

        @foreach($groups as $group)
            <div class="card space-y-3 {{ $group->is_visible ? '' : 'opacity-60' }}">
                <div class="flex items-center justify-between gap-4">
                    <div class="flex items-center gap-2">
                        <span class="text-xs text-gray-400 font-mono w-8">{{ $group->sort_order }}</span>
                        <p class="card-title">{{ $group->label }}</p>
                        @unless($group->is_visible)<span class="text-xxs uppercase text-gray-400">Hidden</span>@endunless
                    </div>
                    <div class="flex items-center gap-2">
                        <x-micro-button variant="edit" icon="edit" type="button"
                            x-on:click="edit({{ Js::from(['id' => $group->id, 'isGroup' => true, 'label' => $group->label, 'icon' => $group->icon, 'sort_order' => $group->sort_order, 'is_visible' => $group->is_visible, 'parent_id' => null]) }})">Edit</x-micro-button>
                        @if($group->children->isEmpty())
                            <form method="POST" action="{{ route('systems.menu.destroy', $group) }}" data-confirm="Delete the empty group {{ $group->label }}?" data-confirm-title="Delete group" data-confirm-button="Delete" data-confirm-variant="danger">
                                @csrf
                                @method('DELETE')
                                <x-micro-button variant="delete" icon="trash-2" type="submit">Delete</x-micro-button>
                            </form>
                        @endif
                    </div>
                </div>

                @if($group->children->isEmpty())
                    <p class="text-xs text-gray-400">No pages. Move pages here with their Edit button, or delete the group.</p>
                @else
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th class="w-12">Order</th>
                                    <th>Page</th>
                                    <th>Permission</th>
                                    <th>Shown to</th>
                                    <th class="text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($group->children as $page)
                                    <tr class="{{ $page->is_visible ? '' : 'opacity-60' }}">
                                        <td class="font-mono text-xs">{{ $page->sort_order }}</td>
                                        <td>
                                            <span class="inline-flex items-center gap-2">
                                                <i data-lucide="{{ $page->icon }}" class="w-4 h-4 text-gray-400"></i>
                                                {{ $page->label }}
                                            </span>
                                            @unless($page->is_visible)<span class="ml-1 text-xxs uppercase text-gray-400">Hidden</span>@endunless
                                            @unless(Route::has($page->route_name))<span class="ml-1 text-xxs uppercase text-red-500" title="{{ $page->route_name }}">Page missing</span>@endunless
                                        </td>
                                        <td class="font-mono text-xs text-gray-500">{{ $page->permission?->key ?? 'everyone' }}</td>
                                        <td>
                                            <div class="flex flex-wrap gap-1">
                                                @forelse($page->permission?->roles ?? [] as $role)
                                                    <x-role-badge :code="$role->code" />
                                                @empty
                                                    <span class="text-xs text-gray-400">No role</span>
                                                @endforelse
                                            </div>
                                        </td>
                                        <td class="text-right">
                                            <x-micro-button variant="edit" icon="edit" type="button"
                                                x-on:click="edit({{ Js::from(['id' => $page->id, 'isGroup' => false, 'label' => $page->label, 'icon' => $page->icon, 'sort_order' => $page->sort_order, 'is_visible' => $page->is_visible, 'parent_id' => $page->parent_id]) }})">Edit</x-micro-button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endforeach

        <x-modal name="edit-menu-item" size="sm" title="Edit menu entry">
            <form method="POST" :action="action" class="p-6 space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label for="menu_label" class="block text-sm font-medium text-gray-700">Label</label>
                    <input id="menu_label" name="label" x-model="item.label" required maxlength="50" class="form-input mt-1">
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="menu_icon" class="block text-sm font-medium text-gray-700">Icon</label>
                        <input id="menu_icon" name="icon" x-model="item.icon" required maxlength="50" pattern="[a-z0-9]+(-[a-z0-9]+)*" class="form-input mt-1 font-mono">
                    </div>
                    <div>
                        <label for="menu_order" class="block text-sm font-medium text-gray-700">Order</label>
                        <input id="menu_order" name="sort_order" type="number" min="0" max="65535" x-model="item.sort_order" required class="form-input mt-1">
                    </div>
                </div>

                <template x-if="!item.isGroup">
                    <div>
                        <label for="menu_parent" class="block text-sm font-medium text-gray-700">Group</label>
                        <select id="menu_parent" name="parent_id" x-model.number="item.parent_id" class="form-input mt-1">
                            @foreach($groupOptions as $option)
                                <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                </template>

                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="hidden" name="is_visible" value="0">
                    <input type="checkbox" name="is_visible" value="1" x-model="item.is_visible" class="rounded border-gray-300 text-primary focus:ring-primary">
                    Visible
                </label>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" class="btn btn-secondary" x-on:click="$dispatch('close-modal', 'edit-menu-item')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </x-modal>

        <x-modal name="create-menu-group" size="sm" title="New group">
            <form method="POST" action="{{ route('systems.menu.groups.store') }}" class="p-6 space-y-4">
                @csrf
                <div>
                    <label for="group_label" class="block text-sm font-medium text-gray-700">Label</label>
                    <input id="group_label" name="label" required maxlength="50" class="form-input mt-1">
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="group_icon" class="block text-sm font-medium text-gray-700">Icon</label>
                        <input id="group_icon" name="icon" value="layout-dashboard" required maxlength="50" pattern="[a-z0-9]+(-[a-z0-9]+)*" class="form-input mt-1 font-mono">
                    </div>
                    <div>
                        <label for="group_order" class="block text-sm font-medium text-gray-700">Order</label>
                        <input id="group_order" name="sort_order" type="number" min="0" max="65535" value="{{ ($groups->max('sort_order') ?? 0) + 10 }}" required class="form-input mt-1">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" class="btn btn-secondary" x-on:click="$dispatch('close-modal', 'create-menu-group')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add group</button>
                </div>
            </form>
        </x-modal>
    </div>
</x-app-layout>

{{-- TODO: None --}}
