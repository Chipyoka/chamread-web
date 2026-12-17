<?php

/**
 * ERP "Export Readings" (MonthlyTemplateController::exportExcel ->
 * CycleMeterReadingFileExport): every account, reading or code 28.
 */

use App\Exports\CycleMeterReadingFileExport;
use App\Models\BillingCycle;
use App\Models\CustomerAccount;
use App\Models\MeterReadingCode;
use App\Models\Reading;
use App\Models\Unmetered;
use App\Models\User;
use App\Models\Zone;

beforeEach(function () {
    $this->csa = User::forceCreate([
        'name' => 'Field Reader', 'email' => 'reader@example.test', 'username' => 'reader',
        'password' => bcrypt('password'), 'role' => 'CSA', 'status' => 'ACTIVE',
    ]);
    $this->may = BillingCycle::forceCreate(['name' => 'MAY 2026', 'start_date' => '2026-05-01', 'end_date' => '2026-05-28', 'status' => 'closed']);
    $this->june = BillingCycle::forceCreate(['name' => 'JUN 2026', 'start_date' => '2026-06-01', 'end_date' => '2026-06-28', 'status' => 'closed']);
    $zone = Zone::forceCreate(['code' => 'Z1', 'name' => 'Zone 1', 'district' => 'Kasama', 'province' => 'Northern']);

    $this->normal = MeterReadingCode::forceCreate(['code' => '01', 'name' => 'Normal Reading', 'type' => 'reading', 'status' => 'active']);
    $this->unmeteredCode = MeterReadingCode::forceCreate(['code' => '02', 'name' => 'Unmetered Active', 'type' => 'reading', 'status' => 'active']);
    MeterReadingCode::forceCreate(['code' => '28', 'name' => 'Reading Not Picked', 'type' => 'reading', 'status' => 'active']);

    $account = fn ($number, $status = 'metered') => CustomerAccount::forceCreate([
        'account_number' => $number, 'customer_name' => "Customer {$number}", 'zone_id' => $zone->id, 'account_status' => $status, 'meter_number' => "M-{$number}",
    ]);
    $this->read = $account('A001');
    $this->unmeteredAccount = $account('A002', 'unmetered');
    $this->missed = $account('A003');
    $this->never = $account('A004');

    $reading = fn ($account, $cycle, $previous, $current) => Reading::withoutEvents(fn () => Reading::forceCreate([
        'account_id' => $account->id, 'csa_id' => $this->csa->id, 'billing_cycle_id' => $cycle->id,
        'reading_date' => $cycle->start_date, 'previous_reading' => $previous, 'current_reading' => $current,
        'consumption' => $current - $previous, 'status' => 'read', 'meter_reading_code' => $this->normal->id,
        'reading_time' => $cycle->start_date->copy()->setTime(10, 0), 'synced_at' => now(),
    ]));

    $reading($this->missed, $this->may, 400, 450);
    $reading($this->read, $this->june, 100, 130);
    Unmetered::forceCreate([
        'account_id' => $this->unmeteredAccount->id, 'csa_id' => $this->csa->id, 'billing_cycle_id' => $this->june->id,
        'meter_reading_code' => $this->unmeteredCode->id, 'comment' => 'No meter', 'captured_at' => '2026-06-03 09:00:00', 'synced_at' => now(),
    ]);
});

test('every account is exported once, with its reading, unmetered capture or code 28', function () {
    $rows = (new CycleMeterReadingFileExport($this->june))->collection()->keyBy(0);

    expect($rows)->toHaveCount(4)
        ->and($rows->keys()->all())->toBe(['A001', 'A002', 'A003', 'A004']);

    // [7] previous, [8] current, [9] consumption, [10] code, [11] comment, [13] CSA, [14] cycle
    expect(array_slice($rows['A001'], 7, 4))->toEqual([100, 130, 30, '01 Normal Reading'])
        ->and($rows['A001'][13])->toBe('Field Reader');

    expect($rows['A002'][10])->toBe('02 Unmetered Active')
        ->and($rows['A002'][11])->toBe('No meter')
        ->and($rows['A002'][8])->toBeNull();

    expect(array_slice($rows['A003'], 7, 4))->toEqual([450, null, null, '28 Reading Not Picked'])
        ->and($rows['A003'][14])->toBe('JUN 2026');

    expect(array_slice($rows['A004'], 7, 4))->toBe([null, null, null, '28 Reading Not Picked']);
});

test('rows follow the existing export headings', function () {
    $export = new CycleMeterReadingFileExport($this->june);

    expect($export->headings())->toHaveCount(17)
        ->and($export->collection()->first())->toHaveCount(17);
});

test('the ERP export button downloads the full file for a closed cycle', function () {
    $admin = User::forceCreate([
        'name' => 'Admin', 'email' => 'admin@example.test', 'username' => 'admin',
        'password' => bcrypt('password'), 'role' => 'ADMIN', 'status' => 'ACTIVE',
    ]);

    $this->actingAs($admin)
        ->get(route('management.monthly-template.export', $this->june))
        ->assertOk()
        ->assertDownload();
});

// TODO: None
