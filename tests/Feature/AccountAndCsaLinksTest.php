<?php

/**
 * Account numbers and CSA names link to their pages (<x-account-link>,
 * <x-csa-link>, readings.accounts.by-number).
 */

use App\Models\BillingCycle;
use App\Models\CsaAssignment;
use App\Models\CustomerAccount;
use App\Models\User;
use App\Models\Zone;

function linkTestUser(string $role, string $name): User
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
    $this->admin = linkTestUser('ADMIN', 'Office Admin');
    $this->csa = linkTestUser('CSA', 'Field Reader');
    $this->zone = Zone::forceCreate(['code' => 'Z1', 'name' => 'Zone 1', 'district' => 'Kasama', 'province' => 'Northern']);
    $this->account = CustomerAccount::forceCreate([
        'account_number' => 'KCT10067', 'customer_name' => 'Customer', 'zone_id' => $this->zone->id, 'account_status' => 'metered',
    ]);
});

test('an account number opens the account page', function () {
    $this->actingAs($this->admin)
        ->get(route('readings.accounts.by-number', ['accountNumber' => 'KCT10067']))
        ->assertRedirect(route('readings.accounts.show', $this->account));
});

test('an unknown account number goes back with a warning', function () {
    $this->actingAs($this->admin)
        ->from(route('readings.issues.index'))
        ->get(route('readings.accounts.by-number', ['accountNumber' => 'NOPE1']))
        ->assertRedirect(route('readings.issues.index'))
        ->assertSessionHas('warning');
});

test('the accounts list links each account number to its page', function () {
    $this->actingAs($this->admin)
        ->get(route('readings.accounts.index'))
        ->assertOk()
        ->assertSee('href="' . route('readings.accounts.show', $this->account) . '"', false);
});

test('the CSA list links each name to the CSA profile', function () {
    $cycle = BillingCycle::forceCreate(['name' => 'JUN 2026', 'start_date' => '2026-06-01', 'end_date' => '2026-06-28', 'status' => 'active']);
    CsaAssignment::forceCreate(['csa_id' => $this->csa->id, 'zone_id' => $this->zone->id, 'billing_cycle_id' => $cycle->id, 'status' => 'active', 'assigned_at' => now()]);

    $this->actingAs($this->admin)
        ->get(route('readings.csas.index'))
        ->assertOk()
        ->assertSee('href="' . route('readings.csas.show', $this->csa) . '"', false);
});

test('names of staff who are not CSAs stay plain text', function () {
    // The users list excludes CSAs; its names must not link to a CSA profile (which 404s).
    $this->actingAs($this->admin)
        ->get(route('systems.users.index'))
        ->assertOk()
        ->assertSee('Office Admin')
        ->assertDontSee('href="' . route('readings.csas.show', $this->admin) . '"', false);
});

// TODO: None
