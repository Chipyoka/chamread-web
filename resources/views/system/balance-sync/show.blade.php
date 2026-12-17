{{--
    One balance sync run: summary and per-account results.

    Rendered by Admin\BalanceSyncController::show(), which provides:
      $run           The BalanceSyncRun, with triggeredBy
      $items         Paginated BalanceSyncItems (not found and failed first), filtered by status/search
      $statusCounts  Item count per status for the whole run
      $itemStatuses  Statuses offered as filters
--}}
@php
    $inputClasses = 'text-xs border-gray-200 focus:ring-primary focus:border-primary text-gray-500 bg-gray-50 px-3 py-1.5 rounded-sm';
    $activeStatus = request('status');
    $meta = $run->meta ?? [];
@endphp

<x-app-layout>
    <x-slot:breadcrumb>
        <x-breadcrumb :items="[
            ['label' => 'System'],
            ['label' => 'Balance Sync', 'url' => route('systems.balance-sync.index')],
            ['label' => 'Run #' . $run->id],
        ]"/>
    </x-slot:breadcrumb>

    <div class="p-6 space-y-6">
        <div class="flex items-center justify-between">
            <div>
                <div class="flex items-center gap-3">
                    <h1 class="text-2xl font-medium text-gray-500">Balance Sync Run #{{ $run->id }}</h1>
                    @include('system.balance-sync._status', ['status' => $run->status])
                </div>
                <p class="text-xs text-gray-500">
                    Window {{ $run->scheduled_start->format('D, j M H:i') }} → {{ $run->scheduled_end->format('D, j M H:i') }}
                    · Scheduled by {{ $run->triggeredBy?->name ?? 'system' }} on {{ $run->requested_at->format('j M Y H:i') }}
                </p>
            </div>

            <a href="{{ route('systems.balance-sync.index') }}" class="inline-flex items-center px-3 py-2.5 border border-gray-200 text-gray-500 text-xs font-medium rounded-md hover:bg-gray-50 transition">
                <i data-lucide="arrow-left" class="w-4 h-4 mr-2"></i>
                Back to runs
            </a>
        </div>

        {{-- Summary --}}
        <div class="bg-white rounded-md p-4 space-y-4 border border-gray-200">
            <div class="grid grid-cols-2 md:grid-cols-6 gap-4">
                @foreach([
                    ['label' => 'Accounts', 'value' => $run->total_accounts, 'accent' => 'border-primary text-primary'],
                    ['label' => 'Processed', 'value' => $run->processed_count, 'accent' => 'border-slate-400 text-slate-400'],
                    ['label' => 'Successful', 'value' => $run->success_count, 'accent' => 'border-green-500 text-green-500'],
                    ['label' => 'Not found', 'value' => $run->not_found_count, 'accent' => 'border-purple-400 text-purple-400'],
                    ['label' => 'Failed', 'value' => $run->failed_count, 'accent' => 'border-red-400 text-red-400'],
                    ['label' => 'Not reached', 'value' => $run->skipped_count, 'accent' => 'border-orange-400 text-orange-400'],
                ] as $card)
                    <div class="bg-gray-50/70 border-t-8 {{ $card['accent'] }} rounded-sm px-4 py-3">
                        <h2 class="text-2xl font-bold">{{ $card['value'] !== null ? number_format($card['value']) : '-' }}</h2>
                        <p class="text-gray-500 text-xs uppercase mt-1">{{ $card['label'] }}</p>
                    </div>
                @endforeach
            </div>

            <dl class="grid grid-cols-2 md:grid-cols-4 gap-4 text-xs">
                <div>
                    <dt class="text-gray-400 uppercase">Started</dt>
                    <dd class="text-gray-500">{{ $run->started_at?->format('j M Y H:i') ?? '-' }}</dd>
                </div>
                <div>
                    <dt class="text-gray-400 uppercase">Completed</dt>
                    <dd class="text-gray-500">{{ $run->completed_at?->format('j M Y H:i') ?? '-' }}</dd>
                </div>
                @if(!empty($meta['note']))
                    <div>
                        <dt class="text-gray-400 uppercase">Note</dt>
                        <dd class="text-gray-500">{{ $meta['note'] }}</dd>
                    </div>
                @endif
                @if(!empty($meta['paused_at']) || !empty($meta['resumed_at']))
                    <div>
                        <dt class="text-gray-400 uppercase">API outage</dt>
                        <dd class="text-gray-500">
                            @if(!empty($meta['paused_at'])) Paused {{ \Illuminate\Support\Carbon::parse($meta['paused_at'])->format('j M H:i') }} @endif
                            @if(!empty($meta['resumed_at'])) · Resumed {{ \Illuminate\Support\Carbon::parse($meta['resumed_at'])->format('j M H:i') }} @endif
                        </dd>
                    </div>
                @endif
            </dl>
        </div>

        {{-- Items --}}
        <div class="bg-white rounded-md p-4 space-y-4 border border-gray-200 overflow-x-auto">
            <form method="GET" action="{{ route('systems.balance-sync.show', $run) }}" class="flex flex-wrap items-center gap-3 pb-4 border-b border-gray-100">
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('systems.balance-sync.show', [$run, 'search' => request('search')]) }}"
                       class="px-3 py-1.5 text-xs rounded-sm border {{ $activeStatus ? 'border-gray-200 text-gray-500' : 'border-primary text-primary' }}">
                        All ({{ number_format($statusCounts->sum()) }})
                    </a>
                    @foreach($itemStatuses as $status)
                        <a href="{{ route('systems.balance-sync.show', [$run, 'status' => $status, 'search' => request('search')]) }}"
                           class="px-3 py-1.5 text-xs rounded-sm border {{ $activeStatus === $status ? 'border-primary text-primary' : 'border-gray-200 text-gray-500' }}">
                            {{ ucfirst(str_replace('_', ' ', $status)) }} ({{ number_format($statusCounts[$status] ?? 0) }})
                        </a>
                    @endforeach
                </div>

                @if($activeStatus)
                    <input type="hidden" name="status" value="{{ $activeStatus }}">
                @endif

                <div class="relative ml-auto">
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Search account number..." class="{{ $inputClasses }} w-56 pl-8">
                    <i data-lucide="search" class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400"></i>
                </div>

                <a href="{{ route('systems.balance-sync.export', [$run, 'status' => $activeStatus, 'search' => request('search')]) }}"
                   class="inline-flex items-center px-3 py-1.5 border border-gray-200 text-gray-500 text-xs font-medium rounded-sm hover:bg-gray-50 transition">
                    <i data-lucide="download" class="w-3.5 h-3.5 mr-1.5"></i>
                    Export CSV
                </a>
            </form>

            @if($items->isEmpty())
                <p class="text-sm text-gray-500">No accounts match these filters.</p>
            @else
                <table class="min-w-full divide-y divide-gray-100">
                    <thead class="bg-gray-50">
                        <tr class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                            <th class="px-4 py-3">Account</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Balance</th>
                            <th class="px-4 py-3 text-right">API calls</th>
                            <th class="px-4 py-3">Message</th>
                            <th class="px-4 py-3">Updated</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-100">
                        @foreach($items as $item)
                            <tr class="hover:bg-gray-50 transition text-xs text-gray-500">
                                <td class="px-4 py-3 font-medium">{{ $item->account_number }}</td>
                                <td class="px-4 py-3">@include('system.balance-sync._status', ['status' => $item->status])</td>
                                <td class="px-4 py-3 text-right">{{ $item->balance !== null ? number_format((float) $item->balance, 2) : '-' }}</td>
                                <td class="px-4 py-3 text-right">{{ $item->attempts }}</td>
                                <td class="px-4 py-3 max-w-xs truncate {{ $item->status === 'not_found' ? 'text-purple-600' : 'text-red-500' }}" title="{{ $item->last_error }}">{{ $item->last_error ?? '-' }}</td>
                                <td class="px-4 py-3">{{ $item->updated_at?->format('j M H:i') ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div class="p-4">
                    {{ $items->links() }}
                </div>
            @endif
        </div>
    </div>
</x-app-layout>

{{-- TODO: None --}}
