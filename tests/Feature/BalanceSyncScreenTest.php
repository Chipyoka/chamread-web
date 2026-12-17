<?php

/**
 * System Admin balance sync screens (BalanceSyncController) and the balance
 * fields in the CSA zone-accounts download API.
 */

use App\Models\BalanceSyncItem;
use App\Models\BalanceSyncRun;
use App\Models\BillingCycle;
use App\Models\CsaAssignment;
use App\Models\CustomerAccount;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

function screenUser(string $role): User
{
    static $n = 0;
    $n++;

    return User::forceCreate([
        'name' => "{$role} {$n}",
        'email' => "screen{$n}@example.test",
        'username' => "screen{$n}",
        'password' => bcrypt('password'),
        'role' => $role,
        'status' => 'ACTIVE',
    ]);
}

function screenRun(string $status, array $attributes = []): BalanceSyncRun
{
    return BalanceSyncRun::forceCreate([
        'requested_at' => now(),
        'scheduled_start' => now()->subHour(),
        'scheduled_end' => now()->addHours(11),
        'status' => $status,
        ...$attributes,
    ]);
}

test('the runs screen shows the active run and history', function () {
    screenRun('completed', ['total_accounts' => 10, 'processed_count' => 10, 'success_count' => 10]);
    $active = screenRun('running', ['total_accounts' => 200, 'processed_count' => 50, 'success_count' => 45, 'failed_count' => 5]);

    $this->actingAs(screenUser('ADMIN'))
        ->get(route('systems.balance-sync.index'))
        ->assertOk()
        ->assertSee("Run #{$active->id}")
        ->assertSeeInOrder(['45', 'Successful', '5', 'Failed', '150', 'Remaining'])
        ->assertSee('Refresh')
        ->assertDontSee('window.location.reload', false);
});

test('the runs screen shows when the next automatic run is due', function () {
    $this->travelTo(now()->setDate(2026, 12, 17)->setTime(10, 0));
    // The line sits in the current-run card, so it needs a run in progress.
    screenRun('running', ['scheduled_start' => now()->setTime(18, 0)->subDay(), 'scheduled_end' => now()->setTime(18, 0)]);
    $admin = screenUser('ADMIN');

    // The run started Wed 16 Dec 18:00, so the next one is Fri 18 Dec 18:00.
    $this->actingAs($admin)
        ->get(route('systems.balance-sync.index'))
        ->assertSee('Next automatic run:', false)
        ->assertSee('Fri, 18 Dec 18:00');

    config(['services.balance_api.auto_interval_hours' => 0]);

    $this->actingAs($admin)
        ->get(route('systems.balance-sync.index'))
        ->assertSee('Automatic runs are off');
});

test('scheduling creates one run and refuses a second', function () {
    $admin = screenUser('IT');

    $this->actingAs($admin)
        ->from(route('systems.balance-sync.index'))
        ->post(route('systems.balance-sync.trigger'))
        ->assertRedirect(route('systems.balance-sync.index'))
        ->assertSessionHas('success');

    $this->actingAs($admin)
        ->from(route('systems.balance-sync.index'))
        ->post(route('systems.balance-sync.trigger'))
        ->assertSessionHas('warning');

    expect(BalanceSyncRun::count())->toBe(1)
        ->and(BalanceSyncRun::first()->triggered_by)->toBe($admin->id);
});

test('check now starts a new run immediately for 12 hours', function () {
    $this->actingAs(screenUser('ADMIN'))
        ->from(route('systems.balance-sync.index'))
        ->post(route('systems.balance-sync.check-now'))
        ->assertSessionHas('success');

    $run = BalanceSyncRun::sole();
    expect($run->status)->toBe('pending')
        ->and($run->scheduled_start->lte(now()))->toBeTrue()
        ->and((int) round($run->scheduled_start->diffInHours($run->scheduled_end)))->toBe(12);
});

test('check now brings a scheduled run forward and refuses while one is running', function () {
    $admin = screenUser('ADMIN');
    $scheduled = screenRun('pending', ['scheduled_start' => now()->addHours(5), 'scheduled_end' => now()->addHours(17)]);

    $this->actingAs($admin)->post(route('systems.balance-sync.check-now'))->assertSessionHas('success');

    expect(BalanceSyncRun::count())->toBe(1)
        ->and($scheduled->fresh()->scheduled_start->lte(now()))->toBeTrue();

    $scheduled->update(['status' => 'running']);

    $this->actingAs($admin)->post(route('systems.balance-sync.check-now'))->assertSessionHas('warning');
});

test('not-found accounts are listed and exported', function () {
    $run = screenRun('completed', ['not_found_count' => 1]);
    BalanceSyncItem::forceCreate(['run_id' => $run->id, 'account_number' => 'GHOST1', 'status' => 'not_found', 'attempts' => 1, 'last_error' => 'Account Not Found']);
    BalanceSyncItem::forceCreate(['run_id' => $run->id, 'account_number' => 'GOOD1', 'status' => 'success', 'balance' => 10]);
    $admin = screenUser('ADMIN');

    $this->actingAs($admin)
        ->get(route('systems.balance-sync.show', [$run, 'status' => 'not_found']))
        ->assertOk()
        ->assertSee('GHOST1')
        ->assertDontSee('GOOD1');

    $csv = $this->actingAs($admin)
        ->get(route('systems.balance-sync.export', [$run, 'status' => 'not_found']))
        ->assertOk()
        ->streamedContent();

    expect($csv)->toContain('GHOST1')->toContain('Account Not Found')->not->toContain('GOOD1');
});

test('resume now restarts a paused run when the API answers', function () {
    Http::fake(['*' => Http::response(['balance' => '5.00'])]);
    $run = screenRun('paused_api_down', ['meta' => ['paused_at' => now()->toIso8601String()]]);
    BalanceSyncItem::forceCreate(['run_id' => $run->id, 'account_number' => 'ACC1', 'status' => 'pending']);

    $this->actingAs(screenUser('ADMIN'))
        ->from(route('systems.balance-sync.index'))
        ->post(route('systems.balance-sync.resume', $run))
        ->assertSessionHas('success');

    expect($run->fresh()->status)->toBe('running');
});

test('resume now keeps the run paused and shows why when the API still fails', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 60: SSL certificate problem: self-signed certificate in certificate chain'));
    $run = screenRun('paused_api_down', ['meta' => ['paused_at' => now()->toIso8601String()]]);
    BalanceSyncItem::forceCreate(['run_id' => $run->id, 'account_number' => 'ACC1', 'status' => 'pending']);
    $admin = screenUser('ADMIN');

    $this->actingAs($admin)
        ->from(route('systems.balance-sync.index'))
        ->post(route('systems.balance-sync.resume', $run))
        ->assertSessionHas('warning', fn ($message) => str_contains($message, 'cURL error 60'));

    expect($run->fresh()->status)->toBe('paused_api_down');

    $this->actingAs($admin)
        ->get(route('systems.balance-sync.index'))
        ->assertSee('Resume Now')
        ->assertSee('self-signed certificate');
});

test('pause stops a running run until a user resumes it', function () {
    Http::fake();
    $run = screenRun('running', ['total_accounts' => 10]);
    BalanceSyncItem::forceCreate(['run_id' => $run->id, 'account_number' => 'ACC1', 'status' => 'pending']);
    $admin = screenUser('ADMIN');

    $this->actingAs($admin)->get(route('systems.balance-sync.index'))->assertSee('Pause');

    $this->actingAs($admin)
        ->from(route('systems.balance-sync.index'))
        ->post(route('systems.balance-sync.pause', $run))
        ->assertSessionHas('success');

    $run->refresh();
    expect($run->status)->toBe('paused')
        ->and($run->meta['paused_by'])->toBe($admin->name);

    // Jobs wait instead of calling the API.
    $job = (new App\Jobs\FetchAccountBalanceJob($run->id, 'ACC1'))->withFakeQueueInteractions();
    $job->handle();
    $job->assertReleased();

    // The automatic resume ignores a manual pause, even long after the cooldown.
    $this->travel(30)->minutes();
    $this->artisan('balance:resume-paused')->assertSuccessful();
    expect($run->fresh()->status)->toBe('paused');

    $this->actingAs($admin)->get(route('systems.balance-sync.index'))->assertSee('Resume Now');

    $this->actingAs($admin)
        ->from(route('systems.balance-sync.index'))
        ->post(route('systems.balance-sync.resume', $run))
        ->assertSessionHas('success');

    expect($run->fresh()->status)->toBe('running')
        ->and($run->fresh()->meta)->not->toHaveKey('paused_by');

    Http::assertNothingSent(); // resuming a manual pause needs no API probe
});

test('pause refuses a run that is not in progress', function () {
    $run = screenRun('completed');

    $this->actingAs(screenUser('ADMIN'))
        ->from(route('systems.balance-sync.index'))
        ->post(route('systems.balance-sync.pause', $run))
        ->assertSessionHas('warning');

    expect($run->fresh()->status)->toBe('completed');
});

test('the run screen filters items by status', function () {
    $run = screenRun('completed_with_gaps');
    BalanceSyncItem::forceCreate(['run_id' => $run->id, 'account_number' => 'GOOD1', 'status' => 'success', 'balance' => 10]);
    BalanceSyncItem::forceCreate(['run_id' => $run->id, 'account_number' => 'BAD1', 'status' => 'failed', 'attempts' => 3, 'last_error' => 'HTTP 500']);

    $this->actingAs(screenUser('ADMIN'))
        ->get(route('systems.balance-sync.show', [$run, 'status' => 'failed']))
        ->assertOk()
        ->assertSee('BAD1')
        ->assertSee('HTTP 500')
        ->assertDontSee('GOOD1');
});

test('only roles with system.balance-sync.view (ADMIN and IT by default) can open the screens', function () {
    // A missing permission shows the 403 page; the user stays signed in.
    $this->actingAs(screenUser('SUPERVISOR'))
        ->get(route('systems.balance-sync.index'))
        ->assertForbidden();
});

test('the zone accounts download includes balance and checked_at', function () {
    $zone = Zone::forceCreate(['code' => 'Z1', 'name' => 'Zone 1', 'district' => 'Test', 'province' => 'Test']);
    $cycle = BillingCycle::forceCreate([
        'name' => 'June', 'start_date' => '2026-06-01', 'end_date' => '2026-06-28',
        'status' => 'active', 'can_download' => true,
    ]);
    $csa = screenUser('CSA');

    CsaAssignment::forceCreate([
        'csa_id' => $csa->id, 'zone_id' => $zone->id, 'billing_cycle_id' => $cycle->id,
        'status' => 'active', 'assignment_type' => 'primary', 'target' => 10,
    ]);

    CustomerAccount::forceCreate([
        'account_number' => 'ACC1', 'customer_name' => 'Checked', 'zone_id' => $zone->id,
        'account_status' => 'ACTIVE', 'balance' => -10343.45, 'checked_at' => '2026-06-02',
    ]);
    CustomerAccount::forceCreate([
        'account_number' => 'ACC2', 'customer_name' => 'Never checked', 'zone_id' => $zone->id,
        'account_status' => 'ACTIVE', 'balance' => null, 'checked_at' => null,
    ]);

    Sanctum::actingAs($csa);

    $accounts = collect($this->getJson(route('api.v1.accounts.downloadZoneAccounts'))
        ->assertOk()
        ->json('data.accounts'))
        ->keyBy('account_number');

    expect($accounts['ACC1'])->toMatchArray(['balance' => '-10343.45', 'checked_at' => '2026-06-02'])
        ->and($accounts['ACC2'])->toMatchArray(['balance' => null, 'checked_at' => null]);
});

test('the customer account page shows the balance and when it was checked', function () {
    $zone = Zone::forceCreate(['code' => 'Z1', 'name' => 'Zone 1', 'district' => 'Test', 'province' => 'Test']);
    $cycle = BillingCycle::forceCreate(['name' => 'June', 'start_date' => '2026-06-01', 'end_date' => '2026-06-28', 'status' => 'active']);

    // AccountsController::show() expects the zone to have an assignment.
    CsaAssignment::forceCreate(['csa_id' => screenUser('CSA')->id, 'zone_id' => $zone->id, 'billing_cycle_id' => $cycle->id, 'status' => 'active']);

    $checked = CustomerAccount::forceCreate([
        'account_number' => 'ACC1', 'customer_name' => 'Checked', 'zone_id' => $zone->id,
        'account_status' => 'metered', 'balance' => -10343.45, 'checked_at' => now()->toDateString(),
    ]);
    $unchecked = CustomerAccount::forceCreate([
        'account_number' => 'ACC2', 'customer_name' => 'Unchecked', 'zone_id' => $zone->id,
        'account_status' => 'metered', 'checked_at' => null,
    ]);

    $admin = screenUser('ADMIN');

    $this->actingAs($admin)
        ->get(route('readings.accounts.show', $checked))
        ->assertOk()
        ->assertSeeInOrder(['Balance', '-10,343.45', 'Balance Checked', now()->format('d M, Y'), '(today)']);

    $this->actingAs($admin)
        ->get(route('readings.accounts.show', $unchecked))
        ->assertOk()
        ->assertSeeInOrder(['Balance Checked', 'Never']);
});

// TODO: None
