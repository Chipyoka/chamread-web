<?php

/**
 * Bulk CSA assignment (CsaBulkAssignmentController) and the shared
 * CsaAssignmentService rules it relies on.
 *
 * Fixtures are created with forceCreate because UserFactory does not set the
 * required users.username column.
 */

use App\Models\BillingCycle;
use App\Models\CsaAssignment;
use App\Models\User;
use App\Models\Zone;

function makeUser(string $role, string $status = 'ACTIVE'): User
{
    static $n = 0;
    $n++;

    return User::forceCreate([
        'name' => "{$role} {$n}",
        'email' => "user{$n}@example.test",
        'username' => "user{$n}",
        'password' => bcrypt('password'),
        'role' => $role,
        'status' => $status,
    ]);
}

function makeZone(string $code): Zone
{
    return Zone::forceCreate([
        'code' => $code,
        'name' => "Zone {$code}",
        'district' => 'Test',
        'province' => 'Test',
    ]);
}

function makeCycle(string $name, string $start, string $status): BillingCycle
{
    return BillingCycle::forceCreate([
        'name' => $name,
        'start_date' => $start,
        'end_date' => date('Y-m-d', strtotime("{$start} +27 days")),
        'status' => $status,
    ]);
}

function assignTo(User $csa, Zone $zone, BillingCycle $cycle, string $status = 'active'): CsaAssignment
{
    return CsaAssignment::forceCreate([
        'csa_id' => $csa->id,
        'zone_id' => $zone->id,
        'billing_cycle_id' => $cycle->id,
        'status' => $status,
        'assigned_at' => now(),
    ]);
}

beforeEach(function () {
    $this->admin = makeUser('ADMIN');
    $this->previous = makeCycle('May', '2026-05-01', 'closed');
    $this->cycle = makeCycle('June', '2026-06-01', 'pending');
});

test('the plan carries over free zones and lists manual and already assigned CSAs', function () {
    [$zoneA, $zoneB, $zoneC] = [makeZone('A'), makeZone('B'), makeZone('C')];

    $carried = makeUser('CSA');
    $blocked = makeUser('CSA');
    $done = makeUser('CSA');
    $suspended = makeUser('CSA', 'SUSPENDED');
    $newcomer = makeUser('CSA');

    assignTo($carried, $zoneA, $this->previous);
    assignTo($blocked, $zoneB, $this->previous);
    assignTo($suspended, $zoneC, $this->previous);
    assignTo($done, $zoneB, $this->cycle);

    $response = $this->actingAs($this->admin)
        ->get(route('readings.csas.bulk-assign.index', ['cycle' => $this->cycle->id]))
        ->assertOk();

    $rows = collect($response->viewData('rows'))->keyBy('id');

    expect($rows->keys()->all())->toEqualCanonicalizing([$carried->id, $blocked->id])
        ->and($rows[$carried->id]['zone_id'])->toBe($zoneA->id)
        ->and($rows[$blocked->id]['zone_id'])->toBeNull()
        ->and(collect($response->viewData('manual'))->pluck('id')->all())
            ->toEqualCanonicalizing([$suspended->id, $newcomer->id])
        ->and(collect($response->viewData('alreadyAssigned'))->pluck('id')->all())->toBe([$done->id])
        ->and(collect($response->viewData('freeZones'))->pluck('id')->all())
            ->toEqualCanonicalizing([$zoneA->id, $zoneC->id]);
});

test('store creates the assignment and ends the previous cycle assignment', function () {
    $zone = makeZone('A');
    $csa = makeUser('CSA');
    $old = assignTo($csa, makeZone('B'), $this->previous);

    $this->actingAs($this->admin)
        ->postJson(route('readings.csas.bulk-assign.store'), [
            'csa_id' => $csa->id,
            'zone_id' => $zone->id,
            'billing_cycle_id' => $this->cycle->id,
        ])
        ->assertCreated();

    expect(CsaAssignment::where('csa_id', $csa->id)->where('billing_cycle_id', $this->cycle->id)->value('zone_id'))
        ->toBe($zone->id)
        ->and($old->fresh()->status)->toBe('inactive');
});

test('store refuses a zone held by another CSA and a CSA already assigned', function () {
    [$zoneA, $zoneB] = [makeZone('A'), makeZone('B')];
    $holder = makeUser('CSA');
    $csa = makeUser('CSA');
    assignTo($holder, $zoneA, $this->cycle);

    $post = fn (User $who, Zone $zone) => $this->actingAs($this->admin)
        ->postJson(route('readings.csas.bulk-assign.store'), [
            'csa_id' => $who->id,
            'zone_id' => $zone->id,
            'billing_cycle_id' => $this->cycle->id,
        ]);

    $post($csa, $zoneA)->assertStatus(409)->assertJson(['message' => 'Zone already taken.']);
    $post($holder, $zoneB)->assertStatus(409);

    expect(CsaAssignment::where('billing_cycle_id', $this->cycle->id)->count())->toBe(1);
});

test('store refuses closed cycles and inactive CSAs', function () {
    $zone = makeZone('A');

    $this->actingAs($this->admin)
        ->postJson(route('readings.csas.bulk-assign.store'), [
            'csa_id' => makeUser('CSA')->id,
            'zone_id' => $zone->id,
            'billing_cycle_id' => $this->previous->id,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('billing_cycle_id');

    $this->actingAs($this->admin)
        ->postJson(route('readings.csas.bulk-assign.store'), [
            'csa_id' => makeUser('CSA', 'INACTIVE')->id,
            'zone_id' => $zone->id,
            'billing_cycle_id' => $this->cycle->id,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('csa_id');
});

test('the single assign form updates an existing assignment instead of reporting the zone taken', function () {
    $zone = makeZone('A');
    $csa = makeUser('CSA');
    assignTo($csa, $zone, $this->cycle);

    $this->actingAs($this->admin)
        ->post(route('readings.csas.assign.store', $csa), [
            'zone_id' => $zone->id,
            'billing_cycle_id' => $this->cycle->id,
        ])
        ->assertRedirect(route('readings.csas.show', $csa->id))
        ->assertSessionHas('success');

    expect(CsaAssignment::where('csa_id', $csa->id)->count())->toBe(1);
});

// TODO: Cover supervisor district scoping once there is a fixture helper for district_user.
