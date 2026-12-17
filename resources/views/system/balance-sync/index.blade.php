{{--
    Balance sync runs: schedule a run, follow the active one, browse history.

    Rendered by Admin\BalanceSyncController::index(), which provides:
      $activeRun         The pending, running or paused run, or null
      $runs              Paginated history of all runs, newest first
      $nextAutomaticRun  Start of the next automatic run, or null when automatic runs are off
      $autoIntervalHours BALANCE_SYNC_INTERVAL_HOURS
--}}
@php
    $primaryButton = 'inline-flex items-center px-3 py-2.5 bg-primary text-white text-xs font-medium rounded-md hover:bg-primary/90 transition disabled:opacity-50 disabled:cursor-not-allowed';

    $progress = $activeRun && $activeRun->total_accounts
        ? round($activeRun->processed_count / $activeRun->total_accounts * 100, 1)
        : 0;
@endphp

<x-app-layout>
    <x-slot:breadcrumb>
        <x-breadcrumb :items="[
            ['label' => 'System'],
            ['label' => 'Balance Sync'],
        ]"/>
    </x-slot:breadcrumb>

    <div
        class="p-6 space-y-6"
    >
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-medium text-gray-500">Balance Sync</h1>
                <p class="text-xs text-gray-500">Fetch every customer account's balance from the balance API, overnight (18:00 to 06:00) or now.</p>
               
            </div>

            <div class="flex items-center gap-2">
                {{-- A scheduled (pending) run can still be brought forward; a run in progress cannot. --}}
                <form method="POST" action="{{ route('systems.balance-sync.check-now') }}"
                      onsubmit="return confirm('{{ $activeRun ? 'Start the scheduled run now? It will run for 12 hours.' : 'Start checking all balances now? The run lasts up to 12 hours.' }}')">
                    @csrf
                    <button type="submit"
                            class="inline-flex items-center px-3 py-2.5 border border-primary text-primary text-xs font-medium rounded-md hover:bg-primary/10 transition disabled:opacity-50 disabled:cursor-not-allowed"
                            @disabled($activeRun && $activeRun->status !== 'pending')
                            title="{{ $activeRun && $activeRun->status !== 'pending' ? 'A run is already in progress.' : 'Start within a minute and run for up to 12 hours.' }}">
                        <i data-lucide="play" class="w-4 h-4 mr-2"></i>
                        Check Now
                    </button>
                </form>

                <form method="POST" action="{{ route('systems.balance-sync.trigger') }}" onsubmit="return confirm('Schedule a balance sync for the next 18:00 window?')">
                    @csrf
                    <button type="submit" class="{{ $primaryButton }}" @disabled($activeRun) title="{{ $activeRun ? 'A run is already scheduled or in progress.' : '' }}">
                        <i data-lucide="calendar-clock" class="w-4 h-4 mr-2"></i>
                        Schedule Sync
                    </button>
                </form>
            </div>
        </div>

        {{-- Active run --}}
        <div class="bg-white rounded-md p-4 space-y-4 border border-gray-200">
            <p class="text-gray-400 text-xs uppercase">Current run</p>

            @if(!$activeRun)
                <p class="text-sm text-gray-500">No run is scheduled. Use Check Now to start immediately, or Schedule Sync for the next 18:00 window.</p>
            @else
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="space-y-1">
                        <div class="flex items-center gap-3">
                            <a href="{{ route('systems.balance-sync.show', $activeRun) }}" class="text-lg font-medium text-gray-600 hover:text-primary">Run #{{ $activeRun->id }}</a>
                            @include('system.balance-sync._status', ['status' => $activeRun->status])
                        </div>
                
                        @if($activeRun->status === 'paused')
                            <p class="text-xs text-amber-600">
                                Paused by {{ $activeRun->meta['paused_by'] ?? 'a user' }}
                                {{ isset($activeRun->meta['paused_at']) ? \Illuminate\Support\Carbon::parse($activeRun->meta['paused_at'])->diffForHumans() : '' }}.
                                No requests are sent until it is resumed. It still closes at {{ $activeRun->scheduled_end->format('D, j M H:i') }}.
                            </p>
                        @endif
                        @if($activeRun->status === 'paused_api_down')
                            <p class="text-xs text-amber-600">
                                Paused because the balance API kept failing. It is checked every 10 minutes and resumes automatically when it responds.
                            </p>
                            @if(!empty($activeRun->meta['last_probe_error']))
                                <p class="text-xs text-red-500">
                                    Last check {{ \Illuminate\Support\Carbon::parse($activeRun->meta['last_probe_at'])->diffForHumans() }}:
                                    {{ $activeRun->meta['last_probe_error'] }}
                                </p>
                            @endif
                        @endif
                    </div>

                    <div class="flex items-center gap-3">
                        <a href="{{ route('systems.balance-sync.index') }}"
                           class="inline-flex items-center px-3 py-2.5 border border-gray-200 text-gray-500 text-xs font-medium rounded-md hover:bg-gray-50 transition"
                           title="Reload to see the latest progress.">
                            <i data-lucide="refresh-cw" class="w-4 h-4 mr-2"></i>
                            Refresh
                        </a>

                        @if(in_array($activeRun->status, ['running', 'paused_api_down'], true))
                            <form method="POST" action="{{ route('systems.balance-sync.pause', $activeRun) }}"
                                  onsubmit="return confirm('Pause run #{{ $activeRun->id }}? Requests to the balance API stop until you resume it.')">
                                @csrf
                                <button type="submit"
                                        class="inline-flex items-center px-3 py-2.5 border border-amber-400 text-amber-600 text-xs font-medium rounded-md hover:bg-amber-50 transition"
                                        title="Stop sending requests until you resume the run.">
                                    <i data-lucide="pause" class="w-4 h-4 mr-2"></i>
                                    Pause
                                </button>
                            </form>
                        @endif

                        @if(in_array($activeRun->status, \App\Models\BalanceSyncRun::PAUSED_STATUSES, true))
                            <form method="POST" action="{{ route('systems.balance-sync.resume', $activeRun) }}">
                                @csrf
                                <button type="submit" class="{{ $primaryButton }}"
                                        title="{{ $activeRun->status === 'paused' ? 'Continue sending requests.' : 'Check the balance API now and resume if it answers.' }}">
                                    <i data-lucide="play" class="w-4 h-4 mr-2"></i>
                                    Resume Now
                                </button>
                            </form>
                        @endif
                    </div>
                </div>

                @if($activeRun->status === 'pending')
                    <p class="text-sm text-gray-500">Starts {{ $activeRun->scheduled_start->isPast() ? 'within a minute' : 'at ' . $activeRun->scheduled_start->format('D, j M H:i') }}; accounts are queued when it starts.</p>
                @else
               

                    <div class="grid grid-cols-4 gap-4">
                        @foreach([
                            ['label' => 'Successful', 'value' => $activeRun->success_count, 'accent' => 'border-green-500 text-green-500'],
                            ['label' => 'Not found', 'value' => $activeRun->not_found_count, 'accent' => 'border-purple-400 text-purple-400'],
                            ['label' => 'Failed', 'value' => $activeRun->failed_count, 'accent' => 'border-red-400 text-red-400'],
                            ['label' => 'Remaining', 'value' => max(($activeRun->total_accounts ?? 0) - $activeRun->processed_count, 0), 'accent' => 'border-amber-400 text-amber-400'],
                        ] as $card)
                            <div class="bg-gray-50/70 border-t-8 {{ $card['accent'] }} rounded-sm px-4 py-3">
                                <h2 class="text-2xl font-bold">{{ number_format($card['value']) }}</h2>
                                <p class="text-gray-500 text-xs uppercase mt-1">{{ $card['label'] }}</p>
                            </div>
                        @endforeach
                    </div>
                     <p class="text-xs text-gray-500 mt-1 flex items-center">
                        <i data-lucide="calendar-sync" class="w-3.5 h-3.5 mr-1.5"></i>
                        @if($nextAutomaticRun)
                            Next automatic run:&nbsp;<span class="font-medium">{{ $nextAutomaticRun->format('D, j M H:i') }}</span>&nbsp;(every {{ $autoIntervalHours }} hours; any run restarts the count)
                        @else
                            Automatic runs are off (BALANCE_SYNC_INTERVAL_HOURS=0).
                        @endif
                    </p>
                @endif
            @endif
        </div>

        {{-- History --}}
        <div class="bg-white rounded-md p-4 space-y-4 border border-gray-200 overflow-x-auto">
            <p class="text-gray-400 text-xs uppercase">All runs</p>

            @if($runs->isEmpty())
                <p class="text-sm text-gray-500">No balance sync has been run yet.</p>
            @else
                <table class="min-w-full divide-y divide-gray-100">
                    <thead class="bg-gray-50">
                        <tr class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                            <th class="px-4 py-3">Run</th>
                            <th class="px-4 py-3">Window</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Results</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-100">
                        @foreach($runs as $run)
                            @php
                                $total = (int) $run->total_accounts;

                                // Bar segments as a share of all accounts; the grey track is what is left.
                                $segments = $total > 0 ? array_filter([
                                    'bg-green-500' => $run->success_count,
                                    'bg-purple-400' => $run->not_found_count,
                                    'bg-red-400' => $run->failed_count,
                                    'bg-orange-300' => $run->skipped_count,
                                ]) : [];

                                $problems = array_filter([
                                    'not found' => $run->not_found_count,
                                    'failed' => $run->failed_count,
                                    'not reached' => $run->skipped_count,
                                ]);
                            @endphp
                            <tr class="hover:bg-gray-50 transition text-xs text-gray-500 align-top">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <a href="{{ route('systems.balance-sync.show', $run) }}" class="font-medium text-gray-600 hover:text-primary">#{{ $run->id }}</a>
                                    <p class="text-gray-400">by {{ $run->triggeredBy?->name ?? 'system' }}</p>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <p>{{ $run->scheduled_start->format('j M H:i') }} → {{ $run->scheduled_end->format('j M H:i') }}</p>
                                    <p class="text-gray-400">
                                        {{ $run->completed_at ? 'Ended ' . $run->completed_at->format('j M H:i') : ($run->started_at ? 'Started ' . $run->started_at->format('j M H:i') : 'Not started') }}
                                    </p>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">@include('system.balance-sync._status', ['status' => $run->status])</td>
                                <td class="px-4 py-3 w-full">
                                    @if($total === 0)
                                        <span class="text-gray-400">-</span>
                                    @else
                                        <div class="flex h-1.5 w-full max-w-xs bg-gray-100 rounded-full overflow-hidden"
                                             title="{{ number_format($run->success_count) }} fetched, {{ number_format($run->not_found_count) }} not found, {{ number_format($run->failed_count) }} failed, {{ number_format($run->skipped_count) }} not reached">
                                            @foreach($segments as $color => $count)
                                                <div class="{{ $color }} h-full" style="width: {{ $count / $total * 100 }}%"></div>
                                            @endforeach
                                        </div>
                                        <p class="mt-1.5">
                                            <span class="text-green-600 font-medium">{{ number_format($run->success_count) }}</span>
                                            of {{ number_format($total) }} fetched
                                            @foreach($problems as $label => $count)
                                                <span class="text-gray-300">·</span> {{ number_format($count) }} {{ $label }}
                                            @endforeach
                                        </p>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <a href="{{ route('systems.balance-sync.show', $run) }}" class="text-primary hover:underline">View</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div class="p-4">
                    {{ $runs->links() }}
                </div>
            @endif
        </div>
    </div>
</x-app-layout>

{{-- TODO: None --}}
