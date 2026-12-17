{{--
    Edit one role: its details and its permission checklist.

    Rendered by Admin\RoleController::edit(), which provides:
      $role              The role
      $colors            Badge colours (config rbac.colors)
      $groups            Permissions grouped by area (Dashboards, Readings, ...), in catalogue order
      $granted           Ids of the permissions the role holds
      $userCount         Users holding the role
      $lockedPermission  Permission key that cannot be unticked (ADMIN's system.roles.manage), or null
--}}
<x-app-layout>
    <x-slot:breadcrumb>
        <x-breadcrumb :items="[
            ['label' => 'System'],
            ['label' => 'Roles & Permissions', 'url' => route('systems.roles.index')],
            ['label' => $role->name],
        ]"/>
    </x-slot:breadcrumb>

    <div class="p-6 space-y-6">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-medium text-gray-500 flex items-center gap-2">
                    {{ $role->name }}
                    <x-role-badge :code="$role->code" />
                </h1>
                <p class="text-xs text-gray-500">
                    <span class="font-mono">{{ $role->code }}</span>
                    · {{ number_format($userCount) }} user(s)
                    @if($role->is_system) · System role: it cannot be deleted @endif
                </p>
            </div>
            <x-button variant="secondary" icon="arrow-left" :href="route('systems.roles.index')">All roles</x-button>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start">
            {{-- Details --}}
            <form method="POST" action="{{ route('systems.roles.update', $role) }}" class="card space-y-4">
                @csrf
                @method('PUT')
                <p class="card-title">Details</p>

                <div>
                    <label for="name" class="block text-sm font-medium text-gray-700">Name</label>
                    <input id="name" name="name" value="{{ old('name', $role->name) }}" required maxlength="100" class="form-input mt-1">
                    <x-input-error :messages="$errors->get('name')" class="mt-1" />
                </div>

                <div>
                    <label for="description" class="block text-sm font-medium text-gray-700">Description</label>
                    <textarea id="description" name="description" rows="2" maxlength="500" class="form-input mt-1">{{ old('description', $role->description) }}</textarea>
                </div>

                <div>
                    <label for="color" class="block text-sm font-medium text-gray-700">Badge colour</label>
                    <select id="color" name="color" class="form-input mt-1">
                        @foreach($colors as $color)
                            <option value="{{ $color }}" @selected(old('color', $role->color) === $color)>{{ ucfirst($color) }}</option>
                        @endforeach
                    </select>
                </div>

                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="hidden" name="district_scoped" value="0">
                    <input type="checkbox" name="district_scoped" value="1" @checked(old('district_scoped', $role->district_scoped)) @disabled($role->is_system)
                           class="mt-0.5 rounded border-gray-300 text-primary focus:ring-primary disabled:opacity-50">
                    <span>
                        Own district only
                        <span class="block text-xxs text-gray-400">
                            Users see only the zones, CSAs and readings of their assigned district.
                            @if($role->is_system) Fixed for system roles. @endif
                        </span>
                    </span>
                </label>

                <div class="flex justify-end">
                    <button type="submit" class="btn btn-primary"><i data-lucide="save" class="w-4 h-4 mr-2"></i>Save details</button>
                </div>
            </form>

            {{-- Permissions --}}
            <form method="POST" action="{{ route('systems.roles.permissions', $role) }}" class="card xl:col-span-2 space-y-5"
                  x-data="{
                      setGroup(group, checked) {
                          $root.querySelectorAll(`[data-group='${group}'] input[type=checkbox]:not(:disabled)`).forEach((box) => box.checked = checked);
                      },
                  }">
                @csrf
                @method('PUT')

                <div class="flex items-center justify-between gap-4">
                    <div>
                        <p class="card-title">Permissions</p>
                        <p class="text-xxs text-gray-400">A page's "view" permission also shows it in the menu.</p>
                    </div>
                    <button type="submit" class="btn btn-primary"><i data-lucide="save" class="w-4 h-4 mr-2"></i>Save permissions</button>
                </div>

                @foreach($groups as $group => $permissions)
                    <fieldset data-group="{{ $group }}" class="border-t border-gray-100 pt-4">
                        <div class="flex items-center justify-between mb-2">
                            <legend class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $group }}</legend>
                            <div class="flex gap-3 text-xxs">
                                <button type="button" class="link" x-on:click="setGroup(@js($group), true)">Select all</button>
                                <button type="button" class="link" x-on:click="setGroup(@js($group), false)">Clear</button>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-2">
                            @foreach($permissions as $permission)
                                @php($locked = $permission->key === $lockedPermission)
                                <label class="flex items-start gap-2 text-sm text-gray-700">
                                    <input type="checkbox" name="permissions[]" value="{{ $permission->id }}"
                                           @checked($locked || in_array($permission->id, old('permissions', $granted)))
                                           @disabled($locked)
                                           class="mt-0.5 rounded border-gray-300 text-primary focus:ring-primary disabled:opacity-50">
                                    <span>
                                        {{ $permission->name }}
                                        <span class="block text-xxs text-gray-400">
                                            <span class="font-mono">{{ $permission->key }}</span>
                                            @if($permission->description) · {{ $permission->description }} @endif
                                            @if($locked) · Always kept by {{ $role->name }} @endif
                                        </span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </form>
        </div>
    </div>
</x-app-layout>

{{-- TODO: None --}}
