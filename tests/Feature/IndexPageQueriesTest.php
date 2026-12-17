<?php

/**
 * The CSA and billing cycle lists show reading counts without loading the
 * readings themselves. Loading them (->readings->count()) pulled every reading
 * of every row into memory, around 11,000 per cycle in production.
 */

use App\Models\BillingCycle;
use App\Models\CsaAssignment;
use App\Models\CustomerAccount;
use App\Models\Reading;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $user = fn (string $role, int $n) => User::forceCreate([
        'name' => "{$role} {$n}", 'email' => "user{$n}@example.test", 'username' => "user{$n}",
        'password' => bcrypt('password'), 'role' => $role, 'status' => 'ACTIVE',
    ]);

    $this->admin = $user('ADMIN', 1);
    $this->csa = $user('CSA', 2);
    $zone = Zone::forceCreate(['code' => 'Z1', 'name' => 'Zone One', 'district' => 'Kasama', 'province' => 'Northern']);
    $this->cycle = BillingCycle::forceCreate([
        'name' => 'JUN 2026', 'start_date' => now()->subDays(3), 'end_date' => now()->addDays(20), 'status' => 'active',
    ]);
    CsaAssignment::forceCreate([
        'csa_id' => $this->csa->id, 'zone_id' => $zone->id, 'billing_cycle_id' => $this->cycle->id, 'status' => 'active', 'assigned_at' => now(),
    ]);

    Reading::withoutEvents(function () use ($zone) {
        foreach (range(1, 3) as $n) {
            $account = CustomerAccount::forceCreate([
                'account_number' => "ACC{$n}", 'customer_name' => "Customer {$n}", 'zone_id' => $zone->id, 'account_status' => 'metered',
            ]);
            Reading::forceCreate([
                'account_id' => $account->id, 'csa_id' => $this->csa->id, 'billing_cycle_id' => $this->cycle->id,
                'reading_date' => now(), 'previous_reading' => 1, 'current_reading' => 5, 'consumption' => 4, 'status' => 'read',
                'reading_time' => now(), 'synced_at' => now(),
            ]);
        }
    });

    $this->readingRowQueries = [];
    DB::listen(function ($query) {
        if (preg_match('/^select \* from [`"]readings[`"]/i', $query->sql)) {
            $this->readingRowQueries[] = $query->sql;
        }
    });
});

test('the CSA list counts readings without loading them', function () {
    $this->actingAs($this->admin)->get(route('readings.csas.index'))
        ->assertOk()
        ->assertSeeInOrder(['CSA 2', 'Zone One', '3']);

    expect($this->readingRowQueries)->toBe([]);
});

test('the billing cycle list counts readings without loading them', function () {
    $this->actingAs($this->admin)->get(route('management.cycles.index'))
        ->assertOk()
        ->assertSeeInOrder(['JUN 2026', 'Active', '3']);

    expect($this->readingRowQueries)->toBe([]);
});

// TODO: None
