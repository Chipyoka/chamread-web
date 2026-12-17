<x-app-layout>
    <div class="p-6 space-y-6">

        <x-slot:breadcrumb>
            <x-breadcrumb :items="[
                [
                    'label'=>'Readings'
                ],
                [
                    'label'=>'Meter Readings'
                ]
            ]"/>
        </x-slot:breadcrumb>

        <!-- Header -->
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-medium text-gray-500">Unmetered (Fixed Accounts)</h1>
                <p class="text-xs text-gray-500">
                    View Unmetered Readings from the current billing cycle
                </p>
            </div>

          
            @if(in_array(Auth::user()->role, ['ADMIN', 'IT', 'COMMERCIAL', 'SUPERVISOR']))
                @php
                    $r =  method_exists($unmetered, 'total') ? $unmetered->total() : $unmetered->count();
                @endphp
                @if($r > 0)
                    <a
                        href="{{ route('readings.meter-readings.export.excel', request()->query()) }}"
                        class="btn btn-primary"
                    >
                        <i data-lucide="file-up" class="w-4 h-4 mr-2"></i>
                        Export Excel
                        <span class="ml-1.5 px-1.5 py-0.5 bg-white/20 rounded-sm text-[10px]">
                             {{ method_exists($unmetered, 'total') ? $unmetered->total() : $unmetered->count() }}
                        </span>
                    </a>
                @else
                    <span
                        class="btn btn-primary opacity-50 cursor-not-allowed"
                    >
                        <i data-lucide="file-up" class="w-4 h-4 mr-2"></i>
                        Export Excel (0)
                    </span>
                @endif
            @endif
           
        </div>

        <!-- Table -->
        <div class="card space-y-4 overflow-hidden">

            <!-- Filter Section -->
            <form method="GET" action="{{ route('readings.unmetered.index') }}" class="filter-bar">
                
                <!-- Duration Filter -->
                <div class="flex items-center space-x-2">
                    <select 
                        id="duration_filter" 
                        name="duration"
                        class="filter-input w-36"
                        onchange="this.form.submit()"
                    >
                        <option value="">Duration</option>
                        <option value="today" {{ request('duration') == 'today' ? 'selected' : '' }}>Today</option>
                        <option value="this_week" {{ request('duration') == 'this_week' ? 'selected' : '' }}>This Week</option>
                    </select>
                </div>

                <!-- Search by Account Number -->
                <div class="flex items-center space-x-2 flex-1 max-w-xs">
                    <div class="relative flex-1">
                        <input 
                            type="text" 
                            id="search" 
                            name="search"
                            placeholder="Search by CSA or Account..."
                            class="filter-input w-full pl-8"
                            value="{{ request('search') }}"
                        >
                        <i data-lucide="search" class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400"></i>
                    </div>
                </div>

                <!-- Zone Filter -->
                <div class="flex items-center space-x-2">
                    <x-searchable-select
                        id="zone_filter"
                        name="zone"
                        :options="collect($zones ?? [])->pluck('name', 'id')"
                        :selected="request('zone')"
                        empty-label="All Zones"
                        placeholder="All Zones"
                        submit-on-change
                        input-class="filter-input w-48"
                    />
                </div>

                <!-- District Filter -->
                <div class="flex items-center space-x-2">
                    <select 
                        id="district_filter" 
                        name="district"
                        class="filter-input w-48"
                        onchange="this.form.submit()"
                    >
                        <option value="">All Districts</option>
                        @foreach($districts ?? [] as $district)
                            <option value="{{ $district }}" {{ request('district') == $district ? 'selected' : '' }}>
                                {{ $district }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <!-- Submit Button -->
                <button type="submit" class="btn btn-primary btn-sm">
                    Filter
                </button>

                <!-- Clear Filters -->
                @if(request('duration') || request('search') || request('zone') || request('district'))
                    <a 
                        href="{{ route('readings.meter-readings.index') }}"
                        class="btn btn-secondary btn-sm space-x-1"
                    >
                        <i data-lucide="x" class="w-3 h-3"></i>
                        <span>Clear Filters</span>
                    </a>
                @endif

                <!-- Active Filters Count Badge -->
                @php
                    $activeFilters = collect([
                        request('duration') && request('duration') != 'today' ? request('duration') : null,
                        request('search'),
                        request('zone'),
                        request('district')
                    ])->filter()->count();
                @endphp
                
            </form>

            @if($unmetered->count() > 0)

                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Account #</th>
                                <th>Zone</th>
                                <th>CSA</th>
                                <th>Status Code</th>
                                <th>Reading Time</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </thead>

                        <tbody>

                            @foreach($unmetered as $reading)
                                <tr>

                                    <!-- Account Number -->
                                    <td class="font-medium whitespace-nowrap">
                                        <x-account-link :account="$reading->account" />
                                        
                                    </td>

                                    <!-- Zone -->
                                    <td class="whitespace-nowrap">
                                        {{ $reading->account->zone->name ?? '-' }}
                                    </td>

                                    <!-- Zone -->
                                    <td class="whitespace-nowrap">
                                         <x-csa-link :csa="$reading->csa" />
                                    </td>

                                    <!-- Previous reading -->
                                    <td class="whitespace-nowrap">
                                        {{ $reading->code->code ?? '-' }} {{ $reading->code->name ?? '-' }}
                                    </td>

                               

                                    <!-- Reading time -->
                                    <td class="whitespace-nowrap">
                                        {{ $reading->captured_at ? $reading->captured_at->format('Y-m-d H:i:s') : '-' }}
                                    </td>

                                    <!-- Actions -->
                                    <td class="text-right space-x-2 whitespace-nowrap">

                                        <!-- View -->
                                        <x-micro-button
                                            variant="view"
                                            href="{{ route('readings.unmetered.show', $reading) }}"
                                            icon="eye"
                                        >
                                            View
                                        </x-micro-button>

                                    </td>
                                </tr>
                            @endforeach

                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div class="pt-4 border-t border-gray-100">
                    {{ $unmetered->links() }}
                </div>

            @else

                <!-- Empty State -->
                <div class="p-10 text-center">
                    <div class="flex flex-col items-center space-y-3">
                        <i data-lucide="list-todo" class="w-12 h-12 text-gray-300"></i>
                        <p class="text-gray-500 text-sm font-medium">No readings found</p>
                        <p class="text-gray-400 text-xs">No meter readings match your current filters.</p>

                        @if(request('duration') || request('search') || request('zone') || request('district'))
                            <a 
                                href="{{ route('readings.unmetered.index') }}"
                                class="link inline-flex items-center text-xs mt-2"
                            >
                                <i data-lucide="x" class="w-3 h-3 mr-1"></i>
                                Clear all filters
                            </a>
                        @endif
                    </div>
                </div>

            @endif

        </div>
    </div>
</x-app-layout>