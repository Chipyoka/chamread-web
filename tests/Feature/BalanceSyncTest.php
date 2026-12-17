<?php

/**
 * Balance sync: FetchAccountBalanceJob retries and counting, the circuit
 * breaker, balance:close-run and balance:resume-paused.
 */

use App\Jobs\FetchAccountBalanceJob;
use App\Models\BalanceSyncItem;
use App\Models\BalanceSyncRun;
use App\Models\CustomerAccount;
use App\Models\SystemNotification;
use App\Models\Zone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

function balanceRun(string $status = 'running', array $meta = []): BalanceSyncRun
{
    return BalanceSyncRun::forceCreate([
        'requested_at' => now(),
        'scheduled_start' => now()->subHour(),
        'scheduled_end' => now()->addHours(11),
        'status' => $status,
        'meta' => $meta,
    ]);
}

function balanceItem(BalanceSyncRun $run, string $account, array $attributes = []): BalanceSyncItem
{
    return BalanceSyncItem::forceCreate([
        'run_id' => $run->id,
        'account_number' => $account,
        'status' => 'pending',
        ...$attributes,
    ]);
}

beforeEach(function () {
    config(['services.balance_api.url' => 'https://balance.test/api', 'services.balance_api.timeout' => 1]);

    $zone = Zone::forceCreate(['code' => 'Z1', 'name' => 'Zone 1', 'district' => 'Test', 'province' => 'Test']);

    CustomerAccount::forceCreate([
        'account_number' => 'ACC1',
        'customer_name' => 'Customer',
        'zone_id' => $zone->id,
        'account_status' => 'ACTIVE',
    ]);
});

test('a successful fetch saves the balance and counts once', function () {
    Http::fake(['*' => Http::response(['balance' => '-10,343.45'])]);
    $run = balanceRun();
    $item = balanceItem($run, 'ACC1');

    (new FetchAccountBalanceJob($run->id, 'ACC1'))->handle();
    (new FetchAccountBalanceJob($run->id, 'ACC1'))->handle(); // duplicate execution

    $run->refresh();
    expect($item->fresh()->status)->toBe('success')
        ->and((float) CustomerAccount::where('account_number', 'ACC1')->value('balance'))->toBe(-10343.45)
        ->and($run->success_count)->toBe(1)
        ->and($run->processed_count)->toBe(1);

    Http::assertSentCount(1);
});

test('the balance API client verifies TLS with the configured CA bundle', function () {
    $verify = fn () => FetchAccountBalanceJob::balanceApi()->getOptions()['verify'];

    expect($verify())->toBeTrue();

    config(['services.balance_api.ca_bundle' => 'C:/certs/internal-ca.pem']);
    expect($verify())->toBe('C:/certs/internal-ca.pem');

    config(['services.balance_api.verify_ssl' => 'false']);
    expect($verify())->toBeFalse();
});

test('the balance API client can trust the system certificate store', function () {
    config(['services.balance_api.use_system_ca' => 'true']);

    expect(FetchAccountBalanceJob::balanceApi()->getOptions()['curl'])
        ->toBe([CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]);
});

test('check-api reports a working API', function () {
    config(['services.balance_api.url' => 'http://balance.test/api']);
    Http::fake(['*' => Http::response(['balance' => '12.50'])]);

    $this->artisan('balance:check-api ACC1')
        ->expectsOutputToContain('balance 12.50')
        ->assertSuccessful();
});

test('check-api treats a not-found answer as a working connection', function () {
    config(['services.balance_api.url' => 'http://balance.test/api']);
    Http::fake(['*' => Http::response(['status' => 'ERROR', 'response' => ' Account Not Found'])]);

    $this->artisan('balance:check-api NOPE')
        ->expectsOutputToContain('account not found')
        ->assertSuccessful();
});

test('check-api explains certificate errors and a missing URL', function () {
    config(['services.balance_api.url' => 'http://balance.test/api']);
    Http::fake(fn () => throw new Illuminate\Http\Client\ConnectionException('cURL error 60: SSL certificate problem: self-signed certificate in certificate chain'));

    $this->artisan('balance:check-api ACC1')
        ->expectsOutputToContain('BALANCE_API_USE_SYSTEM_CA=true')
        ->assertFailed();

    config(['services.balance_api.url' => null]);
    $this->artisan('balance:check-api')->assertFailed();
});

test('the balance API rate limit comes from config and defaults to 30 a minute', function () {
    $limit = fn () => Illuminate\Support\Facades\RateLimiter::limiter('balance-api')(new FetchAccountBalanceJob(1, 'ACC1'));

    expect($limit()->maxAttempts)->toBe(30)
        ->and($limit()->decaySeconds)->toBe(60);

    config(['services.balance_api.rate_per_minute' => 20]);
    expect($limit()->maxAttempts)->toBe(20);
});

test('auto-schedule books tonight when the last run is about 48 hours old', function () {
    $this->travelTo(now()->setDate(2026, 12, 16)->setTime(17, 0));
    $last = BalanceSyncRun::forceCreate([
        'requested_at' => now()->subDays(2), 'scheduled_start' => now()->subDays(2)->setTime(18, 0),
        'scheduled_end' => now()->subDay()->setTime(6, 0), 'status' => 'completed',
    ]);

    $this->artisan('balance:auto-schedule')->assertSuccessful();

    $run = BalanceSyncRun::whereKeyNot($last->id)->sole();
    expect($run->scheduled_start->format('Y-m-d H:i'))->toBe('2026-12-16 18:00')
        ->and($run->scheduled_end->format('Y-m-d H:i'))->toBe('2026-12-17 06:00')
        ->and($run->triggered_by)->toBeNull();
});

test('auto-schedule waits while the last run is recent, a run is active, or it is off', function () {
    $this->travelTo(now()->setDate(2026, 12, 16)->setTime(17, 0));

    // A manual run yesterday evening restarts the 48 hours.
    $recent = BalanceSyncRun::forceCreate([
        'requested_at' => now()->subDay(), 'scheduled_start' => now()->subDay()->setTime(20, 0),
        'scheduled_end' => now()->setTime(8, 0), 'status' => 'completed',
    ]);
    $this->artisan('balance:auto-schedule')->assertSuccessful();
    expect(BalanceSyncRun::count())->toBe(1);

    $recent->update(['scheduled_start' => now()->subDays(3), 'status' => 'running']);
    $this->artisan('balance:auto-schedule')->assertSuccessful();
    expect(BalanceSyncRun::count())->toBe(1);

    $recent->update(['status' => 'completed']);
    config(['services.balance_api.auto_interval_hours' => 0]);
    $this->artisan('balance:auto-schedule')->assertSuccessful();
    expect(BalanceSyncRun::count())->toBe(1);
});

test('auto-schedule books exactly the run the screen announced', function () {
    $this->travelTo(now()->setDate(2026, 12, 16)->setTime(9, 0));
    BalanceSyncRun::forceCreate([
        'requested_at' => now()->subDays(2), 'scheduled_start' => now()->subDays(2)->setTime(18, 0),
        'scheduled_end' => now()->subDay()->setTime(6, 0), 'status' => 'completed',
    ]);

    $announced = BalanceSyncRun::nextAutomaticStart();
    expect($announced->format('Y-m-d H:i'))->toBe('2026-12-16 18:00');

    $this->travelTo(now()->setTime(17, 0));
    $this->artisan('balance:auto-schedule')->assertSuccessful();

    expect(BalanceSyncRun::where('status', 'pending')->sole()->scheduled_start->equalTo($announced))->toBeTrue();
});

test('auto-schedule books the first run when there has never been one', function () {
    $this->travelTo(now()->setDate(2026, 12, 16)->setTime(17, 0));

    $this->artisan('balance:auto-schedule')->assertSuccessful();

    expect(BalanceSyncRun::sole()->status)->toBe('pending');
});

test('a 429 response releases the job without touching the item or counters', function () {
    Http::fake(['*' => Http::response([], 429, ['Retry-After' => '30'])]);
    $run = balanceRun();
    $item = balanceItem($run, 'ACC1');

    $job = (new FetchAccountBalanceJob($run->id, 'ACC1'))->withFakeQueueInteractions();
    $job->handle();

    $job->assertReleased(30);
    expect($item->fresh()->only(['status', 'attempts']))->toBe(['status' => 'pending', 'attempts' => 0])
        ->and($run->fresh()->processed_count)->toBe(0);
});

test('errors keep the item pending until the job finally fails, then count once', function () {
    Http::fake(['*' => Http::response([], 500)]);
    $run = balanceRun();
    $item = balanceItem($run, 'ACC1');
    $job = new FetchAccountBalanceJob($run->id, 'ACC1');

    expect(fn () => $job->handle())->toThrow(RuntimeException::class, 'HTTP 500');
    expect($item->fresh()->only(['status', 'attempts', 'last_error']))
        ->toBe(['status' => 'pending', 'attempts' => 1, 'last_error' => 'HTTP 500'])
        ->and($run->fresh()->failed_count)->toBe(0);

    $job->failed(new RuntimeException('HTTP 500'));
    $job->failed(new RuntimeException('HTTP 500'));

    $run->refresh();
    expect($item->fresh()->status)->toBe('failed')
        ->and($run->failed_count)->toBe(1)
        ->and($run->processed_count)->toBe(1);
});

test('a job that never reached the API leaves its item for close-run', function () {
    $run = balanceRun();
    $item = balanceItem($run, 'ACC1');

    (new FetchAccountBalanceJob($run->id, 'ACC1'))->failed(null);

    expect($item->fresh()->status)->toBe('pending')
        ->and($run->fresh()->failed_count)->toBe(0);
});

test('a paused run delays the job and a finished run ends it', function () {
    Http::fake();
    $paused = balanceRun('paused_api_down');
    balanceItem($paused, 'ACC1');

    $job = (new FetchAccountBalanceJob($paused->id, 'ACC1'))->withFakeQueueInteractions();
    $job->handle();
    $job->assertReleased(120);

    $paused->update(['status' => 'completed']);
    $job = (new FetchAccountBalanceJob($paused->id, 'ACC1'))->withFakeQueueInteractions();
    $job->handle();
    $job->assertNotReleased();

    Http::assertNothingSent();
});

test('retryUntil follows the run deadline', function () {
    $deadline = now()->addHours(3);

    expect((new FetchAccountBalanceJob(1, 'ACC1', $deadline))->retryUntil()->equalTo($deadline))->toBeTrue();
});

test('repeated errors pause the run once and notify', function () {
    Http::fake(['*' => Http::response([], 503)]);
    $run = balanceRun();

    foreach (range(1, 19) as $i) {
        balanceItem($run, "OTHER{$i}", ['attempts' => 1, 'last_error' => 'HTTP 503']);
    }
    balanceItem($run, 'ACC1');

    expect(fn () => (new FetchAccountBalanceJob($run->id, 'ACC1'))->handle())->toThrow(RuntimeException::class);

    expect($run->fresh()->status)->toBe('paused_api_down')
        ->and($run->fresh()->meta)->toHaveKey('paused_at')
        ->and(SystemNotification::where('title', 'Balance sync paused')->count())->toBe(1);
});

test('close-run finalises items, fixes counters and clears the queue', function () {
    config(['queue.default' => 'database']);
    $run = balanceRun();
    balanceItem($run, 'ACC1', ['attempts' => 2, 'last_error' => 'HTTP 500']);
    balanceItem($run, 'ACC2');
    balanceItem($run, 'ACC3', ['status' => 'success', 'attempts' => 1]);
    BalanceSyncRun::whereKey($run->id)->update(['success_count' => 1, 'processed_count' => 1, 'scheduled_end' => now()->subMinute()]);

    FetchAccountBalanceJob::dispatch($run->id, 'ACC2', now()->addHour())->onQueue(FetchAccountBalanceJob::QUEUE);
    expect(DB::table('jobs')->where('queue', FetchAccountBalanceJob::QUEUE)->count())->toBe(1);

    $this->artisan('balance:close-run')->assertSuccessful();

    $run->refresh();
    expect(BalanceSyncItem::where('run_id', $run->id)->pluck('status', 'account_number')->all())
        ->toBe(['ACC1' => 'failed', 'ACC2' => 'not_attempted', 'ACC3' => 'success'])
        ->and($run->status)->toBe('completed_with_gaps')
        ->and($run->only(['success_count', 'failed_count', 'skipped_count', 'processed_count']))
            ->toBe(['success_count' => 1, 'failed_count' => 1, 'skipped_count' => 1, 'processed_count' => 2])
        ->and(DB::table('jobs')->where('queue', FetchAccountBalanceJob::QUEUE)->count())->toBe(0);
});

test('resume-paused waits for the cooldown, then resumes when the API answers', function () {
    Http::fake(['*' => Http::response(['balance' => '100.00'])]);
    $run = balanceRun('paused_api_down', ['paused_at' => now()->subMinutes(5)->toIso8601String()]);
    balanceItem($run, 'ACC1');

    $this->artisan('balance:resume-paused')->assertSuccessful();
    expect($run->fresh()->status)->toBe('paused_api_down');
    Http::assertNothingSent();

    $this->travel(6)->minutes();
    $this->artisan('balance:resume-paused')->assertSuccessful();

    expect($run->fresh()->status)->toBe('running')
        ->and($run->fresh()->meta)->not->toHaveKey('paused_at')
        ->and(SystemNotification::where('title', 'Balance sync resumed')->count())->toBe(1);
});

test('resume-paused --now skips the cooldown', function () {
    Http::fake(['*' => Http::response(['balance' => '100.00'])]);
    $run = balanceRun('paused_api_down', ['paused_at' => now()->toIso8601String()]);
    balanceItem($run, 'ACC1');

    $this->artisan('balance:resume-paused --now')->assertSuccessful();

    expect($run->fresh()->status)->toBe('running');
});

test('resume-paused keeps the run paused while the API is down', function () {
    Http::fake(['*' => Http::response([], 503)]);
    $run = balanceRun('paused_api_down', ['paused_at' => now()->subMinutes(15)->toIso8601String()]);
    balanceItem($run, 'ACC1');

    $this->artisan('balance:resume-paused')->assertSuccessful();

    expect($run->fresh()->status)->toBe('paused_api_down')
        ->and($run->fresh()->meta)->toHaveKey('last_probe_at');
});

test('an unknown account is recorded as not found after one call', function () {
    Http::fake(['*' => Http::response(['status' => 'ERROR', 'response' => ' Account Not Found'])]);
    $run = balanceRun();

    foreach (range(1, 25) as $i) {
        balanceItem($run, "MISSING{$i}");
        (new FetchAccountBalanceJob($run->id, "MISSING{$i}"))->handle();
    }

    $run->refresh();
    expect(BalanceSyncItem::where('run_id', $run->id)->where('status', 'not_found')->count())->toBe(25)
        ->and(BalanceSyncItem::where('run_id', $run->id)->value('last_error'))->toBe('Account Not Found')
        ->and($run->not_found_count)->toBe(25)
        ->and($run->processed_count)->toBe(25)
        ->and($run->status)->toBe('running'); // not-found answers never trip the circuit breaker

    Http::assertSentCount(25);
});

test('other ERROR answers stay retryable errors', function () {
    Http::fake(['*' => Http::response(['status' => 'ERROR', 'response' => 'Service unavailable'])]);
    $run = balanceRun();
    $item = balanceItem($run, 'ACC1');

    expect(fn () => (new FetchAccountBalanceJob($run->id, 'ACC1'))->handle())
        ->toThrow(RuntimeException::class, 'Response missing balance field');
    expect($item->fresh()->status)->toBe('pending');
});

test('resume-paused treats a not-found answer as a healthy API', function () {
    Http::fake(['*' => Http::response(['status' => 'ERROR', 'response' => ' Account Not Found'])]);
    $run = balanceRun('paused_api_down', ['paused_at' => now()->subMinutes(15)->toIso8601String()]);
    balanceItem($run, 'ACC1');

    $this->artisan('balance:resume-paused')->assertSuccessful();

    expect($run->fresh()->status)->toBe('running');
});

test('close-run closes a manually paused run at its end', function () {
    $run = balanceRun('paused');
    balanceItem($run, 'ACC1');
    $run->update(['scheduled_end' => now()->subMinute()]);

    $this->artisan('balance:close-run')->assertSuccessful();

    expect($run->fresh()->status)->toBe('completed_with_gaps')
        ->and(BalanceSyncItem::where('run_id', $run->id)->value('status'))->toBe('not_attempted');
});

test('close-run leaves a run alone until its end and cancels missed pending runs', function () {
    $running = balanceRun();
    $missed = BalanceSyncRun::forceCreate([
        'requested_at' => now()->subDay(),
        'scheduled_start' => now()->subDay(),
        'scheduled_end' => now()->subHours(12),
        'status' => 'pending',
    ]);

    $this->artisan('balance:close-run')->assertSuccessful();

    expect($running->fresh()->status)->toBe('running')
        ->and($missed->fresh()->status)->toBe('cancelled');
});

// TODO: None
