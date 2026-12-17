<?php

namespace App\Console\Commands;

use App\Models\BalanceSyncRun;
use App\Services\BalanceSyncResumer;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Resumes a balance sync run paused by the circuit breaker once the balance
 * API answers again.
 *
 * Scheduled every minute. After a cooldown since the pause (or since the last
 * failed probe), BalanceSyncResumer probes the API with one pending account;
 * a usable answer sets the run back to 'running' and the waiting jobs carry
 * on. --now skips the cooldown. If the API stays down, balance:close-run
 * closes the run at the end of its window as usual.
 */
class ResumePausedBalanceRun extends Command
{
    protected $signature = 'balance:resume-paused
                            {--now : Probe the API immediately instead of waiting for the cooldown}';

    protected $description = 'Probes the balance API and resumes a paused balance sync run when it recovers';

    /** Minutes to wait after a pause or failed probe before probing again. */
    private const COOLDOWN_MINUTES = 10;

    public function handle(BalanceSyncResumer $resumer): void
    {
        $run = BalanceSyncRun::where('status', 'paused_api_down')->first();

        if (! $run) {
            if ($this->option('now')) {
                $this->info('No paused run.');
            }

            return;
        }

        $meta = $run->meta ?? [];
        $lastCheck = $meta['last_probe_at'] ?? $meta['paused_at'] ?? null;

        if (! $this->option('now') && $lastCheck && Carbon::parse($lastCheck)->gt(now()->subMinutes(self::COOLDOWN_MINUTES))) {
            return;
        }

        $error = $resumer->tryResume($run, $this->option('now') ? 'from the command line' : 'automatically');

        if ($error === null) {
            $this->info("Resumed run #{$run->id}.");

            return;
        }

        $this->warn("Run #{$run->id} stays paused: {$error}");
    }
}

// TODO: None
