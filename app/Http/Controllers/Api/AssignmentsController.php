<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BillingCycle;
use App\Models\CsaAssignment;
use App\Models\CustomerAccount;
use App\Models\Reading;
use App\Models\Unmetered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class AssignmentsController extends Controller
{
    private const STATUS_METERED = 'METERED';

    /**
     * Get current assignments and stats for the logged-in CSA.
     */
    public function current(Request $request): JsonResponse
    {
        $user = $request->user();

        // The most recent billing cycle must exist and be active.
        $currentCycle = BillingCycle::latest()->first();

        if (!$currentCycle) {
            return $this->notFound('No billing cycle found.');
        }

        if ($currentCycle->status !== 'active') {
            return $this->notFound('No active billing cycle found.');
        }

        $assignments = CsaAssignment::with(['zone', 'dma'])
            ->where('csa_id', $user->id)
            ->where('billing_cycle_id', $currentCycle->id)
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'billing_cycle' => [
                    'id' => $currentCycle->id,
                    'name' => $currentCycle->name,
                    'start_date' => $currentCycle->start_date,
                    'end_date' => $currentCycle->end_date,
                    'can_upload' => $currentCycle->can_upload,
                ],
                'assignments' => $assignments->map(fn ($a) => [
                    'id' => $a->id,
                    'zone' => $a->zone ? ['id' => $a->zone->id, 'name' => $a->zone->name] : null,
                    'dma' => $a->dma ? ['id' => $a->dma->id, 'name' => $a->dma->name] : null,
                    'target' => $a->target,
                    'assignment_type' => $a->assignment_type,
                    'status' => $a->status,
                ]),
                'stats' => $this->buildStats($assignments, $user->id, $currentCycle->id),
            ],
        ]);
    }

    /**
     * Build the stats block for a CSA's assignments in a billing cycle.
     *
     * Metered work is stored in the readings table and unmetered work in the
     * unmetered table, so each side is counted from its own table and the
     * totals are the sum of the two sides:
     *
     *   metered           + unmetered           = target
     *   metered_completed + unmetered_completed = completed
     *   metered_pending   + unmetered_pending   = pending
     *
     * @param  Collection<int, CsaAssignment>  $assignments
     * @return array<string, int|float>
     */
    private function buildStats(Collection $assignments, int $csaId, int $billingCycleId): array
    {
        $target = (int) $assignments->sum('target');

        [$metered, $unmetered] = $this->meterBreakdown($assignments, $target);

        $meteredCompleted = Reading::where('csa_id', $csaId)
            ->where('billing_cycle_id', $billingCycleId)
            ->count();

        $unmeteredCompleted = Unmetered::where('csa_id', $csaId)
            ->where('billing_cycle_id', $billingCycleId)
            ->count();

        $completed = $meteredCompleted + $unmeteredCompleted;

        // Each side is measured against its own share of the target, so extra
        // work on one side never hides what is still outstanding on the other.
        $meteredPending = max($metered - $meteredCompleted, 0);
        $unmeteredPending = max($unmetered - $unmeteredCompleted, 0);
        $pending = $meteredPending + $unmeteredPending;

        return [
            'target' => $target,
            'completed' => $completed,
            'pending' => $pending,
            'completion_percent' => $target > 0 ? round(($completed / $target) * 100, 2) : 0,

            'metered' => $metered,
            'unmetered' => $unmetered,

            'metered_completed' => $meteredCompleted,
            'unmetered_completed' => $unmeteredCompleted,

            'metered_pending' => $meteredPending,
            'unmetered_pending' => $unmeteredPending,
        ];
    }

    /**
     * Split the target into metered and unmetered accounts.
     *
     * Accounts are resolved through the zones of the CSA's assignments.
     *
     * The target is authoritative: metered + unmetered always equals it.
     * The metered count comes from the METERED accounts in those zones
     * (capped at the target) and unmetered is the remainder, so the two can
     * never drift from the target even when the zone's account count and the
     * assigned target differ.
     *
     * @param  Collection<int, CsaAssignment>  $assignments
     * @return array{0: int, 1: int}  [metered, unmetered]
     */
    private function meterBreakdown(Collection $assignments, int $target): array
    {
        $zoneIds = $assignments->pluck('zone_id')->filter()->unique()->values();

        if ($zoneIds->isEmpty() || $target <= 0) {
            return [0, max($target, 0)];
        }

        $meteredCount = (int) CustomerAccount::whereIn('zone_id', $zoneIds)
            ->where('account_status', self::STATUS_METERED)
            ->count();

        $metered = min($meteredCount, $target);
        $unmetered = $target - $metered;

        return [$metered, $unmetered];
    }

    private function notFound(string $message): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], 404);
    }
}