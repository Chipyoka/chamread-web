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
                    <x-micro-button color="blue" icon="list-todo" size="md" href="{{ route('readings.csas.readings', $csa) }}">
                        View Readings
                    </x-micro-button>

                    <x-micro-button color="slate" icon="file-text" size="md" href="{{ route('readings.csas.accounts', $csa) }}">
                        View Accounts
                    </x-micro-button>

                    <x-micro-button color="purple" type="button" icon="map-pin" size="md" x-on:click="$dispatch('open-modal', 'assign-csa')">
                        Assign
                    </x-micro-button>

                    @if(in_array(Auth::user()->role, ['ADMIN', 'IT']))
                        <form action="{{ route('readings.csas.destroy', $csa) }}" method="POST" onsubmit="return confirm('Delete this CSA?')">
                            @csrf
                            @method('DELETE')
                            <x-micro-button variant="delete" icon="trash" size="md" type="submit">
                                Delete
                            </x-micro-button>
                        </form>
                    @endif
                </div>

                <x-micro-button variant="edit" href="{{ route('readings.csas.index') }}" icon="arrow-left" size="md">
                    Back to CSAs
                </x-micro-button>
            </div>
        </div>

        {{-- Profile details --}}
        <div class="bg-white rounded-md p-6 space-y-4 border border-gray-200">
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
        <div class="bg-white border border-gray-200 rounded-md p-6 space-y-4">
            <h3 class="text-gray-400 text-xs uppercase my-2">Assignments</h3>

            <div class="grid grid-cols-4 gap-x-4 gap-y-8">
                @foreach($metricCards as $card)
                    <div class="hover-sweep flex items-center justify-between bg-gray-50/70 border-t-8 {{ $card['accent'] }} rounded-sm px-4 py-4 cursor-default hover:shadow-md transition-all duration-300 ease-in-out">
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
                <table class="min-w-full divide-y divide-gray-100">
                    <thead class="bg-gray-50">
                        <tr class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                            <th class="px-6 py-3">Zone</th>
                            <th class="px-6 py-3">Billing Cycle</th>
                            <th class="px-6 py-3">Target</th>
                            <th class="px-6 py-3">Type</th>
                            <th class="px-6 py-3">Status</th>
                            <th class="px-6 py-3">Assigned At</th>
                        </tr>
                    </thead>

                    <tbody class="bg-white divide-y divide-gray-100">
                        @foreach($assignments as $assignment)
                            <tr class="hover:bg-gray-50 transition">
                                <td class="px-6 py-4 text-sm text-gray-500">{{ $assignment->zone->name ?? '-' }}</td>
                                <td class="px-6 py-4 text-sm text-gray-500">{{ $assignment->billingCycle->name ?? '-' }}</td>
                                <td class="px-6 py-4 text-sm text-gray-500">{{ $assignment->target ?? 0 }}</td>
                                <td class="px-6 py-4 text-sm text-gray-500 capitalize">{{ $assignment->assignment_type ?? '-' }}</td>
                                <td class="px-6 py-4 text-sm text-gray-500 capitalize">{{ $assignment->status }}</td>
                                <td class="px-6 py-4 text-sm text-gray-500">{{ $assignment->assigned_at?->format('Y-m-d') ?? '-' }}</td>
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
    <x-modal name="assign-csa" max-width="lg">
        <div class="p-6">
            <h2 class="text-lg font-semibold text-gray-900">Assign Zone and Device</h2>
            <p class="text-sm text-gray-500">Current zone: {{ $currentZone }}</p>

            <form action="{{ route('readings.csas.assign.store', $csa) }}" method="POST" class="mt-4 space-y-4">
                @csrf

                <div
                    x-data="zoneCombobox(
                        @js($zones->map(fn ($zone) => [
                            'id' => $zone->id,
                            'label' => "{$zone->name} - ({$zone->customer_accounts_count} accounts)",
                        ])->values()),
                        @js((string) old('zone_id', ''))
                    )"
                    {{--
                        Closes on focus loss rather than @click.outside: the modal
                        panel stops click propagation (x-on:click.stop), so
                        document-level outside-click listeners never see clicks
                        made inside the modal.
                    --}}
                    @focusout="if (!$el.contains($event.relatedTarget)) open = false"
                    class="relative"
                >
                    <x-input-label for="zone_search" :value="__('Zone')" />
                    <input type="hidden" name="zone_id" :value="selectedId">
                    <input
                        id="zone_search"
                        x-ref="search"
                        type="text"
                        x-model="query"
                        @input="onInput()"
                        @focus="open = true"
                        @click="open = true"
                        @keydown.arrow-down.prevent="move(1)"
                        @keydown.arrow-up.prevent="move(-1)"
                        @keydown.enter.prevent="choose()"
                        @keydown.escape.prevent.stop="open = false"
                        placeholder="Type to search zones..."
                        autocomplete="off"
                        role="combobox"
                        aria-controls="zone_listbox"
                        :aria-expanded="open"
                        required
                        class="{{ $selectClasses }}"
                    >

                    <ul
                        id="zone_listbox"
                        x-ref="list"
                        x-show="open"
                        style="display: none;"
                        role="listbox"
                        class="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto border border-gray-200 bg-white text-sm shadow-lg"
                    >
                        {{-- mousedown.prevent keeps focus on the input, so choosing an option does not trigger @focusout. --}}
                        <template x-for="(zone, index) in filtered" :key="zone.id">
                            <li
                                role="option"
                                :aria-selected="String(zone.id) === selectedId"
                                @mousedown.prevent="select(zone)"
                                @mouseenter="highlighted = index"
                                :class="index === highlighted ? 'bg-primary text-white' : 'text-gray-700'"
                                class="cursor-pointer px-3 py-2"
                                x-text="zone.label"
                            ></li>
                        </template>
                        <li x-show="filtered.length === 0" class="px-3 py-2 text-gray-500">No zones match your search.</li>
                    </ul>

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
                    <button type="submit" class="px-6 py-2 bg-primary text-white hover:bg-primary/90 transition">
                        Assign
                    </button>
                </div>
            </form>
        </div>
    </x-modal>

    @push('scripts')
    <script>
        document.addEventListener('alpine:init', () => {
            /**
             * Searchable single-select for zones.
             *
             * The visible text input filters the list; the chosen id is exposed as
             * `selectedId` and submitted through a hidden input. The text input is
             * kept invalid (setCustomValidity) until an option is chosen, so the
             * browser blocks submitting free text that matches no zone.
             *
             * Expects x-refs `search` (the text input) and `list` (the listbox).
             *
             * @param {Array<{id: number, label: string}>} zones Options to choose from.
             * @param {string} initialId Pre-selected zone id, e.g. old input after a
             *     failed validation; empty string for none.
             */
            Alpine.data('zoneCombobox', (zones, initialId) => ({
                zones,
                selectedId: initialId,
                query: '',
                open: false,
                highlighted: 0,

                init() {
                    const zone = this.zones.find(z => String(z.id) === this.selectedId);
                    this.query = zone ? zone.label : '';
                    this.$nextTick(() => this.syncValidity());
                },

                /** Options whose label contains the query, case-insensitively. */
                get filtered() {
                    const q = this.query.trim().toLowerCase();
                    return q === '' ? this.zones : this.zones.filter(z => z.label.toLowerCase().includes(q));
                },

                /** Typing invalidates any previous choice until a new option is picked. */
                onInput() {
                    this.selectedId = '';
                    this.open = true;
                    this.highlighted = 0;
                    this.syncValidity();
                },

                select(zone) {
                    this.selectedId = String(zone.id);
                    this.query = zone.label;
                    this.open = false;
                    this.syncValidity();
                },

                /**
                 * Moves the keyboard highlight, wrapping at both ends. Opens the
                 * list instead when it is closed.
                 *
                 * @param {number} step 1 for down, -1 for up.
                 */
                move(step) {
                    if (!this.open) {
                        this.open = true;
                        return;
                    }

                    const count = this.filtered.length;
                    if (count === 0) return;

                    this.highlighted = (this.highlighted + step + count) % count;
                    this.$nextTick(() => this.$refs.list
                        .querySelectorAll('[role=option]')[this.highlighted]
                        ?.scrollIntoView({ block: 'nearest' }));
                },

                /** Selects the highlighted option (Enter key). */
                choose() {
                    const zone = this.filtered[this.highlighted];
                    if (this.open && zone) this.select(zone);
                },

                syncValidity() {
                    this.$refs.search.setCustomValidity(this.selectedId ? '' : 'Please select a zone from the list.');
                },
            }));
        });
    </script>
    @endpush
</x-app-layout>

{{--
    TODO: device_id is validated but not saved; the device update in CsaController::storeAssignment() is commented out, so the Device field currently has no effect.
    TODO: The assignment form is duplicated in readings/csa/assign.blade.php (with a plain zone select); extract a shared component that uses zoneCombobox.
--}}
