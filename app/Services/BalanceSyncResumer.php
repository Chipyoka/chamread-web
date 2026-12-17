<?php

namespace App\Services;

use App\Jobs\FetchAccountBalanceJob;
use App\Models\BalanceSyncItem;
use App\Models\BalanceSyncRun;
use App\Models\SystemNotification;
use Throwable;

/**
 * Resumes a paused balance sync run.
 *
 * A run paused by the circuit breaker ('paused_api_down') resumes only once
 * the balance API answers again. A run paused by a user ('paused') resumes
 * without a probe: the user decided to continue, and the circuit breaker
 * pauses it again if the API is failing.
 *
 * Used by balance:resume-paused (automatically, for 'paused_api_down' only)
 * and by the "Resume Now" button on the Balance Sync screen.
 */
class BalanceSyncResumer
{
    /**
     * Resume a paused run: immediately if a user paused it, otherwise only if
     * an API probe with one pending account succeeds.
     *
     * A failed probe is recorded in the run's meta (last_probe_at and
     * last_probe_error), which restarts the automatic cooldown and lets the
     * screen show why the run is still paused.
     *
     * @param  BalanceSyncRun  $run  A run in status 'paused' or 'paused_api_down'.
     * @param  string  $resumedBy  Who triggered the resume, for the notification.
     * @return string|null Null when the run was resumed, otherwise why the API check failed.
     */
    public function tryResume(BalanceSyncRun $run, string $resumedBy = 'automatically'): ?string
    {
        if (! in_array($run->status, BalanceSyncRun::PAUSED_STATUSES, true)) {
            return "Run #{$run->id} is not paused.";
        }

        if ($run->status === 'paused') {
            $this->markRunning($run, $run->meta ?? [], "Run #{$run->id} resumed {$resumedBy}.");

            return null;
        }

        $probeAccount = BalanceSyncItem::where('run_id', $run->id)
            ->where('status', 'pending')
            ->value('account_number');

        // Nothing left to fetch: resuming lets close-run finish the run normally.
        $error = $probeAccount === null ? null : $this->probe($probeAccount);

        $meta = $run->meta ?? [];

        if ($error !== null) {
            $run->update(['meta' => array_merge($meta, [
                'last_probe_at' => now()->toIso8601String(),
                'last_probe_error' => $error,
            ])]);

            return $error;
        }

        $this->markRunning($run, $meta, "Run #{$run->id} resumed {$resumedBy} after the balance API answered again.");

        return null;
    }

    /**
     * Set the run back to 'running', clear the pause details and notify.
     *
     * @param  array<string, mixed>  $meta  The run's current meta.
     */
    private function markRunning(BalanceSyncRun $run, array $meta, string $message): void
    {
        unset($meta['paused_at'], $meta['paused_by'], $meta['last_probe_at'], $meta['last_probe_error']);

        $run->update([
            'status' => 'running',
            'meta' => array_merge($meta, ['resumed_at' => now()->toIso8601String()]),
        ]);

        SystemNotification::create([
            'title' => 'Balance sync resumed',
            'message' => $message,
            'type' => 'success',
        ]);
    }

    /**
     * Call the API once for $accountNumber.
     *
     * A balance or a clear "account not found" both show the API is working.
     *
     * @return string|null Null when the API answered usefully, otherwise a short reason.
     */
    private function probe(string $accountNumber): ?string
    {
        try {
            $response = FetchAccountBalanceJob::balanceApi()
                ->get(config('services.balance_api.url'), ['query' => $accountNumber]);
        } catch (Throwable $e) {
            return substr($e->getMessage(), 0, 250);
        }

        if (! $response->successful()) {
            return "HTTP {$response->status()}";
        }

        if ($response->json('balance') !== null || FetchAccountBalanceJob::isAccountNotFound($response->json())) {
            return null;
        }

        return 'Response missing balance field';
    }
}

// TODO: None
