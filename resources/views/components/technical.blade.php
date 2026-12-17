<div x-data="reReadForm()" class="max-w-7xl mx-auto sm:px-6 lg:px-4 text-gray-500 space-y-6">

    <!-- Top card row  -->
    <div class="card">
        <div class="text-gray-500 mb-6">
            <p class="text-gray-400 text-xs uppercase my-2">technical cases metrics</p>
        </div>

        <!-- METRIC CARDS -->
        <div class=" grid grid-cols-3 gap-4">

            <!-- card total cases -->
            <div class="stat-card hover-sweep border-primary cursor-default">
                <div class="">
                    <h2 class="text-3xl font-bold text-primary">{{ $totalTechnicalCases ?? 0 }}</h2>
                    <p class="text-gray-500 text-xs uppercase mt-2">Total Cases Reported</p>
                </div>
                <div class="flex items-center justify-center p-4 bg-blue-100/70 rounded-full">
                    <i data-lucide="wrench" class="w-7 h-7 text-primary"></i>
                </div>
            </div>

            <!-- card pending -->
            <div class="stat-card hover-sweep border-amber-400 cursor-default">
                <div class="">
                    <h2 class="text-3xl font-bold text-amber-400">{{ $pendingResolves ?? 0 }}</h2>
                    <p class="text-gray-500 text-xs uppercase mt-2">Cases Pending</p>
                </div>
                <div class="flex items-center justify-center p-4 bg-amber-100/70 rounded-full">
                    <i data-lucide="clock-arrow-down" class="w-7 h-7 text-amber-400"></i>
                </div>
            </div>

            <!-- card resolved -->
            <div class="stat-card hover-sweep border-green-400 cursor-default">
                <div class="">
                    <h2 class="text-3xl font-bold text-green-400">{{ $resolvedCases ?? 0 }}</h2>
                    <p class="text-gray-500 text-xs uppercase mt-2">Cases Resolved</p>
                </div>
                <div class="flex items-center justify-center p-4 bg-green-100/70 rounded-full">
                    <i data-lucide="check" class="w-7 h-7 text-green-400"></i>
                </div>
            </div>

        </div>
    </div>

    <div class="grid grid-cols-2 gap-4">

        <!-- Technical issues distribution -->
        <div class="card min-h-60">
            <p class="text-gray-400 text-xs uppercase my-2">Issues distribution </p>
             <div>
                    @if($barChartData->isEmpty())
                        <div class="flex flex-col gap-4 items-center justify-center  border border-gray-100 rounded-sm bg-gray-50/70 min-h-60">
                            <i data-lucide="chart-no-axes-column" class="w-8 h-8 text-gray-300"></i>
                            <p class="text-gray-400 text-xs">No data available yet</p>
                        </div>
                    @else
                        @php
                            $labels = $barChartData
                                ->map(fn($item) => $item->issue_name)
                                ->values();

                            $counts = $barChartData
                                ->map(fn($item) => $item->total_cases)
                                ->values();
                        @endphp

                        <x-charts.bar-chart
                            title="Technical Issues Distribution"
                            dataset-label="Technical Issues Distribution"
                            :labels="$labels->toArray()"
                            :dataset="$counts->toArray()"
                        />
                    @endif
                </div>
        </div>

        <!-- Pending issues for resolve -->
        <div class="card min-h-60">
            <p class="text-gray-400 text-xs uppercase my-2">Technical Cases Resolution </p>
            <div>
                @if($piePending < 1 && $pieResolved < 1)
                    <div class="flex flex-col gap-4 items-center justify-center w-full border border-gray-100 rounded-sm bg-gray-50/70 min-h-60">
                        <i data-lucide="chart-no-axes-column" class="w-8 h-8 text-gray-300"></i>
                        <p class="text-gray-400 text-xs">No data available yet</p>
                    </div>

                @else
                    <div class="flex justify-between items-start gap-2">
                        
                        @include('components.charts.reading-donut-chart2', [
                            'l1' => "Resolved",
                            'l2' => "Pending",
                            'c1' => "#4ade80",
                            'c2' => "#fbbf24",
                            'completed' => $pieResolved,
                            'pending' => $piePending
                        ])

                        <div class="w-1/3">
                            <div class="mb-2 bg-white/40 border-gray-200 border rounded-md flex items-center justify-between py-1.5 px-3  text-sm">
                                <p class="text-xxs text-gray-500">Resolved</p>
                                <p class="">{{$pieResolved ?? 0}}</p>
                            </div>
                            <div class=" bg-white/40 border-gray-200 border rounded-md flex items-center justify-between py-1.5 px-3  text-sm">
                                <p class=" text-xxs text-gray-500">Pending</p>
                                <p class="">{{$piePending ?? 0}}</p>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>

   <!-- Table -->
    <div class="card space-y-4 overflow-hidden">
        <p class="text-gray-400 text-xs uppercase mt-2">Readings with Technical issues</p>

           <div class="my-2 text-amber-500 flex items-center justify-end">
                <i data-lucide="triangle-alert" class="mr-1 w-3 h-3"></i>
                <p class="text-xxs font-medium">A resolve cannot be undone. Take precaution</p>
            </div>

        @if(count($readings) > 0)

            <table class="data-table">
                <thead>
                    <tr>
                        <th>Account</th>
                        <th>CSA</th>
                        <th>Current</th>
                        <th>Consump...</th>
                        <th>Reading Time</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>

                <tbody>

                    @foreach($readings as $reading)
                        <tr>

                            <!-- Account Number -->
                            <td class="font-medium">
                                <x-account-link :account="$reading->account" />
                            </td>

                            <!-- meter reader (CSA) -->
                            <td class="font-medium">
                                <x-csa-link :csa="$reading->csa" />
                            </td>

                            <!-- current reading -->
                            <td class="font-medium">
                                {{ number_format((float) ($reading->current_reading ?: 0)) }}
                            </td>

                            <!-- Consumption (hot loading) -->
                            <td>
                                @php
                                    $consumption = (($reading->current_reading ?? 0) - ($reading->previous_reading ?? 0));
                                @endphp

                                {{ $consumption }}
                            </td>


                            <!-- Reading time -->
                            <td>
                                {{ $reading->reading_time?->format('Y-m-d H:i:s') ?? '-' }}
                            </td>

                            <!-- Actions -->
                            <td class="text-right space-x-2">

                                <!-- View -->
                                <x-micro-button
                                    variant="view"
                                    href="{{ route('readings.meter-readings.show', $reading) }}"
                                    icon="eye"
                                >
                                    View
                                </x-micro-button>
                                
                                
                                @if($reading->latestResolve)
                                    <p class="text-xxs bg-green-50 py-1.5 px-2 rounded text-green-500">Resolved</p>
                                @elseif(auth()->user()->can('readings.meter-readings.review'))
                                    <x-micro-button
                                        variant="warning"
                                        href="{{ route('readings.meter-readings.resolve', $reading) }}"
                                        icon="circle-check-big"
                                    >Resolve</x-micro-button>
                                @endif

                            </td>
                        </tr>
                    @endforeach

                </tbody>
            </table>

            <!-- Pagination -->
            <div class="p-4">
                {{ $readings->links() }}
            </div>

        @else

            <!-- Empty State -->
            <div class="p-10 text-center">
                <div class="flex flex-col items-center space-y-3">
                    <i data-lucide="list-todo" class="w-10 h-10 text-gray-300"></i>
                    <p class="text-gray-500 text-xs">No readings found.</p>
                </div>
            </div>

        @endif

    </div>
</div>
