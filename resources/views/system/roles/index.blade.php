{{--
    Roles & Permissions: every role with its users and permission counts,
    and a modal to add a role.

    Rendered by Admin\RoleController::index(), which provides:
      $roles            Roles with permissions_count and users_count
      $colors           Badge colours a role may use (config rbac.colors)
      $permissionTotal  Number of permissions in the catalogue
--}}
<x-app-layout>
    <x-slot:breadcrumb>
        <x-breadcrumb :items="[
            ['label' => 'System'],
            ['label' => 'Roles & Permissions'],
        ]"/>
    </x-slot:breadcrumb>

    <div class="p-6 space-y-6">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-medium text-gray-500">Roles &amp; Permissions</h1>
                <p class="text-xs text-gray-500">A user holds one role; the role's permissions decide which pages and actions they get. Changes apply on the user's next page load.</p>
            </div>

            <div class="flex items-center gap-2">
                <x-button variant="outline" icon="list" :href="route('systems.menu.index')">Menu</x-button>
                <x-button icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'create-role')">New role</x-button>
            </div>
        </div>

        <div class="card">
            <x-table-search placeholder="Search roles..." />

            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Role</th>
                            <th>Code</th>
                            <th class="text-right">Users</th>
                            <th class="text-right">Permissions</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($roles as $role)
                            <tr>
                                <td>
                                    <x-role-badge :code="$role->code" />
                                    @if($role->is_system)
                                        <span class="ml-1 text-xxs uppercase text-gray-400" title="Code depends on this role; it cannot be deleted.">System</span>
                                    @endif
                                    @if($role->district_scoped)
                                        <span class="ml-1 text-xxs uppercase text-amber-600" title="Users with this role only see their own district.">Own district</span>
                                    @endif
                                </td>
                                <td class="font-mono text-xs">{{ $role->code }}</td>
                                <td class="text-right">{{ number_format($role->users_count) }}</td>
                                <td class="text-right">{{ $role->permissions_count }} / {{ $permissionTotal }}</td>
                                <td class="text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        <x-micro-button variant="edit" icon="edit" :href="route('systems.roles.edit', $role)">Edit</x-micro-button>

                                        @unless($role->is_system)
                                            <form method="POST" action="{{ route('systems.roles.destroy', $role) }}"
                                                  data-confirm="Delete the role {{ $role->name }}? Users must be moved to another role first."
                                                  data-confirm-title="Delete role" data-confirm-button="Delete" data-confirm-variant="danger">
                                                @csrf
                                                @method('DELETE')
                                                <x-micro-button variant="delete" icon="trash-2" type="submit" :disabled="$role->users_count > 0"
                                                    :title="$role->users_count > 0 ? 'Held by ' . $role->users_count . ' user(s)' : null">Delete</x-micro-button>
                                            </form>
                                        @endunless
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <x-modal name="create-role" size="md" title="New role" subtitle="Choose its permissions on the next screen." :show="$errors->any()">
        <form method="POST" action="{{ route('systems.roles.store') }}" class="p-6 space-y-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="role_name" class="block text-sm font-medium text-gray-700">Name</label>
                    <input id="role_name" name="name" value="{{ old('name') }}" required maxlength="100" class="form-input mt-1" placeholder="Area Manager">
                    <x-input-error :messages="$errors->get('name')" class="mt-1" />
                </div>
                <div>
                    <label for="role_code" class="block text-sm font-medium text-gray-700">Code</label>
                    <input id="role_code" name="code" value="{{ old('code') }}" required maxlength="50" pattern="[A-Z][A-Z0-9_]*"
                           x-data x-on:input="$el.value = $el.value.toUpperCase().replace(/[^A-Z0-9_]/g, '_')"
                           class="form-input mt-1 font-mono" placeholder="AREA_MANAGER">
                    <p class="mt-1 text-xxs text-gray-400">Stored on users; cannot be changed later.</p>
                    <x-input-error :messages="$errors->get('code')" class="mt-1" />
                </div>
            </div>

            <div>
                <label for="role_description" class="block text-sm font-medium text-gray-700">Description</label>
                <input id="role_description" name="description" value="{{ old('description') }}" maxlength="500" class="form-input mt-1">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="role_color" class="block text-sm font-medium text-gray-700">Badge colour</label>
                    <select id="role_color" name="color" class="form-input mt-1">
                        @foreach($colors as $color)
                            <option value="{{ $color }}" @selected(old('color', 'gray') === $color)>{{ ucfirst($color) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="role_copy" class="block text-sm font-medium text-gray-700">Start with permissions of</label>
                    <select id="role_copy" name="copy_from" class="form-input mt-1">
                        <option value="">No permissions</option>
                        @foreach($roles as $role)
                            <option value="{{ $role->id }}" @selected((string) old('copy_from') === (string) $role->id)>{{ $role->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="hidden" name="district_scoped" value="0">
                <input type="checkbox" name="district_scoped" value="1" @checked(old('district_scoped')) class="mt-0.5 rounded border-gray-300 text-primary focus:ring-primary">
                <span>Own district only <span class="block text-xxs text-gray-400">Users see only the zones, CSAs and readings of the district they are assigned to.</span></span>
            </label>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" class="btn btn-secondary" x-on:click="$dispatch('close-modal', 'create-role')">Cancel</button>
                <button type="submit" class="btn btn-primary">Create role</button>
            </div>
        </form>
    </x-modal>
</x-app-layout>

{{-- TODO: None --}}
