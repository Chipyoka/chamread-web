<?php

/**
 * POST /api/v1/readings/sync: a meter number captured in the field is stored
 * as the account's pending new_meter_number (Api\ReadingsController::recordFieldMeterNumber).
 */

use App\Models\BillingCycle;
use App\Models\CustomerAccount;
use App\Models\MeterReadingCode;
use App\Models\Reading;
use App\Models\User;
use App\Models\Zone;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->csa = User::forceCreate([
        'name' => 'Field Reader', 'email' => 'reader@example.test', 'username' => 'reader',
        'password' => bcrypt('password'), 'role' => 'CSA', 'status' => 'ACTIVE',
    ]);
    $this->cycle = BillingCycle::forceCreate([
        'name' => 'DEC 2026', 'start_date' => now()->subDays(5)->toDateString(),
        'end_date' => now()->addDays(20)->toDateString(), 'status' => 'active', 'can_upload' => true,
    ]);
    $zone = Zone::forceCreate(['code' => 'Z1', 'name' => 'Zone 1', 'district' => 'Test', 'province' => 'Test']);
    $this->code = MeterReadingCode::forceCreate(['code' => '01', 'name' => 'Normal', 'type' => 'reading', 'status' => 'active']);
    $this->account = CustomerAccount::forceCreate([
        'account_number' => 'ACC1', 'customer_name' => 'Customer', 'zone_id' => $zone->id, 'account_status' => 'metered',
    ]);

    Sanctum::actingAs($this->csa);
});

function syncReading(array $overrides = [])
{
    return test()->post('/api/v1/readings/sync', array_merge([
        'account_id' => test()->account->id,
        'account_number' => test()->account->account_number,
        'billing_cycle_id' => test()->cycle->id,
        'current_reading' => 120,
        'status' => 'read',
        'meter_reading_code' => test()->code->id,
        'reading_time' => now()->toIso8601String(),
    ], $overrides), ['Accept' => 'application/json']);
}

test('a meter number sent with a reading is saved as the account new meter number', function () {
    syncReading(['meter_number' => '  MTR-778 '])->assertOk()->assertJson(['success' => true]);

    $this->account->refresh();
    expect($this->account->new_meter_number)->toBe('MTR-778')
        ->and($this->account->meter_number)->toBeNull()
        ->and(Reading::count())->toBe(1);
});

test('no meter number, a blank one, or the one on record leaves new meter number alone', function () {
    syncReading()->assertOk();
    expect($this->account->fresh()->new_meter_number)->toBeNull();

    Reading::query()->delete();
    syncReading(['meter_number' => '   '])->assertOk();
    expect($this->account->fresh()->new_meter_number)->toBeNull();

    Reading::query()->delete();
    $this->account->forceFill(['meter_number' => 'MTR-1'])->save();
    syncReading(['meter_number' => 'mtr-1'])->assertOk();
    expect($this->account->fresh()->new_meter_number)->toBeNull();
});

test('a duplicate upload does not change the pending meter number', function () {
    syncReading(['meter_number' => 'MTR-1'])->assertOk();
    syncReading(['meter_number' => 'MTR-2'])->assertOk()->assertJson(['error_code' => 'DUPLICATE_READING']);

    expect($this->account->fresh()->new_meter_number)->toBe('MTR-1');
});

test('a meter number longer than 255 characters is rejected', function () {
    syncReading(['meter_number' => str_repeat('9', 256)])->assertUnprocessable()->assertJsonValidationErrors('meter_number');

    expect(Reading::count())->toBe(0);
});

// TODO: None
