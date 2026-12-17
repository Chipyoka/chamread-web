<x-app-layout>
    <div x-data="fieldIssuesManagement()" class="p-6 space-y-6">

        <x-slot:breadcrumb>
            <x-breadcrumb :items="[
                [
                    'label'=>'Readings'
                ],
                [
                    'label'=>'Customer Account Issues'
                ]
            ]"/>
        </x-slot:breadcrumb>

        <!-- Header -->
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-medium text-gray-500">Field Issues</h1>
                <p class="text-xs text-gray-500">
                    View and manage customer account issues reported
                </p>
            </div>

            @if(in_array(Auth::user()->role, ['ADMIN', 'IT', 'COMMERCIAL']))
                @if($issues->total() > 0)
                    <a
                        href="{{ route('readings.issues.export', request()->query()) }}"
                        class="btn btn-primary"
                    >
                        <i data-lucide="file-up" class="w-4 h-4 mr-2"></i>
                        Export Excel
                        <span class="ml-1.5 px-1.5 py-0.5 bg-white/20 rounded-sm text-[10px]">
                            {{ $issues->total() }}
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
            <form method="GET" action="{{ route('readings.issues.index') }}" class="filter-bar">
                
                <!-- Status Filter -->
                <div class="flex items-center space-x-2">
                    <select 
                        id="status_filter" 
                        name="status"
                        class="filter-input w-36"
                        onchange="this.form.submit()"
                    >
                        <option value="">All Statuses</option>
                        <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>Pending</option>
                        <option value="completed" {{ request('status') == 'completed' ? 'selected' : '' }}>Completed</option>
                        <option value="cancelled" {{ request('status') == 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                    </select>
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

                <!-- Search -->
                <div class="flex items-center space-x-2 flex-1 max-w-xs">
                    <div class="relative flex-1">
                        <input 
                            type="text" 
                            id="search" 
                            name="search"
                            placeholder="Search by Account, Name, Meter #..."
                            class="filter-input w-full pl-8"
                            value="{{ request('search') }}"
                        >
                        <i data-lucide="search" class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400"></i>
                    </div>
                </div>

                <!-- Date Range -->
                <div class="flex items-center space-x-2">
                    <input 
                        type="date" 
                        id="from" 
                        name="from"
                        class="filter-input w-36"
                        value="{{ request('from') }}"
                        placeholder="From"
                    >
                    <span class="text-gray-400 text-xs">to</span>
                    <input 
                        type="date" 
                        id="to" 
                        name="to"
                        class="filter-input w-36"
                        value="{{ request('to') }}"
                        placeholder="To"
                    >
                </div>

                <!-- Submit Button -->
                <button type="submit" class="btn btn-primary btn-sm">
                    Filter
                </button>

                <!-- Clear Filters -->
                @if(request('search') || request('status') || request('zone') || request('from') || request('to'))
                    <a 
                        href="{{ route('readings.issues.index') }}"
                        class="btn btn-secondary btn-sm space-x-1"
                    >
                        <i data-lucide="x" class="w-3 h-3"></i>
                        <span>Clear Filters</span>
                    </a>
                @endif

                <!-- Active Filters Count -->
                @php
                    $activeFilters = collect([
                        request('search'),
                        request('status'),
                        request('zone'),
                        request('from'),
                        request('to')
                    ])->filter()->count();
                @endphp
                
            </form>

            @if($issues->count() > 0)

                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Account #</th>
                                <th>Zone</th>
                                <th>Status</th>
                                <th>Reported By</th>
                                <th>Reported At</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </thead>

                        <tbody>

                            @foreach($issues as $issue)
                                <tr>

                                    <!-- Account Number -->
                                    <td class="font-medium whitespace-nowrap">
                                        <x-account-link :number="$issue->account_number" />
                                    </td>

                                    <!-- Zone -->
                                    <td class="whitespace-nowrap">
                                        {{ $issue->zone->name ?? '-' }}
                                    </td>

                                    <!-- Status -->
                                    <td class="whitespace-nowrap">
                                        <span class="
                                            px-2 py-1 text-xs rounded uppercase
                                            @if($issue->status === 'pending')
                                                bg-yellow-100 text-yellow-700
                                            @elseif($issue->status === 'completed')
                                                bg-green-100 text-green-700
                                            @elseif($issue->status === 'cancelled')
                                                bg-red-100 text-red-700
                                            @endif
                                        ">
                                            {{ $issue->status }}
                                        </span>
                                    </td>

                                    <!-- Reported By -->
                                    <td class="whitespace-nowrap">
                                        {{ $issue->reporter->name ?? '-' }}
                                    </td>

                                    <!-- Reported At -->
                                    <td class="whitespace-nowrap">
                                        {{ $issue->created_at->format('Y-m-d H:i') }}
                                    </td>

                                    <!-- Actions -->
                                    <td class="text-right space-x-2 whitespace-nowrap">
                                        <!-- View Button -->
                                        <button 
                                            type="button"
                                            x-on:click="$dispatch('open-modal', 'view-issue'); selectIssueForView(@js(array_merge($issue->toArray(), [
                                                'created_at' => $issue->created_at->format('Y-m-d H:i:s'),
                                                'updated_at' => $issue->updated_at->format('Y-m-d H:i:s'),
                                                'resolved_at' => $issue->resolved_at ? $issue->resolved_at->format('Y-m-d H:i:s') : null,
                                                'reporter_name' => $issue->reporter->name ?? null,
                                                'zone_name' => $issue->zone->name ?? null,
                                                'account_name' => $issue->customer_name ?? null,
                                                'meter_number' => $issue->meter_number ?? null,
                                                'issue_description' => $issue->comment ?? null,
                                                'issue_name' => $issue->issue ?? null,
                                                'phone' => $issue->phone ?? null,
                                            ])))"
                                            class="btn-action btn-action-view"
                                        >
                                            <i data-lucide="eye" class="w-3.5 h-3.5 mr-1"></i>
                                            View
                                        </button>
                                    </td>
                                </tr>
                            @endforeach

                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div class="pt-4 border-t border-gray-100">
                    {{ $issues->links() }}
                </div>

            @else

                <!-- Empty State -->
                <div class="p-10 text-center">
                    <div class="flex flex-col items-center space-y-3">
                        <i data-lucide="alert-circle" class="w-12 h-12 text-gray-300"></i>
                        <p class="text-gray-500 text-sm font-medium">No issues found</p>
                        <p class="text-gray-400 text-xs">No customer account issues match your current filters.</p>

                        @if(request('search') || request('status') || request('zone') || request('from') || request('to'))
                            <a 
                                href="{{ route('readings.issues.index') }}"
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

        <!-- 
        ==================================================================
        MODALS
        -->

        <!-- View Issue Modal -->
        <x-modal name="view-issue" size="lg" title="Issue Details">
            <div class="p-6">

                <template x-if="viewIssue">
                    <div class="mt-6 space-y-6">
                        <!-- Issue Header -->
                        <div class="pb-6 border-b border-gray-200">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h3 class="text-xl font-semibold text-gray-900">Account #<a class="link" :href="@js(route('readings.accounts.by-number', ['accountNumber' => '__NUMBER__'])).replace('__NUMBER__', encodeURIComponent(viewIssue.account_number))" x-text="viewIssue.account_number"></a></h3>
                                    <div class="flex items-center space-x-2 mt-1">
                                        <span class="text-xs text-gray-500" x-text="viewIssue.account_name || 'No account name'"></span>
                                        <span class="text-gray-300">|</span>
                                        <span class="text-xs text-gray-500" x-text="'Meter: ' + (viewIssue.meter_number || 'N/A')"></span>
                                        <span class="text-gray-300">|</span>
                                        <span class="text-xs text-gray-500" x-text="viewIssue.zone_name || 'No zone'"></span>
                                        <span class="text-gray-300">|</span>
                                        <span class="text-xs text-gray-500" x-text="viewIssue.phone || 'No Phone'"></span>
                                    </div>
                                </div>
                                <div>
                                    <span class="px-3 py-1 text-xs rounded-full uppercase font-medium"
                                        :class="{
                                            'bg-yellow-100 text-yellow-700': viewIssue.status === 'pending',
                                            'bg-green-100 text-green-700': viewIssue.status === 'completed',
                                            'bg-red-100 text-red-700': viewIssue.status === 'cancelled'
                                        }"
                                        x-text="viewIssue.status"
                                    ></span>
                                </div>
                            </div>
                        </div>

                        <!-- Issue Information Grid -->
                        <div class="grid grid-cols-2 gap-6 mt-2 max-h-[46dvh] overflow-y-auto thin-scrollbar">
                            <!-- Name -->
                            <div class="col-span-2 bg-gray-50 px-4 py-2 border border-gray-100">
                                <label class="block text-xxs font-medium text-gray-400 uppercase tracking-wide">Issue</label>
                                <div class="mt-1">
                                    <span class="text-sm text-gray-900" x-text="viewIssue.issue_name || 'No issue name provided'"></span>
                                </div>
                            </div>
                            <!-- Description -->
                            <div class="col-span-2 bg-gray-50 px-4 py-2 border border-gray-100">
                                <label class="block text-xxs font-medium text-gray-400 uppercase tracking-wide">Issue Description | Comment</label>
                                <div class="mt-1">
                                    <span class="text-sm text-gray-900" x-text="viewIssue.issue_description || 'No description provided'"></span>
                                </div>
                            </div>

                            <!-- Reported By -->
                            <div class="bg-gray-50 px-4 py-2 border border-gray-100">
                                <label class="block text-xxs font-medium text-gray-400 uppercase tracking-wide">Reported By</label>
                                <div class="mt-1">
                                    <span class="text-sm text-gray-900" x-text="viewIssue.reporter_name || 'Unknown'"></span>
                                </div>
                            </div>

                            <!-- Reported At -->
                            <div class="bg-gray-50 px-4 py-2 border border-gray-100">
                                <label class="block text-xxs font-medium text-gray-400 uppercase tracking-wide">Reported At</label>
                                <div class="mt-1">
                                    <span class="text-sm text-gray-900" x-text="viewIssue.created_at ? new Date(viewIssue.created_at).toLocaleString() : 'N/A'"></span>
                                </div>
                            </div>

                            <!-- Resolved At (if completed) -->
                            <div class="bg-gray-50 px-4 py-2 border border-gray-100" x-show="viewIssue.status === 'completed'">
                                <label class="block text-xxs font-medium text-gray-400 uppercase tracking-wide">Resolved At</label>
                                <div class="mt-1">
                                    <span class="text-sm text-gray-900" x-text="viewIssue.resolved_at ? new Date(viewIssue.resolved_at).toLocaleString() : 'N/A'"></span>
                                </div>
                            </div>

                            <!-- Last Updated -->
                            <div class="bg-gray-50 px-4 py-2 border border-gray-100" x-show="viewIssue.status === 'completed' || viewIssue.status === 'cancelled'">
                                <label class="block text-xxs font-medium text-gray-400 uppercase tracking-wide">Last Updated</label>
                                <div class="mt-1">
                                    <span class="text-sm text-gray-900" x-text="viewIssue.updated_at ? new Date(viewIssue.updated_at).toLocaleString() : 'N/A'"></span>
                                </div>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="pt-4 border-t border-gray-100 flex justify-between items-center">
                            <div class="flex items-center space-x-3 gap-4">
                                @if(in_array(Auth::user()->role, ['ADMIN', 'IT']))
                                    <!-- Mark Complete Button -->
                                    <template x-if="viewIssue.status === 'pending'">
                                        <form method="POST" 
                                            :action="issueStatusUrl(viewIssue.id)" 
                                            class="inline-block"
                                            x-on:submit.prevent="confirmComplete($event, viewIssue.account_number)"
                                        >
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="completed">
                                            <button type="submit" 
                                                class="btn btn-success">
                                                Mark as Completed
                                            </button>
                                        </form>
                                    </template>

                                    <!-- Cancel Button -->
                                    <template x-if="viewIssue.status === 'pending'">
                                        <form method="POST" 
                                            :action="issueStatusUrl(viewIssue.id)" 
                                            class="inline-block"
                                            x-on:submit.prevent="confirmCancel($event, viewIssue.account_number)"
                                        >
                                            @csrf
                                             @method('PATCH')
                                            <input type="hidden" name="status" value="cancelled">
                                            <button type="submit" 
                                                class="btn btn-danger">
                                                Cancel Issue
                                            </button>
                                        </form>
                                    </template>

                                    <!-- Status Message for resolved issues -->
                                    <template x-if="viewIssue.status === 'completed'">
                                        <span class="text-xs text-green-600 flex items-center space-x-1">
                                            <span>This issue has been resolved</span>
                                        </span>
                                    </template>

                                    <template x-if="viewIssue.status === 'cancelled'">
                                        <span class="text-xs text-red-600 flex items-center space-x-1">
                                            <span>This issue has been cancelled</span>
                                        </span>
                                    </template>
                                @endif
                            </div>

                            <!-- Close Modal Button -->
                            <button type="button" 
                                x-on:click="$dispatch('close-modal', 'view-issue')"
                                class="btn btn-secondary">
                                Close
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </x-modal>

    </div>

    @push('scripts')
        <script>
            document.addEventListener('alpine:init', () => {
                Alpine.data('fieldIssuesManagement', () => ({
                    // ----- View issue state -----
                    viewIssue: null,

                    // ----- URL template for the update-status route -----
                    // A real (non-empty) dummy ID is passed to route() so Laravel
                    // can successfully generate the URL, then we swap the
                    // placeholder for the real issue ID at runtime.
                    issueStatusUrlTemplate: @js(route('readings.issues.update-status', ['customerAccountIssue' => '__ISSUE_ID__'])),

                    // ----- Build the real action URL for a given issue id -----
                    issueStatusUrl(id) {
                        return this.issueStatusUrlTemplate.replace('__ISSUE_ID__', id);
                    },

                    // ----- Select issue for viewing -----
                    selectIssueForView(issue) {
                        this.viewIssue = issue;
                        // Re-initialize Lucide icons after view update
                        this.$nextTick(() => {
                            if (typeof lucide !== 'undefined') {
                                lucide.createIcons();
                            }
                        });
                    },

                    // ----- Confirm complete -----
                    confirmComplete(event, accountNumber) {
                        appConfirm({ title: 'Complete issue', message: `Mark this issue for account #${accountNumber} as completed?`, confirmText: 'Mark completed' })
                            .then(ok => ok && event.target.closest('form').submit());
                    },

                    // ----- Confirm cancel -----
                    confirmCancel(event, accountNumber) {
                        appConfirm({ title: 'Cancel issue', message: `Cancel this issue for account #${accountNumber}?`, confirmText: 'Cancel issue', cancelText: 'Keep it', variant: 'danger' })
                            .then(ok => ok && event.target.closest('form').submit());
                    }
                }));
            });
        </script>
    @endpush
</x-app-layout>