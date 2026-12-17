<?php

namespace App\Console\Commands;

use App\Models\BalanceSyncRun;
use Illuminate\Console\Command;

/**
 * Books the 18:00-06:00 balance sync window when the next automatic run is
 * due (BalanceSyncRun::nextAutomaticStart(), every
 * services.balance_api.auto_interval_hours, default 48).
 *
 * Scheduled daily at 17:00, so it books the same evening's window. Every run
 * counts, manual or automatic, so a "Check now" in between pushes the next
 * automatic run back. The Balance Sync screen shows the same date.
 */
class AutoScheduleBalanceRun extends Command
{
    protected $signature = 'balance:auto-schedule';

    protected $description = 'Schedules an overnight balance sync when the last run is older than the configured interval';

    public function handle(): void
    {
        if ($active = BalanceSyncRun::whereIn('status', BalanceSyncRun::ACTIVE_STATUSES)->first()) {
            $this->line("Run #{$active->id} is already {$active->status}; nothing to schedule.");

            return;
        }

        $next = BalanceSyncRun::nextAutomaticStart();

        if ($next === null) {
            return;
        }

        if ($next->gt(BalanceSyncRun::nextWindowStart())) {
            $this->line("Next automatic run is due {$next->format('D, j M H:i')}.");

            return;
        }

        $run = BalanceSyncRun::scheduleNextWindow();

        $this->info("Scheduled run #{$run->id} for {$run->scheduled_start->format('D, j M H:i')}.");
    }
}

// TODO: None
