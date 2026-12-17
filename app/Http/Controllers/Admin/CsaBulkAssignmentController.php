<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\CsaAssignmentConflictException;
use App\Http\Controllers\Concerns\ScopesToSupervisorDistrict;
use App\Http\Controllers\Controller;
use App\Models\BillingCycle;
use App\Models\CsaAssignment;
use App\Models\User;
use App\Models\Zone;
use App\Services\CsaAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Bulk CSA assignment: carries each CSA's zone from the previous billing
 * cycle into a newly opened one.
 *
 * index() builds a reviewable plan; the page then calls store() once per CSA
 * so it can show progress and report failures row by row. Each store() call
 * goes through CsaAssignmentService, the same rules as the single assignment
 * form.
 */
class CsaBulkAssignmentController extends Controller
{
    use ScopesToSupervisorDistrict;

    public function __construct(
        private CsaAssignmentService $assignmentService
    ) {}

    /**
     * Show the cycle picker and, once a cycle is chosen, the assignment plan.
     *
     * The previous cycle is the one with the latest start date before the
     * chosen cycle's start date. The plan splits the CSAs in scope into:
     * - rows: active CSAs with a zone in the previous cycle (their most recent
     *   one), pre-filled with that zone when it is still free;
     * - manual: CSAs that need the normal per-CSA assignment, with a reason;
     * - alreadyAssigned: CSAs that already have an assignment in the chosen
     *   cycle, which the bulk run leaves untouched.
     */
    public function index(Request $request): View
    {
        $zoneIds = $this->scopedZoneIds();
        $csaIds = $this->scopedCsaIds($zoneIds);

        $cycles = BillingCycle::whereIn('status', BillingCycle::ASSIGNABLE_STATUSES)
            ->latest()
            ->get();

        $cycle = $cycles->firstWhere('id', (int) $request->query('cycle'));

        $previousCycle = $cycle
            ? BillingCycle::where('start_date', '<', $cycle->start_date)
                ->orderByDesc('start_date')
                ->orderByDesc('id')
                ->first()
            : null;

        $plan = $cycle
            ? $this->buildPlan($cycle, $previousCycle, $zoneIds, $csaIds)
            : ['rows' => [], 'manual' => [], 'alreadyAssigned' => [], 'freeZones' => []];

        return view('readings.csa.bulk-assign', [
            'cycles' => $cycles,
            'cycle' => $cycle,
            'previousCycle' => $previousCycle,
            ...$plan,
        ]);
    }

    /**
     * Create one CSA's assignment in the chosen cycle.
     *
     * Called by the bulk assignment page once per row. A CSA that already has
     * an assignment in the cycle is refused rather than overwritten, and the
     * CSA's active assignments in other cycles are ended.
     *
     * Responds with JSON: 201 and the saved assignment on success, 409 with a
     * message on a conflict, 422 on validation errors.
     */
    public function store(Request $request): JsonResponse
    {
        $zoneIds = $this->scopedZoneIds();
        $csaIds = $this->scopedCsaIds($zoneIds);

        $data = $request->validate([
            'csa_id' => [
                'required',
                Rule::exists('users', 'id')->where('role', 'CSA')->where('status', 'ACTIVE'),
                $csaIds !== null ? Rule::in($csaIds) : 'nullable',
            ],
            'zone_id' => [
                'required',
                'exists:zones,id',
                $zoneIds !== null ? Rule::in($zoneIds) : 'nullable',
            ],
            'billing_cycle_id' => [
                'required',
                Rule::exists('billing_cycles', 'id')
                    ->whereIn('status', BillingCycle::ASSIGNABLE_STATUSES),
            ],
        ], [
            'csa_id.exists' => 'CSA not found or not active.',
            'csa_id.in' => 'CSA is outside your district.',
            'zone_id.in' => 'Zone is outside your district.',
            'billing_cycle_id.exists' => 'Assignments can only be made to a pending or active billing cycle.',
        ]);

        try {
            $assignment = $this->assignmentService->assign(
                csa: User::findOrFail($data['csa_id']),
                zoneId: (int) $data['zone_id'],
                billingCycleId: (int) $data['billing_cycle_id'],
                endOtherCycleAssignments: true,
                requireUnassignedCsa: true,
                auditContext: ['source' => 'bulk'],
            );
        } catch (CsaAssignmentConflictException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 409);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'assignment_id' => $assignment->id,
                'target' => $assignment->target,
            ],
        ], 201);
    }

    /**
     * Sort the CSAs in scope into bulk rows, manual cases and already-assigned
     * CSAs, and list the zones still free in $cycle.
     *
     * Runs a fixed number of queries regardless of the number of CSAs.
     *
     * @param  array<int>|null  $zoneIds  Supervisor zone scope; null when unrestricted.
     * @param  array<int>|null  $csaIds  Supervisor CSA scope; null when unrestricted.
     * @return array{rows: list<array>, manual: list<array>, alreadyAssigned: list<array>, freeZones: list<array>}
     */
    private function buildPlan(BillingCycle $cycle, ?BillingCycle $previousCycle, ?array $zoneIds, ?array $csaIds): array
    {
        $csas = User::where('role', 'CSA')
            ->when($csaIds !== null, fn ($q) => $q->whereIn('id', $csaIds))
            ->orderBy('name')
            ->get(['id', 'name', 'username', 'status']);

        $ids = $csas->pluck('id');

        $currentByCsa = CsaAssignment::with('zone:id,name')
            ->where('billing_cycle_id', $cycle->id)
            ->whereIn('csa_id', $ids)
            ->get()
            ->groupBy('csa_id');

        // A CSA with several zones in the previous cycle carries over only the most recent one.
        $previousByCsa = $previousCycle
            ? CsaAssignment::with('zone:id,name')
                ->where('billing_cycle_id', $previousCycle->id)
                ->whereIn('csa_id', $ids)
                ->orderByDesc('assigned_at')
                ->orderByDesc('id')
                ->get()
                ->unique('csa_id')
                ->keyBy('csa_id')
            : collect();

        // Taken by anyone in the cycle, including CSAs outside the supervisor's scope.
        $takenZoneIds = CsaAssignment::where('billing_cycle_id', $cycle->id)
            ->pluck('zone_id')
            ->flip();

        $freeZones = Zone::query()
            ->select(['id', 'name'])
            ->withCount('customerAccounts')
            ->when($zoneIds !== null, fn ($q) => $q->whereIn('id', $zoneIds))
            ->orderBy('name')
            ->get()
            ->reject(fn (Zone $zone) => $takenZoneIds->has($zone->id));

        $rows = [];
        $manual = [];
        $alreadyAssigned = [];
        $claimedZoneIds = [];

        foreach ($csas as $csa) {
            $summary = ['id' => $csa->id, 'name' => $csa->name, 'username' => $csa->username];
            $previous = $previousByCsa->get($csa->id);

            if ($currentByCsa->has($csa->id)) {
                $alreadyAssigned[] = $summary + [
                    'zones' => $currentByCsa[$csa->id]->map(fn ($a) => $a->zone?->name ?? '-')->implode(', '),
                ];
                continue;
            }

            // Inactive CSAs with no previous zone are not expected to work this cycle; leave them out.
            if (!$previous) {
                if ($csa->status === 'ACTIVE') {
                    $manual[] = $summary + ['reason' => 'No zone in the previous cycle'];
                }
                continue;
            }

            if ($csa->status !== 'ACTIVE') {
                $manual[] = $summary + ['reason' => 'Account is ' . strtolower($csa->status)];
                continue;
            }

            if ($zoneIds !== null && !in_array($previous->zone_id, $zoneIds, true)) {
                $manual[] = $summary + ['reason' => 'Previous zone is outside your district'];
                continue;
            }

            // Pre-fill the previous zone only if no one holds it yet, in the cycle or in this plan.
            $zoneIsFree = !$takenZoneIds->has($previous->zone_id) && !isset($claimedZoneIds[$previous->zone_id]);

            if ($zoneIsFree) {
                $claimedZoneIds[$previous->zone_id] = true;
            }

            $rows[] = $summary + [
                'previous_zone' => $previous->zone?->name ?? '-',
                'zone_id' => $zoneIsFree ? $previous->zone_id : null,
                'note' => $zoneIsFree ? null : 'Previous zone is already taken; choose another.',
            ];
        }

        return [
            'rows' => $rows,
            'manual' => $manual,
            'alreadyAssigned' => $alreadyAssigned,
            'freeZones' => $freeZones->map(fn (Zone $zone) => [
                'id' => $zone->id,
                'label' => "{$zone->name} ({$zone->customer_accounts_count} accounts)",
            ])->values()->all(),
        ];
    }
}

// TODO: None
