<x-app-layout>
    <div class="p-6 space-y-6">

        <!-- Header -->
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold text-gray-500"> Readings for <span class="text-secondary">{{ $csa->name ?? "CSA" }}</span></h1>
                <p class="text-sm text-gray-500">Scroll to the bottom to view total readings</p>
            </div>

            <div class="flex items-center space-x-2">
           
                 <x-button
                    variant="outline"
                    href="{{ route('readings.csas.accounts', $csa) }}"
                    icon="file-text"
                >
                    View Accounts
                </x-button>

                 <x-button
                    variant="outline"
                    href="{{ route('readings.csas.show', $csa) }}"
                    icon="user"
                >
                    View Profile
                </x-button>

                 <!-- back to list -->
                <x-button
                    variant="secondary"
                    href="{{ route('readings.csas.index') }}"
                    icon="arrow-left"
                >
                    Back to list
                </x-button>
            </div>
        </div>

        
        <!-- CSA Info Card -->
        <div class="card space-y-4">
            <x-maps.agent-trail :points="$points" />
        </div>
        @php
            $pointsCount = count($points);
        @endphp

        @if($pointsCount > 0)
            <p class="text-xs text-gray-400 uppercase my-4">{{$pointsCount}} points mapped for the current billing cycle.</p>
        @else
            <p class="w-fit py-1.5 px-3 bg-amber-50/70 text-xs text-amber-500 uppercase my-4">No mapping data available for this CSA in the current billing cycle.</p>
        @endif

        <!-- CSA Readings -->
        <div class="card space-y-4">
            <h3 class="text-gray-400 text-xs uppercase my-2">Readings <span class="bg-gray-100 text-gray-500 px-2 py-1 rounded">{{ $totalReadings }} total</span></h3>

            @if($readings->count() > 0)
                <x-table-search placeholder="Search readings..." paginated />
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Account</th>
                            <th>Customer</th>
                            <th>Meter</th>
                            <th>Prev</th>
                            <th>Current</th>
                            <th>Status</th>
                            <th>Recorded At</th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach($readings as $reading)
                            <tr>
                                <td>{{ $reading->account?->account_number ?? '-' }}</td>
                                <td>{{ $reading->account?->customer_name ?? '-' }}</td>
                                <td>{{ $reading->account?->meter_number ?? '-' }}</td>
                                <td>{{ $reading->previous_reading ?? '-' }}</td>
                                <td>{{ $reading->current_reading ?? '-' }}</td>
                                          <!-- Reading status -->
                                     <td>
                                    <span class="
                                        px-2 py-1 text-xs rounded uppercase
                                        @if($reading->status === 'read')
                                            bg-green-100 text-green-700
                                        @else
                                            bg-red-100 text-red-700
                                        @endif
                                    ">
                                        {{ $reading->status === 'read' ? 'Read' : 'Not read' }}
                                    </span>
                                </td>
                                <td>{{ $reading->reading_time?->format('Y-m-d H:i:s') ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div class="p-4">
                    {{ $readings->links() }}
                </div>
            @else
                <p class="text-gray-500 text-sm">No readings found for this CSA.</p>
            @endif
        </div>

    </div>
</x-app-layout>