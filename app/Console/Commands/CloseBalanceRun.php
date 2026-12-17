<?php

namespace App\Console\Commands;

use App\Jobs\FetchAccountBalanceJob;
use App\Models\BalanceSyncItem;
use App\Models\BalanceSyncRun;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ClearableQueue;
use Illuminate\Support\Facades\Queue;

/**
 * Closes the active balance sync run once its scheduled end has passed.
 * Runs every minute, so both the overnight window (ends 06:00) and runs
 * started with "Check now" (12 hours) close on time. A pending run whose
 * window passed before it could start is cancelled.
 *
 * Remaining queued jobs are removed first so nothing calls the API after the
 * window. Items still pending are then finalised: those tried at least once
 * become 'failed', those never tried become 'not_attempted'. Only one run is
 * active at a time, so the whole balance-sync queue belongs to this run.
 */
class CloseBalanceRun extends Command
{
    protected $signature = 'balance:close-run';

    protected $description = 'Closes out the active balance sync run once its window has ended';

    public function handle(): void
    {
        $this->cancelMissedRuns();

        $run = BalanceSyncRun::whereIn('status', BalanceSyncRun::IN_PROGRESS_STATUSES)
            ->where('scheduled_end', '<=', now())
            ->first();

        if (! $run) {
            return;
        }

        $cleared = $this->clearQueuedJobs();

        $failed = BalanceSyncItem::where('run_id', $run->id)
            ->where('status', 'pending')
            ->where('attempts', '>', 0)
            ->update(['status' => 'failed']);

        $skipped = BalanceSyncItem::where('run_id', $run->id)
            ->where('status', 'pending')
            ->update(['status' => 'not_attempted']);

        BalanceSyncRun::whereKey($run->id)->incrementEach(['failed_count' => $failed, 'processed_count' => $failed]);

        $run->update([
            'status' => $skipped + $failed > 0 ? 'completed_with_gaps' : 'completed',
            'skipped_count' => $skipped,
            'completed_at' => now(),
            'meta' => array_merge($run->meta ?? [], [
                'note' => $skipped > 0 ? "{$skipped} accounts not reached in window" : null,
                'jobs_cleared' => $cleared,
            ]),
        ]);

        $this->info("Closed run #{$run->id}: status {$run->status}, failed {$failed}, skipped {$skipped}, jobs cleared {$cleared}.");
    }

    /**
     * Cancel pending runs whose window ended before they started, for example
     * because the scheduler was down.
     */
    private function cancelMissedRuns(): void
    {
        BalanceSyncRun::where('status', 'pending')
            ->where('scheduled_end', '<=', now())
            ->get()
            ->each(function (BalanceSyncRun $run) {
                $run->update([
                    'status' => 'cancelled',
                    'completed_at' => now(),
                    'meta' => array_merge($run->meta ?? [], ['note' => 'Window ended before the run could start']),
                ]);

                $this->warn("Cancelled run #{$run->id}: its window ended before it started.");
            });
    }

    /**
     * Delete every job still waiting on the balance-sync queue.
     *
     * @return int|null Jobs deleted, or null when the queue driver cannot be cleared
     *         (leftover jobs then exit on their own because the run is no longer active).
     */
    private function clearQueuedJobs(): ?int
    {
        $connection = Queue::connection();

        if (! $connection instanceof ClearableQueue) {
            $this->warn('Queue driver cannot be cleared; leftover jobs will exit when they run.');

            return null;
        }

        return $connection->clear(FetchAccountBalanceJob::QUEUE);
    }
}

// TODO: None
