<?php

/**
 * Editing a user saves their district and position (UsersController::update
 * -> syncDistrict), keeping replaced assignments as revoked history.
 */

use App\Models\District;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->admin = User::forceCreate([
        'name' => 'Office Admin', 'email' => 'admin@example.test', 'username' => 'admin',
        'password' => bcrypt('password'), 'role' => 'ADMIN', 'status' => 'ACTIVE',
    ]);
    $this->user = User::forceCreate([
        'name' => 'Area Supervisor', 'email' => 'super@example.test', 'username' => 'super',
        'password' => bcrypt('password'), 'role' => 'SUPERVISOR', 'status' => 'ACTIVE',
    ]);
    $this->kasama = District::forceCreate(['name' => 'Kasama', 'short_code' => 'KAS']);
    $this->mbala = District::forceCreate(['name' => 'Mbala', 'short_code' => 'MBA']);
});

function updateUser(array $district = [])
{
    $user = test()->user;

    return test()->actingAs(test()->admin)->put(route('systems.users.update', $user), array_merge([
        'name' => $user->name, 'email' => $user->email, 'username' => $user->username,
        'role' => $user->role, 'status' => $user->status,
    ], $district));
}

function districtRows(): array
{
    return DB::table('district_user')->where('user_id', test()->user->id)->orderBy('id')
        ->get(['district_id', 'role', 'status', 'revoked_at'])
        ->map(fn ($row) => [$row->district_id, $row->role, $row->status, $row->revoked_at !== null])
        ->all();
}

test('editing a user assigns a district and changes the position', function () {
    updateUser(['district_id' => $this->kasama->id, 'district_position' => 'dm'])->assertSessionHas('success');
    expect(districtRows())->toBe([[$this->kasama->id, 'dm', 'active', false]]);

    updateUser(['district_id' => $this->kasama->id, 'district_position' => 'cso']);
    expect(districtRows())->toBe([[$this->kasama->id, 'cso', 'active', false]])
        ->and($this->user->fresh()->district->name)->toBe('Kasama');
});

test('moving to another district revokes the old one, and moving back reactivates it', function () {
    updateUser(['district_id' => $this->kasama->id, 'district_position' => 'dm']);
    updateUser(['district_id' => $this->mbala->id, 'district_position' => 'cra']);

    expect(districtRows())->toBe([
        [$this->kasama->id, 'dm', 'inactive', true],
        [$this->mbala->id, 'cra', 'active', false],
    ])->and($this->user->fresh()->district->name)->toBe('Mbala');

    updateUser(['district_id' => $this->kasama->id, 'district_position' => 'ds']);

    expect(districtRows())->toBe([
        [$this->kasama->id, 'ds', 'active', false],
        [$this->mbala->id, 'cra', 'inactive', true],
    ]);
});

test('clearing the district removes the active assignment', function () {
    updateUser(['district_id' => $this->kasama->id, 'district_position' => 'dm']);
    updateUser(['district_id' => '', 'district_position' => '']);

    expect(districtRows())->toBe([[$this->kasama->id, 'dm', 'inactive', true]])
        ->and($this->user->fresh()->district)->toBeNull();
});

test('a district without a position is rejected and nothing changes', function () {
    updateUser(['district_id' => $this->kasama->id])->assertSessionHasErrors('district_position');

    expect(districtRows())->toBe([]);
});

test('the edit modal is prefilled with the current district', function () {
    updateUser(['district_id' => $this->kasama->id, 'district_position' => 'wqo']);

    $this->actingAs($this->admin)->get(route('systems.users.index'))
        ->assertOk()
        ->assertSee('id="edit_district_id"', false)
        ->assertSee('district_position\\u0022:\\u0022wqo\\u0022', false);
});

// TODO: None
