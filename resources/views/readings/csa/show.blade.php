{{--
    CSA profile: identity and device details, current-cycle progress, assignment
    history, and the modal for assigning the CSA to a zone.

    Rendered by Admin\CsaController::show(), which provides:
      $csa          User (role CSA) with activeAssignment.zone and device
      $assignments  Paginated CsaAssignment history for this CSA
      $zones        Assignable zones, with customer_accounts_count
      $cycles       Billing cycles that still accept assignments
      $devices      Devices not yet linked to any user
      $target       Accounts assigned in the active assignment
      $totalRead    Readings marked read in the active billing cycle
      $totalPending $target minus $totalRead
--}}
@php
    $currentZone = $csa->activeAssignment?->zone?->name ?? '-';

    $deviceLabel = $csa->device
        ? trim("{$csa->device->name} {$csa->device->model}") . ' - ' . ($csa->device->serial_number ?? '-')
        : '-';

    // A CSA counts as active if they signed in within the last 7 days.
    $isRecentlyActive = $csa->last_login_at && $csa->last_login_at->gt(now()->subDays(7));

    $completionRate = $target > 0 ? round(($totalRead / $target) * 100, 2) : 0;

    // Tailwind classes are written out in full so the build's class scanner finds them.
    $metricCards = [
        ['value' => $target,             'label' => 'Accounts Assigned', 'icon' => 'list',           'accent' => 'border-primary text-primary',      'iconBg' => 'bg-blue-100/70'],
        ['value' => $totalRead,          'label' => 'Marked Read',       'icon' => 'circle-check',   'accent' => 'border-green-500 text-green-500', 'iconBg' => 'bg-green-100/70'],
        ['value' => $totalPending,       'label' => 'Pending',           'icon' => 'clock',          'accent' => 'border-amber-400 text-amber-400', 'iconBg' => 'bg-amber-100/70'],
        ['value' => "{$completionRate}%", 'label' => 'Completion Rate',   'icon' => 'circle-percent', 'accent' => 'border-slate-400 text-slate-400', 'iconBg' => 'bg-slate-100/70'],
    ];

    $details = [
        'Name'       => $csa->name,
        'Username'   => $csa->username,
        'Email'      => $csa->email ?? '-',
        'Zone'       => $currentZone,
        'Device'     => $deviceLabel,
        'Last Login' => $csa->last_login_at?->diffForHumans() ?? 'Never',
    ];

    $selectClasses = 'mt-1 block w-full border-gray-300 shadow-sm focus:ring focus:ring-primary focus:ring-opacity-50';
@endphp

<x-app-layout>
    {{-- Empty x-data gives the header buttons an Alpine scope for $dispatch. --}}
    <div x-data class="p-6 space-y-6">

        {{-- Header and actions --}}
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold text-gray-500">CSA Details</h1>
                <p class="text-sm text-gray-500">View CSA profile and assignments</p>
            </div>

            <div class="flex items-center space-x-2">
                <div class="flex mr-4 px-2 space-x-2">
                    <x-button variant="outline" icon="list-todo" href="{{ route('readings.csas.readings', $csa) }}">
                        View Readings
                    </x-button>

                    <x-button variant="outline" icon="file-text" href="{{ route('readings.csas.accounts', $csa) }}">
                        View Accounts
                    </x-button>

                    @can('readings.csas.assign')
                    <x-button variant="outline" type="button" icon="map-pin" x-on:click="$dispatch('open-modal', 'assign-csa')">
                        Assign
                    </x-button>
                    @endcan

                    @can('readings.csas.delete')
                        <form action="{{ route('readings.csas.destroy', $csa) }}" method="POST" data-confirm="Delete this CSA? This cannot be undone." data-confirm-title="Delete CSA" data-confirm-button="Delete" data-confirm-variant="danger">
                            @csrf
                            @method('DELETE')
                            <x-button variant="danger" icon="trash" type="submit">
                                Delete
                            </x-button>
                        </form>
                    @endcan
                </div>

                <x-button variant="secondary" href="{{ route('readings.csas.index') }}" icon="arrow-left">
                    Back to CSAs
                </x-button>
            </div>
        </div>

        {{-- Profile details --}}
        <div class="card space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                @foreach($details as $label => $value)
                    <div class="px-2 py-1.5 bg-gray-50 rounded-sm">
                        <h2 class="text-gray-500 mb-1 text-xs uppercase font-normal">{{ $label }}</h2>
                        <p class="text-gray-500 font-semibold truncate" title="{{ $value }}">{{ $value }}</p>
                    </div>
                @endforeach

                <div class="px-2 py-1.5 bg-gray-50 rounded-sm">
                    <h2 class="text-gray-500 mb-1 text-xs uppercase font-normal">Activity Status</h2>
                    @if($isRecentlyActive)
                        <span class="px-2 py-1 text-xs font-medium bg-green-100 text-green-700 rounded">Active</span>
                    @else
                        <span class="px-2 py-1 text-xs font-medium bg-gray-100 text-gray-500 rounded">Inactive</span>
                    @endif
                </div>
            </div>
        </div>

        {{-- Current-cycle progress and assignment history --}}
        <div class="card space-y-4">
            <h3 class="text-gray-400 text-xs uppercase my-2">Assignments</h3>

            <div class="card-grid">
                @foreach($metricCards as $card)
                    <div class="stat-card hover-sweep {{ $card['accent'] }} cursor-default">
                        <div>
                            <h2 class="text-3xl font-bold">{{ $card['value'] }}</h2>
                            <p class="text-gray-500 text-xs uppercase mt-2">{{ $card['label'] }}</p>
                        </div>
                        <div class="flex items-center justify-center p-4 {{ $card['iconBg'] }} rounded-full">
                            <i data-lucide="{{ $card['icon'] }}" class="w-7 h-7"></i>
                        </div>
                    </div>
                @endforeach
            </div>

            @if($assignments->isNotEmpty())
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Zone</th>
                            <th>Billing Cycle</th>
                            <th>Target</th>
                            <th>Type</th>
                            <th>Status</th>
                            <th>Assigned At</th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach($assignments as $assignment)
                            <tr>
                                <td>{{ $assignment->zone->name ?? '-' }}</td>
                                <td>{{ $assignment->billingCycle->name ?? '-' }}</td>
                                <td>{{ $assignment->target ?? 0 }}</td>
                                <td class="capitalize">{{ $assignment->assignment_type ?? '-' }}</td>
                                <td class="capitalize">{{ $assignment->status }}</td>
                                <td>{{ $assignment->assigned_at?->format('Y-m-d') ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div class="p-4">
                    {{ $assignments->links() }}
                </div>
            @else
                <p class="text-gray-500 text-sm">No assignments found for this CSA.</p>
            @endif
        </div>
    </div>

    {{-- Assignment modal; posts to Admin\CsaController::storeAssignment(). --}}
    <x-modal name="assign-csa" size="md" title="Assign Zone and Device">
        <div class="p-6">
            <p class="text-sm text-gray-500">Current zone: {{ $currentZone }}</p>

            <form action="{{ route('readings.csas.assign.store', $csa) }}" method="POST" class="mt-4 space-y-4">
                @csrf

                <div>
                    <x-input-label for="zone_search" :value="__('Zone')" />
                    <x-searchable-select
                        id="zone_search"
                        name="zone_id"
                        :options="$zones->map(fn ($zone) => ['id' => $zone->id, 'label' => $zone->name . ' - (' . $zone->customer_accounts_count . ' accounts)'])"
                        :selected="old('zone_id')"
                        placeholder="Type to search zones..."
                        required
                        input-class="form-input mt-1"
                    />
                    <x-input-error :messages="$errors->get('zone_id')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="billing_cycle_id" :value="__('Billing Cycle')" />
                    <select id="billing_cycle_id" name="billing_cycle_id" class="{{ $selectClasses }}" required>
                        <option value="">-- Select Billing Cycle --</option>
                        @foreach($cycles as $cycle)
                            <option value="{{ $cycle->id }}" @selected(old('billing_cycle_id') == $cycle->id)>{{ $cycle->name }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('billing_cycle_id')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="device_id" :value="__('Device')" />
                    <select id="device_id" name="device_id" class="{{ $selectClasses }}">
                        <option value="">-- Select Device --</option>
                        @foreach($devices as $device)
                            <option value="{{ $device->id }}" @selected(old('device_id') == $device->id)>{{ $device->name }} {{ $device->model }} - {{ $device->serial_number }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('device_id')" class="mt-2" />
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn btn-primary">
                        Assign
                    </button>
                </div>
            </form>
        </div>
    </x-modal>

</x-app-layout>

{{--
    TODO: device_id is validated but not saved; the device update in CsaController::storeAssignment() is commented out, so the Device field currently has no effect.
    TODO: The assignment form is duplicated in readings/csa/assign.blade.php; extract a shared partial.
--}}
