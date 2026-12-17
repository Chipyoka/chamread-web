<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class BalanceSyncRun extends Model
{
    /**
     * Paused statuses: 'paused' is set by a user and only a user resumes it;
     * 'paused_api_down' is set by the circuit breaker and resumes automatically.
     */
    public const PAUSED_STATUSES = ['paused', 'paused_api_down'];

    /** Statuses of a run that has started and not finished. */
    public const IN_PROGRESS_STATUSES = ['running', 'paused', 'paused_api_down'];

    /** Statuses of a run that has not finished; only one such run may exist. */
    public const ACTIVE_STATUSES = ['pending', 'running', 'paused', 'paused_api_down'];

    protected $fillable = [
        'triggered_by', 'requested_at', 'scheduled_start', 'scheduled_end',
        'status', 'total_accounts', 'processed_count', 'success_count',
        'failed_count', 'not_found_count', 'skipped_count', 'started_at', 'completed_at', 'meta',
    ];

    protected $casts = [
        'requested_at' => 'datetime',
        'scheduled_start' => 'datetime',
        'scheduled_end' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'meta' => 'array',
    ];

    /**
     * How much earlier than the full interval an automatic run may start, so a
     * run that began a little after 18:00 is still followed by the 18:00
     * window two days later.
     */
    public const AUTO_TOLERANCE_HOURS = 6;

    /**
     * Start of the next automatic run (balance:auto-schedule), or null when
     * automatic runs are off (BALANCE_SYNC_INTERVAL_HOURS = 0).
     *
     * It is the first 18:00 window at least (interval - AUTO_TOLERANCE_HOURS)
     * after the latest run's start, counting every run except cancelled ones,
     * and no earlier than the next window that can still be booked.
     */
    public static function nextAutomaticStart(): ?Carbon
    {
        $interval = (int) config('services.balance_api.auto_interval_hours');

        if ($interval <= 0) {
            return null;
        }

        $lastStart = self::where('status', '!=', 'cancelled')->max('scheduled_start');

        $earliest = $lastStart
            ? Carbon::parse($lastStart)->addHours($interval - self::AUTO_TOLERANCE_HOURS)
            : now();

        $start = $earliest->copy()->setTime(18, 0);

        if ($start->lt($earliest)) {
            $start->addDay();
        }

        return $start->max(self::nextWindowStart());
    }

    /**
     * Start of the next 18:00 window that can still be booked: today's before
     * 18:00, otherwise tomorrow's.
     */
    public static function nextWindowStart(): Carbon
    {
        $start = now()->setTime(18, 0);

        return now()->lt($start) ? $start : $start->addDay();
    }

    /**
     * Create a pending run for the next 18:00-06:00 window: today's if it is
     * before 18:00, otherwise tomorrow's. Callers check that no run is active.
     *
     * @param  int|null  $triggeredBy  User id, or null for system-created runs.
     */
    public static function scheduleNextWindow(?int $triggeredBy = null): self
    {
        $start = self::nextWindowStart();

        return self::create([
            'triggered_by' => $triggeredBy,
            'requested_at' => now(),
            'scheduled_start' => $start,
            'scheduled_end' => $start->copy()->addHours(12),
            'status' => 'pending',
        ]);
    }

    public function items()
    {
        return $this->hasMany(BalanceSyncItem::class, 'run_id');
    }

    /**
     * User who scheduled the run; null for system-created runs.
     */
    public function triggeredBy()
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }
}