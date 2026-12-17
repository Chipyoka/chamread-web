<?php

/**
 * Customer account page and PDF export (Admin\AccountsController::show/export):
 * the "Assigned to" CSA, including zones with no assignment.
 */

use App\Models\BillingCycle;
use App\Models\CsaAssignment;
use App\Models\CustomerAccount;
use App\Models\User;
use App\Models\Zone;

function accountPageUser(string $role, string $name): User
{
    return User::forceCreate([
        'name' => $name,
        'email' => strtolower(str_replace(' ', '.', $name)) . '@example.test',
        'username' => strtolower(str_replace(' ', '', $name)),
        'password' => bcrypt('password'),
        'role' => $role,
        'status' => 'ACTIVE',
    ]);
}

beforeEach(function () {
    $this->admin = accountPageUser('ADMIN', 'Admin User');
    $this->zone = Zone::forceCreate(['code' => 'Z1', 'name' => 'Zone 1', 'district' => 'Test', 'province' => 'Test']);
    $this->account = CustomerAccount::forceCreate([
        'account_number' => 'ACC1', 'customer_name' => 'Customer', 'zone_id' => $this->zone->id, 'account_status' => 'metered',
    ]);
});

test('an account in a zone with no CSA assignment opens and exports', function () {
    $this->actingAs($this->admin)
        ->get(route('readings.accounts.show', $this->account))
        ->assertOk()
        ->assertSee('no CSA yet');

    $this->actingAs($this->admin)
        ->get(route('readings.accounts.export', $this->account))
        ->assertOk();
});

test('the page shows the CSA of the current cycle, not an earlier one', function () {
    $may = BillingCycle::forceCreate(['name' => 'May', 'start_date' => '2026-05-01', 'end_date' => '2026-05-28', 'status' => 'closed']);
    $june = BillingCycle::forceCreate(['name' => 'June', 'start_date' => '2026-06-01', 'end_date' => '2026-06-28', 'status' => 'active']);
    $former = accountPageUser('CSA', 'Former Reader');
    $current = accountPageUser('CSA', 'Current Reader');

    CsaAssignment::forceCreate(['csa_id' => $former->id, 'zone_id' => $this->zone->id, 'billing_cycle_id' => $may->id, 'status' => 'inactive']);
    CsaAssignment::forceCreate(['csa_id' => $current->id, 'zone_id' => $this->zone->id, 'billing_cycle_id' => $june->id, 'status' => 'active']);

    $this->actingAs($this->admin)
        ->get(route('readings.accounts.show', $this->account))
        ->assertOk()
        ->assertSee('Current Reader')
        ->assertSee(route('readings.csas.show', $current), false)
        ->assertDontSee('Former Reader');
});

test('a zone whose only assignments are inactive shows no CSA', function () {
    $may = BillingCycle::forceCreate(['name' => 'May', 'start_date' => '2026-05-01', 'end_date' => '2026-05-28', 'status' => 'closed']);
    CsaAssignment::forceCreate([
        'csa_id' => accountPageUser('CSA', 'Former Reader')->id, 'zone_id' => $this->zone->id,
        'billing_cycle_id' => $may->id, 'status' => 'inactive',
    ]);

    $this->actingAs($this->admin)
        ->get(route('readings.accounts.show', $this->account))
        ->assertOk()
        ->assertSee('no CSA yet')
        ->assertDontSee('Former Reader');
});

// TODO: None
