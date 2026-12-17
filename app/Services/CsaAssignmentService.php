<?php

namespace App\Services;

use App\Exceptions\CsaAssignmentConflictException;
use App\Models\BillingCycle;
use App\Models\CsaAssignment;
use App\Models\CustomerAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates and updates CSA zone assignments for a billing cycle.
 *
 * Shared by the single assignment form and the bulk assignment tool so both
 * enforce the same rules:
 * - a zone is held by at most one CSA per billing cycle;
 * - the target is the number of customer accounts in the zone;
 * - every save is written to the audit log.
 */
class CsaAssignmentService
{
    public function __construct(
        private AuditLogService $auditLog
    ) {}

    /**
     * Assign a CSA to a zone for a billing cycle, or update their existing
     * assignment to that zone in that cycle.
     *
     * The conflict checks and the write run in one transaction that locks the
     * billing cycle row. The table's unique index includes csa_id, so it cannot
     * stop two CSAs taking the same zone; the lock serialises concurrent
     * assignment writes for a cycle so the "zone taken" check stays reliable.
     *
     * @param  User  $csa  The CSA being assigned. Role and scope checks are the caller's job.
     * @param  int  $zoneId  Zone to assign.
     * @param  int  $billingCycleId  Billing cycle; callers validate that it is assignable.
     * @param  array{end_at?: mixed, covered_csa_id?: int|null, covering_reason?: string|null}  $attributes
     *         Optional assignment attributes; missing keys are stored as null.
     * @param  bool  $endOtherCycleAssignments  When true, every active assignment the CSA
     *         holds in other cycles is ended. When false, only an active assignment to the
     *         same zone in another cycle is ended.
     * @param  bool  $requireUnassignedCsa  When true, refuse if the CSA already has any
     *         assignment in this cycle, so existing assignments are never overwritten.
     * @param  array<string, mixed>  $auditContext  Extra fields for the audit log entry.
     * @return CsaAssignment The saved assignment, freshly loaded.
     *
     * @throws CsaAssignmentConflictException When another CSA holds the zone in this cycle,
     *         or $requireUnassignedCsa is set and the CSA is already assigned.
     */
    public function assign(
        User $csa,
        int $zoneId,
        int $billingCycleId,
        array $attributes = [],
        bool $endOtherCycleAssignments = false,
        bool $requireUnassignedCsa = false,
        array $auditContext = [],
    ): CsaAssignment {
        [$assignment, $before] = DB::transaction(function () use (
            $csa, $zoneId, $billingCycleId, $attributes, $endOtherCycleAssignments, $requireUnassignedCsa
        ) {
            BillingCycle::whereKey($billingCycleId)->lockForUpdate()->first();

            $cycleAssignments = CsaAssignment::where('billing_cycle_id', $billingCycleId);

            if ($requireUnassignedCsa && (clone $cycleAssignments)->where('csa_id', $csa->id)->exists()) {
                throw new CsaAssignmentConflictException('CSA already has an assignment in this cycle.');
            }

            // The CSA's own row is excluded so that saving again updates it.
            $zoneTaken = (clone $cycleAssignments)
                ->where('zone_id', $zoneId)
                ->where('csa_id', '!=', $csa->id)
                ->exists();

            if ($zoneTaken) {
                throw new CsaAssignmentConflictException('Zone already taken.');
            }

            $existing = (clone $cycleAssignments)
                ->where('csa_id', $csa->id)
                ->where('zone_id', $zoneId)
                ->first();

            CsaAssignment::where('csa_id', $csa->id)
                ->where('status', 'active')
                ->where('billing_cycle_id', '!=', $billingCycleId)
                ->when(!$endOtherCycleAssignments, fn ($q) => $q->where('zone_id', $zoneId))
                ->update([
                    'status' => 'inactive',
                    'end_at' => now(),
                ]);

            $assignment = CsaAssignment::updateOrCreate(
                [
                    'csa_id' => $csa->id,
                    'zone_id' => $zoneId,
                    'billing_cycle_id' => $billingCycleId,
                ],
                [
                    'target' => CustomerAccount::where('zone_id', $zoneId)->count(),
                    'status' => 'active',
                    'assigned_at' => now(),
                    'end_at' => $attributes['end_at'] ?? null,
                    'covered_csa_id' => $attributes['covered_csa_id'] ?? null,
                    'covering_reason' => $attributes['covering_reason'] ?? null,
                ]
            );

            return [$assignment->refresh(), $existing?->toArray()];
        });

        $after = $assignment->toArray();

        $this->auditLog->log('ASSIGN', 'CSA assignment saved', [
            'csa_id' => $csa->id,
            'assignment_id' => $assignment->id,
            'operation' => $before ? 'updated' : 'created',
            'changes' => $before ? array_diff_assoc($after, $before) : $after,
            'before' => $before,
            'after' => $after,
            ...$auditContext,
        ]);

        return $assignment;
    }
}

// TODO: None
