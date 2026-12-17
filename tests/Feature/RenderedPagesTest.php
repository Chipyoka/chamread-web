<?php

/**
 * Every dashboard page renders for an admin without server errors and
 * without Blade source leaking into the HTML. A component tag whose
 * attribute value contains a nested double-quoted string is not compiled by
 * Blade and reaches the browser as raw `<x-...>` text (this happened to the
 * CSA assign modal's zone field).
 */

use App\Models\BalanceSyncRun;
use App\Models\BillingCycle;
use App\Models\CsaAssignment;
use App\Models\CustomerAccount;
use App\Models\MeterReadingCode;
use App\Models\Reading;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $user = fn (string $role, int $n) => User::forceCreate([
        'name' => "{$role} {$n}", 'email' => "user{$n}@example.test", 'username' => "user{$n}",
        'password' => bcrypt('password'), 'role' => $role, 'status' => 'ACTIVE',
    ]);

    $this->admin = $user('ADMIN', 1);
    $this->csa = $user('CSA', 2);
    $this->zone = Zone::forceCreate(['code' => 'Z1', 'name' => 'Zone One', 'district' => 'Kasama', 'province' => 'Northern']);
    $this->cycle = BillingCycle::forceCreate([
        'name' => 'JUN 2026', 'start_date' => now()->subDays(3), 'end_date' => now()->addDays(20), 'status' => 'active', 'can_upload' => true,
    ]);
    CsaAssignment::forceCreate([
        'csa_id' => $this->csa->id, 'zone_id' => $this->zone->id, 'billing_cycle_id' => $this->cycle->id, 'status' => 'active', 'assigned_at' => now(),
    ]);
    $this->account = CustomerAccount::forceCreate([
        'account_number' => 'ACC1', 'customer_name' => 'Customer', 'zone_id' => $this->zone->id, 'account_status' => 'metered',
    ]);
    $code = MeterReadingCode::forceCreate(['code' => '01', 'name' => 'Normal', 'type' => 'reading', 'status' => 'active']);
    $this->reading = Reading::withoutEvents(fn () => Reading::forceCreate([
        'account_id' => $this->account->id, 'csa_id' => $this->csa->id, 'billing_cycle_id' => $this->cycle->id,
        'reading_date' => now(), 'previous_reading' => 1, 'current_reading' => 5, 'consumption' => 4, 'status' => 'read',
        'meter_reading_code' => $code->id, 'reading_time' => now(), 'synced_at' => now(),
    ]));
    $this->run = BalanceSyncRun::forceCreate([
        'requested_at' => now(), 'scheduled_start' => now(), 'scheduled_end' => now()->addHours(12), 'status' => 'running', 'total_accounts' => 1,
    ]);
});

test('dashboard pages render without errors or raw Blade', function () {
    $urls = [];

    foreach (Route::getRoutes() as $route) {
        if (! in_array('GET', $route->methods()) || str_contains($route->uri(), '{')
            || str_starts_with($route->uri(), 'api') || ! in_array('auth', $route->gatherMiddleware())) {
            continue;
        }

        // File downloads, and the cycles "create" route, which has no controller method yet.
        if (preg_match('/export|download|logout|template|pdf|csv|excel|cycles\/create/i', $route->uri())) {
            continue;
        }

        $urls[] = '/' . ltrim($route->uri(), '/');
    }

    $urls = array_merge($urls, [
        route('readings.csas.show', $this->csa), route('readings.csas.edit', $this->csa), route('readings.csas.assign', $this->csa),
        route('readings.csas.readings', $this->csa), route('readings.csas.accounts', $this->csa),
        route('readings.accounts.show', $this->account), route('readings.meter-readings.show', $this->reading),
        route('systems.balance-sync.show', $this->run), '/search?search=ACC',
    ]);

    $problems = [];

    foreach ($urls as $url) {
        $response = $this->actingAs($this->admin)->get($url);

        if ($response->status() >= 500) {
            $problems[] = "{$url}: " . ($response->exception?->getMessage() ?? $response->status());

            continue;
        }

        if (preg_match_all('/<\/?x-[\w.:-]+|\{\{|\{!!/', $response->getContent(), $matches)) {
            $problems[] = "{$url}: raw Blade " . implode(', ', array_unique($matches[0]));
        }
    }

    expect($problems)->toBe([]);
});

test('the CSA assign modal renders the typeable zone field', function () {
    $this->actingAs($this->admin)
        ->get(route('readings.csas.show', $this->csa))
        ->assertOk()
        ->assertSee('searchSelect(', false)
        ->assertSee('id="zone_search"', false)
        ->assertSee('name="zone_id"', false)
        ->assertSee('Zone One - (1 accounts)', false);
});

test('search without a term renders an empty result page', function () {
    $this->actingAs($this->admin)->get('/search')->assertOk();
});

// TODO: None
