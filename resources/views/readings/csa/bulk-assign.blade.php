{{--
    Bulk CSA assignment for a billing cycle.

    Rendered by Admin\CsaBulkAssignmentController::index(), which provides:
      $cycles           Billing cycles that still accept assignments
      $cycle            The chosen cycle, or null before one is picked
      $previousCycle    The cycle the zones are carried over from, or null
      $rows             CSAs to assign: id, name, username, previous_zone, zone_id, note
      $manual           CSAs that need the per-CSA assign form: id, name, username, reason
      $alreadyAssigned  CSAs already assigned in $cycle: id, name, username, zones
      $freeZones        Zones with no assignment in $cycle: id, label

    The Generate button posts each row to CsaBulkAssignmentController::store()
    one at a time, so progress and failures are reported per CSA.
--}}
@php
    $inputClasses = 'text-xs border-gray-200 focus:ring-primary focus:border-primary text-gray-500 bg-gray-50 px-3 py-1.5 rounded-sm';
    $primaryButton = 'inline-flex items-center px-3 py-2.5 bg-primary text-white text-xs font-medium rounded-md hover:bg-primary/90 transition disabled:opacity-50 disabled:cursor-not-allowed';
@endphp

<x-app-layout>
    <x-slot:breadcrumb>
        <x-breadcrumb :items="[
            ['label' => 'Readings'],
            ['label' => 'CSAs', 'url' => route('readings.csas.index')],
            ['label' => 'Bulk Assign'],
        ]"/>
    </x-slot:breadcrumb>

    <div
        x-data="bulkAssign({
            rows: @js($rows),
            zones: @js($freeZones),
            cycleId: @js($cycle?->id),
            cycleName: @js($cycle?->name),
            storeUrl: @js(route('readings.csas.bulk-assign.store')),
            profileUrl: @js(route('readings.csas.show', '__ID__')),
        })"
        class="p-6 space-y-6"
    >
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-medium text-gray-500">Bulk Assignment</h1>
                <p class="text-xs text-gray-500">Carry each CSA's zone from the previous billing cycle into a new one.</p>
            </div>

            <a href="{{ route('readings.csas.index') }}" class="inline-flex items-center px-3 py-2.5 border border-gray-200 text-gray-500 text-xs font-medium rounded-md hover:bg-gray-50 transition">
                <i data-lucide="arrow-left" class="w-4 h-4 mr-2"></i>
                Back to CSAs
            </a>
        </div>

        {{-- Cycle picker and run progress --}}
        <div class="bg-white rounded-md p-4 border border-gray-200">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <form method="GET" action="{{ route('readings.csas.bulk-assign.index') }}" class="flex flex-wrap items-end gap-3">
                    <div>
                        <label for="cycle" class="block text-xs uppercase text-gray-400 mb-1">Billing cycle</label>
                        <select id="cycle" name="cycle" class="{{ $inputClasses }} w-64" required :disabled="running">
                            <option value="">-- Select Billing Cycle --</option>
                            @foreach($cycles as $option)
                                <option value="{{ $option->id }}" @selected($cycle?->id === $option->id)>
                                    {{ $option->name }} ({{ ucfirst($option->status) }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <button type="submit" class="{{ $primaryButton }}" :disabled="running">
                        <i data-lucide="search" class="w-4 h-4 mr-2"></i>
                        Load CSAs
                    </button>

                    @if($cycle)
                        <p class="text-xs text-gray-500 pb-2">
                            Zones from:
                            <span class="font-medium">{{ $previousCycle?->name ?? 'no earlier cycle found' }}</span>
                        </p>
                    @endif
                </form>

                <div x-show="total > 0" style="display: none;" class="w-72 space-y-1">
                    <div class="flex justify-between text-xs text-gray-500">
                        <span x-text="running ? 'Generating assignments...' : 'Progress'"></span>
                        <span class="font-medium" x-text="`${processed} / ${total}`"></span>
                    </div>
                    <div class="h-2 w-full bg-gray-100 rounded-full overflow-hidden">
                        <div class="h-full bg-primary transition-all duration-300" :style="`width: ${total ? (processed / total) * 100 : 0}%`"></div>
                    </div>
                    <p class="text-xs text-gray-500">
                        <span class="text-green-600" x-text="`${createdCount} created`"></span>
                        <span x-show="failedCount > 0" class="text-red-500" x-text="` · ${failedCount} failed`"></span>
                    </p>
                </div>
            </div>
        </div>

        @if(!$cycle)
            <div class="bg-white rounded-md p-6 border border-gray-200 text-sm text-gray-500">
                Select a billing cycle to load the CSAs and their zones from the previous cycle.
            </div>
        @else
            {{-- CSAs to assign --}}
            <div class="bg-white rounded-md p-4 space-y-4 border border-gray-200">
                <div class="flex items-center justify-between">
                    <p class="text-gray-400 text-xs uppercase">CSAs to assign (<span x-text="rows.length"></span>)</p>
                    <p class="text-xs text-gray-500">A zone chosen in one row is not offered in the others.</p>
                </div>

                <template x-if="rows.length === 0">
                    <p class="text-sm text-gray-500">No CSAs to assign in bulk for this cycle.</p>
                </template>

                <table x-show="rows.length > 0" class="min-w-full divide-y divide-gray-100">
                    <thead class="bg-gray-50">
                        <tr class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                            <th class="px-6 py-3">CSA</th>
                            <th class="px-6 py-3">Previous Zone</th>
                            <th class="px-6 py-3">New Zone</th>
                            <th class="px-6 py-3">Status</th>
                            <th class="px-6 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-100">
                        <template x-for="row in rows" :key="row.id">
                            <tr class="hover:bg-gray-50 transition">
                                <td class="px-6 py-3 text-xs text-gray-500">
                                    <p class="font-medium" x-text="row.name"></p>
                                    <p class="text-gray-400" x-text="row.username"></p>
                                </td>
                                <td class="px-6 py-3 text-xs text-gray-500" x-text="row.previous_zone"></td>
                                <td class="px-6 py-3 text-xs text-gray-500">
                                    {{-- :selected on each option, because x-model alone does not select options rendered later by x-for. --}}
                                    <select
                                        x-model="row.zone_id"
                                        @change="if (row.state === 'invalid') row.state = 'ready'"
                                        :disabled="running || row.state === 'created'"
                                        :class="row.state === 'invalid' ? 'border-red-400' : ''"
                                        class="{{ $inputClasses }} w-64"
                                    >
                                        <option value="">-- Select Zone --</option>
                                        <template x-for="zone in optionsFor(row)" :key="zone.id">
                                            <option :value="String(zone.id)" :selected="String(zone.id) === row.zone_id" x-text="zone.label"></option>
                                        </template>
                                    </select>
                                    <p x-show="row.note && !row.zone_id" class="mt-1 text-amber-600" x-text="row.note"></p>
                                </td>
                                <td class="px-6 py-3 text-xs">
                                    <span
                                        class="px-2 py-1 rounded font-medium"
                                        :class="{
                                            'bg-gray-100 text-gray-500': row.state === 'ready',
                                            'bg-blue-100 text-blue-700': row.state === 'saving',
                                            'bg-green-100 text-green-700': row.state === 'created',
                                            'bg-red-100 text-red-700': row.state === 'failed' || row.state === 'invalid',
                                        }"
                                        x-text="stateLabels[row.state]"
                                    ></span>
                                    <p x-show="row.message" class="mt-1 text-red-500" x-text="row.message"></p>
                                </td>
                                <td class="px-6 py-3 text-xs text-right">
                                    <button
                                        type="button"
                                        x-show="row.state !== 'created'"
                                        @click="remove(row)"
                                        :disabled="running"
                                        class="text-red-500 hover:underline disabled:opacity-50"
                                    >Remove</button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>

                <div x-show="rows.length > 0" class="flex items-center justify-end gap-3 pt-2 border-t border-gray-100">
                    <p x-show="!running && pendingRows.length > 0" class="text-xs text-gray-500"
                       x-text="`${pendingRows.length} assignment(s) will be created in ${cycleName}.`"></p>
                    <p x-show="!running && total > 0 && pendingRows.length === 0" class="text-xs text-green-600">
                        All assignments have been created.
                    </p>
                    <button type="button" class="{{ $primaryButton }}" @click="generate()" :disabled="running || pendingRows.length === 0">
                        <span x-text="failedCount > 0 && !running ? 'Retry Failed' : 'Generate Assignments'"></span>
                    </button>
                </div>
            </div>

            {{-- CSAs that need the per-CSA assign form --}}
            <div class="bg-white rounded-md p-4 space-y-4 border border-gray-200">
                <div>
                    <p class="text-gray-400 text-xs uppercase">Needs manual assignment (<span x-text="manualCount"></span>)</p>
                    <p class="text-xs text-gray-500">Assign these from the CSA's profile. Links open in a new tab so this page keeps its progress.</p>
                </div>

                <table x-show="manualCount > 0" class="min-w-full divide-y divide-gray-100">
                    <thead class="bg-gray-50">
                        <tr class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                            <th class="px-6 py-3">CSA</th>
                            <th class="px-6 py-3">Reason</th>
                            <th class="px-6 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-100">
                        @foreach($manual as $csa)
                            <tr class="hover:bg-gray-50 transition">
                                <td class="px-6 py-3 text-xs text-gray-500">
                                    <p class="font-medium">{{ $csa['name'] }}</p>
                                    <p class="text-gray-400">{{ $csa['username'] }}</p>
                                </td>
                                <td class="px-6 py-3 text-xs text-gray-500">{{ $csa['reason'] }}</td>
                                <td class="px-6 py-3 text-xs text-right">
                                    <a href="{{ route('readings.csas.show', $csa['id']) }}" target="_blank" class="text-primary hover:underline">Assign</a>
                                </td>
                            </tr>
                        @endforeach

                        <template x-for="row in removed" :key="row.id">
                            <tr class="hover:bg-gray-50 transition">
                                <td class="px-6 py-3 text-xs text-gray-500">
                                    <p class="font-medium" x-text="row.name"></p>
                                    <p class="text-gray-400" x-text="row.username"></p>
                                </td>
                                <td class="px-6 py-3 text-xs text-gray-500">Removed from bulk assignment</td>
                                <td class="px-6 py-3 text-xs text-right space-x-3">
                                    <button type="button" @click="restore(row)" :disabled="running" class="text-gray-500 hover:underline disabled:opacity-50">Add back</button>
                                    <a :href="profileUrl.replace('__ID__', row.id)" target="_blank" class="text-primary hover:underline">Assign</a>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>

                <p x-show="manualCount === 0" class="text-sm text-gray-500">None.</p>
            </div>

            {{-- Left untouched by the bulk run --}}
            @if(count($alreadyAssigned) > 0)
                <div class="bg-white rounded-md p-4 space-y-4 border border-gray-200">
                    <div>
                        <p class="text-gray-400 text-xs uppercase">Already assigned in {{ $cycle->name }} ({{ count($alreadyAssigned) }})</p>
                        <p class="text-xs text-gray-500">These CSAs are skipped by the bulk run.</p>
                    </div>

                    <table class="min-w-full divide-y divide-gray-100">
                        <thead class="bg-gray-50">
                            <tr class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                                <th class="px-6 py-3">CSA</th>
                                <th class="px-6 py-3">Zone</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-100">
                            @foreach($alreadyAssigned as $csa)
                                <tr class="hover:bg-gray-50 transition">
                                    <td class="px-6 py-3 text-xs text-gray-500">
                                        <p class="font-medium">{{ $csa['name'] }}</p>
                                        <p class="text-gray-400">{{ $csa['username'] }}</p>
                                    </td>
                                    <td class="px-6 py-3 text-xs text-gray-500">{{ $csa['zones'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @endif
    </div>

    @push('scripts')
    <script>
        document.addEventListener('alpine:init', () => {
            /**
             * State and actions for the bulk assignment page.
             *
             * Each row moves through the states ready -> saving -> created | failed;
             * "invalid" marks a row with no zone chosen when Generate is pressed.
             * Created rows are locked and skipped on later runs, so pressing the
             * button again only retries the rows that failed.
             *
             * @param {Object} config
             * @param {Array<Object>} config.rows Rows from the server plan.
             * @param {Array<{id: number, label: string}>} config.zones Zones free in the cycle.
             * @param {?number} config.cycleId Billing cycle being assigned.
             * @param {?string} config.cycleName Its name, for messages.
             * @param {string} config.storeUrl Endpoint that creates one assignment.
             * @param {string} config.profileUrl CSA profile URL with "__ID__" as the id placeholder.
             */
            Alpine.data('bulkAssign', (config) => ({
                rows: config.rows.map(row => ({
                    ...row,
                    zone_id: row.zone_id ? String(row.zone_id) : '',
                    state: 'ready',
                    message: '',
                })),
                removed: [],
                zones: config.zones,
                cycleId: config.cycleId,
                cycleName: config.cycleName,
                storeUrl: config.storeUrl,
                profileUrl: config.profileUrl,
                manualBase: {{ count($manual) }},

                running: false,
                total: 0,
                processed: 0,

                stateLabels: {
                    ready: 'Ready',
                    saving: 'Saving...',
                    created: 'Created',
                    failed: 'Failed',
                    invalid: 'Choose a zone',
                },

                init() {
                    // Leaving mid-run would stop the remaining requests silently.
                    window.addEventListener('beforeunload', (event) => {
                        if (this.running) event.preventDefault();
                    });
                },

                get pendingRows() {
                    return this.rows.filter(row => row.state !== 'created');
                },

                get createdCount() {
                    return this.rows.filter(row => row.state === 'created').length;
                },

                get failedCount() {
                    return this.rows.filter(row => row.state === 'failed').length;
                },

                get manualCount() {
                    return this.manualBase + this.removed.length;
                },

                /**
                 * Zones the row may choose: free zones not chosen by any other row.
                 *
                 * @param {Object} row
                 * @returns {Array<{id: number, label: string}>}
                 */
                optionsFor(row) {
                    const takenByOthers = new Set(
                        this.rows.filter(other => other !== row && other.zone_id).map(other => other.zone_id)
                    );
                    return this.zones.filter(zone => !takenByOthers.has(String(zone.id)));
                },

                /** Moves a row to the manual list; its zone becomes free for other rows. */
                remove(row) {
                    this.rows = this.rows.filter(other => other !== row);
                    this.removed.push({ ...row, zone_id: '', state: 'ready', message: '' });
                },

                restore(row) {
                    this.removed = this.removed.filter(other => other !== row);
                    this.rows.push(row);
                },

                /**
                 * Creates the pending rows one request at a time.
                 * Sequential requests keep the progress count exact and avoid
                 * competing for the billing cycle lock on the server.
                 */
                async generate() {
                    const queue = this.pendingRows;
                    const missingZone = queue.filter(row => !row.zone_id);

                    if (missingZone.length > 0) {
                        missingZone.forEach(row => row.state = 'invalid');
                        alert(`${missingZone.length} CSA(s) have no zone selected. Choose a zone or remove them from the list.`);
                        return;
                    }

                    if (!confirm(`Create ${queue.length} assignment(s)?`)) {
                        return;
                    }

                    this.running = true;
                    this.total = queue.length + this.createdCount;
                    this.processed = this.createdCount;

                    for (const row of queue) {
                        row.state = 'saving';
                        row.message = '';

                        try {
                            await window.axios.post(this.storeUrl, {
                                csa_id: row.id,
                                zone_id: row.zone_id,
                                billing_cycle_id: this.cycleId,
                            });
                            row.state = 'created';
                        } catch (error) {
                            row.state = 'failed';
                            row.message = error.response?.data?.message ?? 'Request failed. Check your connection and retry.';
                        }

                        this.processed++;
                    }

                    this.running = false;
                },
            }));
        });
    </script>
    @endpush
</x-app-layout>

{{-- TODO: None --}}
