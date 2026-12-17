<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BalanceSyncItem;
use App\Models\BalanceSyncRun;
use App\Services\AuditLogService;
use App\Services\BalanceSyncResumer;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * System Admin screens for account balance sync runs: schedule a run, follow
 * the active one, and browse past runs and their per-account results.
 *
 * Runs are executed by the balance:* console commands and
 * FetchAccountBalanceJob; this controller only schedules and reports.
 */
class BalanceSyncController extends Controller
{
    /** Item statuses offered as filters on the run detail page. */
    private const ITEM_STATUSES = ['pending', 'success', 'not_found', 'failed', 'not_attempted'];

    /** How long a run started with "Check now" may keep going. */
    private const CHECK_NOW_HOURS = 12;

    public function __construct(
        private AuditLogService $auditLog
    ) {}

    /**
     * Schedule a run for the next 18:00-06:00 window.
     *
     * Only one run may be pending, running or paused at a time. Answers JSON
     * for API callers and redirects back with a flash message for the screen.
     */
    public function trigger(Request $request): JsonResponse|RedirectResponse
    {
        $active = BalanceSyncRun::whereIn('status', BalanceSyncRun::ACTIVE_STATUSES)->first();

        if ($active) {
            $message = "A sync is already {$active->status} (run #{$active->id}), scheduled {$active->scheduled_start->format('D, j M H:i')}.";

            return $request->expectsJson()
                ? response()->json(['message' => $message], 409)
                : back()->with('warning', $message);
        }

        $run = BalanceSyncRun::scheduleNextWindow($request->user()?->id);

        $this->auditLog->log('CREATE', 'Balance sync run scheduled', ['run_id' => $run->id]);

        $message = "Sync scheduled: {$run->scheduled_start->format('D, j M H:i')} → {$run->scheduled_end->format('D, j M H:i')}.";

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'run' => $run])
            : back()->with('success', $message);
    }

    /**
     * Start checking balances now instead of waiting for 18:00.
     *
     * A run that is scheduled but not started is moved to start now; otherwise
     * a new run is created. Either way the run lasts CHECK_NOW_HOURS and
     * balance:dispatch-run starts it within a minute. Refused while a run is
     * already in progress.
     */
    public function checkNow(Request $request): JsonResponse|RedirectResponse
    {
        $active = BalanceSyncRun::whereIn('status', BalanceSyncRun::ACTIVE_STATUSES)->first();

        if ($active && $active->status !== 'pending') {
            $message = "Run #{$active->id} is already in progress.";

            return $request->expectsJson()
                ? response()->json(['message' => $message], 409)
                : back()->with('warning', $message);
        }

        $start = now();
        $end = $start->copy()->addHours(self::CHECK_NOW_HOURS);

        if ($active) {
            $active->update(['scheduled_start' => $start, 'scheduled_end' => $end]);
            $run = $active;
            $operation = 'Scheduled balance sync run moved to start now';
        } else {
            $run = BalanceSyncRun::create([
                'triggered_by' => $request->user()?->id,
                'requested_at' => $start,
                'scheduled_start' => $start,
                'scheduled_end' => $end,
                'status' => 'pending',
            ]);
            $operation = 'Balance sync run started now';
        }

        $this->auditLog->log('CREATE', $operation, ['run_id' => $run->id]);

        $message = "Run #{$run->id} starts within a minute and runs until {$end->format('D, j M H:i')}.";

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'run' => $run])
            : back()->with('success', $message);
    }

    /**
     * Pause a run in progress. Its jobs wait in the queue without calling the
     * API until someone resumes it; nothing resumes it automatically. The run
     * still closes at its scheduled end.
     *
     * A run paused because the API was down can also be paused here, which
     * stops the automatic resume.
     */
    public function pause(Request $request, BalanceSyncRun $run): JsonResponse|RedirectResponse
    {
        $paused = BalanceSyncRun::whereKey($run->id)
            ->whereIn('status', ['running', 'paused_api_down'])
            ->update([
                'status' => 'paused',
                'meta' => json_encode(array_merge($run->meta ?? [], [
                    'paused_at' => now()->toIso8601String(),
                    'paused_by' => $request->user()?->name,
                ])),
                'updated_at' => now(),
            ]);

        if (! $paused) {
            $message = "Run #{$run->id} is not in progress, so it cannot be paused.";

            return $request->expectsJson()
                ? response()->json(['message' => $message], 409)
                : back()->with('warning', $message);
        }

        $this->auditLog->log('UPDATE', 'Balance sync run paused', ['run_id' => $run->id]);

        $message = "Run #{$run->id} paused. Requests stop within a few seconds; use Resume Now to continue.";

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : back()->with('success', $message);
    }

    /**
     * Resume a paused run. A run paused by a user resumes immediately. A run
     * paused because the API was down is resumed only if an API probe
     * succeeds; otherwise it stays paused and the reason is shown.
     */
    public function resume(Request $request, BalanceSyncRun $run, BalanceSyncResumer $resumer): JsonResponse|RedirectResponse
    {
        $error = $resumer->tryResume($run, 'by ' . ($request->user()?->name ?? 'a user'));

        if ($error !== null) {
            $message = "Run #{$run->id} is still paused: the balance API check failed ({$error}).";

            return $request->expectsJson()
                ? response()->json(['message' => $message], 409)
                : back()->with('warning', $message);
        }

        $this->auditLog->log('UPDATE', 'Balance sync run resumed', ['run_id' => $run->id]);

        $message = "Run #{$run->id} resumed.";

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : back()->with('success', $message);
    }

    /**
     * The active run, if any, and the history of runs.
     */
    public function index(): View
    {
        $activeRun = BalanceSyncRun::with('triggeredBy:id,name')
            ->whereIn('status', BalanceSyncRun::ACTIVE_STATUSES)
            ->latest('id')
            ->first();

        $runs = BalanceSyncRun::with('triggeredBy:id,name')
            ->orderByDesc('id')
            ->paginate(20);

        $nextAutomaticRun = BalanceSyncRun::nextAutomaticStart();
        $autoIntervalHours = (int) config('services.balance_api.auto_interval_hours');

        return view('system.balance-sync.index', compact('activeRun', 'runs', 'nextAutomaticRun', 'autoIntervalHours'));
    }

    /**
     * One run's summary and its items, filterable by status and account number.
     */
    public function show(Request $request, BalanceSyncRun $run): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(self::ITEM_STATUSES)],
            'search' => ['nullable', 'string', 'max:64'],
        ]);

        $items = $this->filteredItems($run, $filters)
            ->paginate(50)
            ->withQueryString();

        $statusCounts = BalanceSyncItem::where('run_id', $run->id)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $run->load('triggeredBy:id,name');

        return view('system.balance-sync.show', [
            'run' => $run,
            'items' => $items,
            'statusCounts' => $statusCounts,
            'itemStatuses' => self::ITEM_STATUSES,
        ]);
    }

    /**
     * Download the run's items as CSV, using the same filters as show().
     * Streamed in chunks so large runs do not load into memory.
     */
    public function export(Request $request, BalanceSyncRun $run): StreamedResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(self::ITEM_STATUSES)],
            'search' => ['nullable', 'string', 'max:64'],
        ]);

        $filename = "balance-sync-run-{$run->id}" . (! empty($filters['status']) ? "-{$filters['status']}" : '') . '.csv';

        return response()->streamDownload(function () use ($run, $filters) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Account number', 'Customer name', 'Status', 'Balance', 'API calls', 'Message', 'Updated']);

            $this->filteredItems($run, $filters)
                ->leftJoin('customer_accounts', 'customer_accounts.account_number', '=', 'balance_sync_items.account_number')
                ->select('balance_sync_items.*', 'customer_accounts.customer_name')
                ->lazy(1000)
                ->each(fn (BalanceSyncItem $item) => fputcsv($handle, [
                    $item->account_number,
                    $item->customer_name,
                    $item->status,
                    $item->balance,
                    $item->attempts,
                    $item->last_error,
                    $item->updated_at?->format('Y-m-d H:i'),
                ]));

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * Items of $run matching the status and account-number filters, problems
     * first.
     *
     * @param  array{status?: string|null, search?: string|null}  $filters
     */
    private function filteredItems(BalanceSyncRun $run, array $filters): HasMany
    {
        return $run->items()
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('balance_sync_items.status', $status))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where('balance_sync_items.account_number', 'like', "%{$search}%"))
            ->orderByRaw("CASE balance_sync_items.status WHEN 'not_found' THEN 0 WHEN 'failed' THEN 1 WHEN 'not_attempted' THEN 2 WHEN 'pending' THEN 3 ELSE 4 END")
            ->orderBy('balance_sync_items.account_number');
    }
}

// TODO: None
