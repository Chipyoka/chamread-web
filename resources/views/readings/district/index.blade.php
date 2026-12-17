<x-app-layout>
    <div class="p-6 space-y-6" x-data="">
        <x-slot:breadcrumb>
            <x-breadcrumb :items="[
                [
                    'label' => 'Readings'
                ],
                [
                    'label' => 'Districts'
                ]
            ]"/>
        </x-slot:breadcrumb>

        <!-- Header -->
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-medium text-gray-500">Districts</h1>
                <p class="text-xs text-gray-500">
                    Manage Districts
                </p>
            </div>
        </div>

        <!-- Table -->
        <div class="card space-y-4 overflow-hidden">

            <!-- Filter Section -->
            <form method="GET" action="{{ route('readings.districts.index') }}" class="filter-bar">
                <!-- Search by Name / Short Code -->
                <div class="flex items-center space-x-2 flex-1 max-w-xs">
                    <div class="relative flex-1">
                        <input
                            type="text"
                            id="search"
                            name="search"
                            placeholder="Search by name..."
                            class="filter-input w-full pl-8"
                            value="{{ request('search') }}"
                        >
                        <i data-lucide="search" class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400"></i>
                    </div>
                </div>

                <!-- Submit Button -->
                <button type="submit" class="btn btn-primary btn-sm">
                    Filter
                </button>

                <!-- Clear Filters -->
                @if(request('search'))
                    <a
                        href="{{ route('readings.districts.index') }}"
                        class="btn btn-secondary btn-sm space-x-1"
                    >
                        <i data-lucide="x" class="w-3 h-3"></i>
                        <span>Clear Filters</span>
                    </a>
                @endif

                <!-- Active Filters Count Badge -->
                @php
                    $activeFilters = collect([
                        request('search'),
                    ])->filter()->count();
                @endphp

                @if($activeFilters > 0)
                    <span class="text-[10px] bg-gray-100 text-gray-500 px-2 py-0.5 rounded-full">
                        {{ $activeFilters }} filter{{ $activeFilters > 1 ? 's' : '' }} active
                    </span>
                @endif

            </form>

            @if($districts->count() > 0)

                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>District</th>
                                <th>Team</th>
                                <th>Total</th>
                                <th>Metered</th>
                                <th>Read</th>
                                <th>Completion</th>
                                <th>Status</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </thead>

                        <tbody>

                            @foreach($districts as $district)
                                <tr>

                                    <!-- Short Code -->
                                    <td class="font-medium">
                                        {{ $district->short_code ?? '-' }}
                                    </td>

                                    <!-- Team Count -->
                                    <td class="whitespace-nowrap">
                                        <span class="inline-flex items-center px-2 py-0.5 bg-slate-100 text-slate-600 rounded-sm text-[10px] font-medium">
                                            {{ $district->team_count ?? 0 }}
                                        </span>
                                    </td>

                                    <!-- Accounts total -->
                                    <td class="font-medium whitespace-nowrap">
                                        {{ $district->accounts_total ?? 0 }}
                                    </td>

                                    <!-- Accounts metered -->
                                    <td class="whitespace-nowrap">
                                        {{ number_format($district->accounts_metered ?? 0) }}
                                    </td>

                                    <!-- Accounts Read -->
                                    <td class="whitespace-nowrap">
                                        {{ number_format($district->accounts_read ?? 0) }}
                                    </td>

                                    <!-- Completion Rate -->
                                    <td class="whitespace-nowrap">
                                        @if($currentCycle)
                                            @php $rate = $district->completion_rate ?? 0; @endphp
                                            <span class="font-medium
                                                {{ $rate >= 75 ? 'text-green-600' : ($rate >= 40 ? 'text-amber-500' : 'text-rose-500') }}
                                            ">
                                                {{ $rate }}%
                                            </span>
                                        @else
                                            <span class="text-gray-400">-</span>
                                        @endif
                                    </td>

                                    <!-- Status -->
                                    <td class="whitespace-nowrap">
                                        @if($district->status === 'active')
                                            <span class="px-2 py-1 text-xs font-medium bg-green-100 text-green-700 rounded">
                                                Active
                                            </span>
                                        @else
                                            <span class="px-2 py-1 text-xs font-medium bg-gray-100 text-gray-500 rounded">
                                                Inactive
                                            </span>
                                        @endif
                                    </td>

                                    <!-- Actions -->
                                    <td class="text-right space-x-2 whitespace-nowrap">
                                        <x-micro-button
                                            variant="view"
                                            href="{{ route('readings.districts.show', $district) }}"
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
                    {{ $districts->links() }}
                </div>

            @else

                <!-- Empty State -->
                <div class="p-10 text-center">
                    <div class="flex flex-col items-center space-y-3">
                        <i data-lucide="map-pin" class="w-12 h-12 text-gray-300"></i>
                        <p class="text-gray-500 text-sm font-medium">No districts found</p>
                        <p class="text-gray-400 text-xs">Districts are managed by the IT Department.</p>

                        @if(request('search'))
                            <a
                                href="{{ route('readings.districts.index') }}"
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