<x-app-layout>
    <div class="p-6 space-y-6" x-data="">
        <x-slot:breadcrumb>
            <x-breadcrumb :items="[
                [
                    'label'=>'Readings'
                ],
                [
                    'label'=>'Accounts'
                ]
            ]"/>
        </x-slot:breadcrumb>
        
        <!-- Header -->
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-medium text-gray-500">Customer Accounts</h1>
                <p class="text-xs text-gray-500">
                    Manage Customer Accounts
                </p>
            </div>

            @if(in_array(Auth::user()->role, ['ADMIN', 'IT', 'COMMERCIAL']))
                @if($accounts->total() > 0)
                    <div>

                        <a
                            href="{{ route('readings.accounts.export.excel', request()->query()) }}"
                            class="btn btn-primary"
                        >
                            <i data-lucide="file-up" class="w-4 h-4 mr-2"></i>
                            Export Excel
                            <span class="ml-1.5 px-1.5 py-0.5 bg-white/20 rounded-sm text-[10px]">
                                {{ $accounts->total() }}
                            </span>
                        </a>
                        <button
                                x-on:click="$dispatch('open-modal', 'export-more')"
                                class="btn btn-secondary"
                            >
                            <i data-lucide="sliders-horizontal" class="w-4 h-4 mr-2"></i>
                                Options
                        </button>
                    </div>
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
            <form method="GET" action="{{ route('readings.accounts.index') }}" class="filter-bar">
                <!-- Search by Account Number -->
                <div class="flex items-center space-x-2 flex-1 max-w-xs">
                    <div class="relative flex-1">
                        <input 
                            type="text" 
                            id="search" 
                            name="search"
                            placeholder="Search by Account #..."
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

                <!-- Category Filter -->
                <div class="flex items-center space-x-2">
                    <select 
                        id="category_filter" 
                        name="category"
                        class="filter-input w-48"
                        onchange="this.form.submit()"
                    >
                        <option value="">All Categories</option>
                        <option value="domestic" {{ request('category') == 'domestic' ? 'selected' : '' }}>Domestic</option>
                        <option value="commercial" {{ request('category') == 'commercial' ? 'selected' : '' }}>Commercial</option>
                    </select>
                </div>

                <!-- account status Filter -->
                <div class="flex items-center space-x-2">
                    <select 
                        id="status_filter" 
                        name="status"
                        class="filter-input w-48"
                        onchange="this.form.submit()"
                    >
                        <option value="">All Meter Status</option>
                        <option value="metered" {{ request('status') == 'metered' ? 'selected' : '' }}>Metered</option>
                        <option value="unmetered" {{ request('status') == 'unmetered' ? 'selected' : '' }}>Unmetered</option>
                    </select>
                </div>

                <!-- Submit Button -->
                <button type="submit" class="btn btn-primary btn-sm">
                    Filter
                </button>

                <!-- Clear Filters -->
                @if(request('zone') || request('search') || request('category'))
                    <a 
                        href="{{ route('readings.accounts.index') }}"
                        class="btn btn-secondary btn-sm space-x-1"
                    >
                        <i data-lucide="x" class="w-3 h-3"></i>
                        <span>Clear Filters</span>
                    </a>
                @endif

                <!-- Active Filters Count Badge -->
                @php
                    $activeFilters = collect([
                        request('zone'),
                        request('search'),
                        request('category')
                    ])->filter()->count();
                @endphp
                
                @if($activeFilters > 0)
                    <span class="text-[10px] bg-gray-100 text-gray-500 px-2 py-0.5 rounded-full">
                        {{ $activeFilters }} filter{{ $activeFilters > 1 ? 's' : '' }} active
                    </span>
                @endif

            
            </form>

            @if($accounts->count() > 0)

                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Account #</th>
                                <th>Meter #</th>
                                <th>Customer Name</th>
                                <th>Phone</th>
                                <th>Zone</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </thead>

                        <tbody>

                            @foreach($accounts as $account)
                                <tr>

                                    <!-- Account Number -->
                                    <td class="font-medium">
                                        <x-account-link :account="$account" />
                                        @if($account->flags->isNotEmpty())
                                          <div title="flagged" class="w-2 h-2 rounded-full bg-amber-300 animate-pulse inline-block ml-1"></div>
                                        @endif
                                    </td>

                                    <!-- Meter Number -->
                                    <td class="whitespace-nowrap">
                                        {{ $account->meter_number ?? '-' }}
                                    </td>

                                    <!-- Customer Name -->
                                    <td class="font-medium whitespace-nowrap">
                                        {{ $account->customer_name }}
                                    </td>

                                    <!-- Phone -->
                                    <td class="whitespace-nowrap">
                                        {{ $account->phone ?? '-' }}
                                    </td>
                                    
                                    <!-- Zone -->
                                    <td class="whitespace-nowrap">
                                        {{ $account->zone->name ?? '-' }}
                                    </td>

                                    <!-- Actions -->
                                    <td class="text-right space-x-2 whitespace-nowrap">
                                        <!-- View -->
                                        <x-micro-button
                                            variant="view"
                                            href="{{ route('readings.accounts.show', $account) }}"
                                            icon="eye"
                                        >
                                            View Details
                                        </x-micro-button>
                                    </td>
                                </tr>
                            @endforeach

                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div class="pt-4 border-t border-gray-100">
                    {{ $accounts->links() }}
                </div>

            @else

                <!-- Empty State -->
                <div class="p-10 text-center">
                    <div class="flex flex-col items-center space-y-3">
                        <i data-lucide="file-text" class="w-12 h-12 text-gray-300"></i>
                        <p class="text-gray-500 text-sm font-medium">No accounts found</p>
                        <p class="text-gray-400 text-xs">Contact the IT Department to load customer accounts.</p>

                        @if(request('zone') || request('search') || request('category'))
                            <a 
                                href="{{ route('readings.accounts.index') }}"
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


     <!-- upload file modal -->
    <x-modal name="export-more" size="md" title="Accounts Export Options">
        <div class="p-6">

            <div class="">
    
                <form 
                    method="POST"
                    action="{{ route('readings.accounts.export.filtered') }}"
                    enctype="multipart/form-data"
                    class="space-y-5"
                >
                    @csrf
    
                    <!--  Billing Cycle  -->
                    <div>
                        <label for="billing_cycle_id" class="block text-sm font-medium text-gray-700">Select Cycle</label>
    
                        <select
                            name="billing_cycle_id"
                            class="mt-1 block w-full border py-2 border-gray-300 rounded-sm shadow-sm focus:border-primary focus:ring-primary sm:text-sm @error('billing_cycle_id') border-red-500 @enderror"
                            required
                        >
                            <option value="">
                                Select billing cycle
                            </option>
                            @foreach($billingCycles as $cycle)
                                <option value="{{ $cycle->id }}">
                                    {{ $cycle->name ?? 'Cycle '.$cycle->id }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Filter -->
                    <div>
                        <label for="filter" class="block text-sm font-medium text-gray-700">Select option</label>
    
                        <select
                            name="filter"
                            class="mt-1 block w-full border py-2 border-gray-300 rounded-sm shadow-sm focus:border-primary focus:ring-primary sm:text-sm @error('filter') border-red-500 @enderror"
                            required
                        >
                            <option value="">
                                Select filter option
                            </option>
                            <option value="not_assigned"> Not Assigned</option>
                            <option value="not_read"> Not Read</option>
                            <option value="phone_edited"> Phone edited</option>
                            <option value="billing_area_edited"> Billing Area edited</option>
                            <option value="meter_number_edited"> Meter Number edited</option>
                        </select>
                    </div>
    
                    
    
                    <!-- {{-- Submit --}} -->
                    <div>
                        <button
                            type="submit"
                            class="btn btn-primary"
                        >
                            Export Accounts
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </x-modal>

</x-app-layout>