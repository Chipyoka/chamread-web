{{--
    Status badge for a balance sync run or item.
    Expects $status: any BalanceSyncRun or BalanceSyncItem status string.
--}}
@php
    $badgeClasses = match ($status) {
        'running' => 'bg-blue-100 text-blue-700',
        'pending' => 'bg-gray-100 text-gray-600',
        'paused', 'paused_api_down' => 'bg-amber-100 text-amber-700',
        'completed', 'success' => 'bg-green-100 text-green-700',
        'completed_with_gaps', 'not_attempted' => 'bg-orange-100 text-orange-700',
        'failed', 'cancelled' => 'bg-red-100 text-red-700',
        'not_found' => 'bg-purple-100 text-purple-700',
        default => 'bg-gray-100 text-gray-600',
    };

    $badgeLabel = match ($status) {
        'paused_api_down' => 'Paused (API down)',
        default => ucfirst(str_replace('_', ' ', $status)),
    };
@endphp
<span class="px-2 py-1 text-xs font-medium rounded {{ $badgeClasses }}">{{ $badgeLabel }}</span>

{{-- TODO: None --}}
