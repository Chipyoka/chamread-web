<?php

namespace App\Jobs;

use App\Models\BalanceSyncItem;
use App\Models\BalanceSyncRun;
use App\Models\CustomerAccount;
use App\Models\SystemNotification;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Fetches one customer account's balance from the balance API for a sync run.
 *
 * Retry model:
 * - The job may be released any number of times until the run's scheduled
 *   end (retryUntil). Rate-limit releases, 429 responses and a paused run
 *   only delay the job; they do not use up its error budget.
 * - Real errors (failed HTTP responses, bad payloads, connection failures)
 *   are limited by maxExceptions, with backoff() between them.
 *
 * Counting: every item reaches exactly one final status (success, not_found
 * or failed) through a conditional update on status = 'pending', and the run's counters
 * change only when that update succeeds. Retries, releases and late or
 * duplicate executions therefore never count twice.
 */
class FetchAccountBalanceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Queue that holds only balance sync jobs; cleared when a run closes. */
    public const QUEUE = 'balance-sync';

    /** Errors in this window that pause the run (circuit breaker). */
    private const BREAKER_ERRORS = 20;

    private const BREAKER_WINDOW_MINUTES = 5;

    /** Delay before a job re-checks a paused run. */
    private const PAUSED_RELEASE_SECONDS = 120;

    /** Real errors allowed before the item is marked failed. */
    public int $maxExceptions = 3;

    /**
     * @param  int  $runId  BalanceSyncRun the item belongs to.
     * @param  string  $accountNumber  Account to fetch; matches balance_sync_items.account_number.
     * @param  CarbonInterface|null  $deadline  Time after which the job stops retrying, normally
     *         the run's scheduled_end. Null falls back to 12 hours after dispatch.
     */
    public function __construct(
        public int $runId,
        public string $accountNumber,
        public ?CarbonInterface $deadline = null,
    ) {}

    public function middleware(): array
    {
        return [new RateLimited('balance-api')];
    }

    /**
     * Seconds to wait after each real error.
     *
     * @return array<int>
     */
    public function backoff(): array
    {
        return [15, 60, 300];
    }

    /**
     * Retry, release and rate-limit freely until this time; the worker fails
     * the job once it has passed.
     */
    public function retryUntil(): CarbonInterface
    {
        return $this->deadline ?? now()->addHours(12);
    }

    /**
     * @throws Throwable On a real error, so the queue applies backoff and maxExceptions.
     */
    public function handle(): void
    {
        $run = BalanceSyncRun::find($this->runId);

        // A run that is gone or finished needs nothing more; returning deletes the job.
        if (! $run || ! in_array($run->status, BalanceSyncRun::IN_PROGRESS_STATUSES, true)) {
            return;
        }

        if (in_array($run->status, BalanceSyncRun::PAUSED_STATUSES, true)) {
            $this->release(self::PAUSED_RELEASE_SECONDS);

            return;
        }

        $item = $this->pendingItem();

        if (! $item) {
            return;
        }

        try {
            $response = self::balanceApi()
                // Retry connection blips only; HTTP error responses are handled below.
                ->retry(2, 500, fn (Throwable $e) => $e instanceof ConnectionException, throw: false)
                ->get(config('services.balance_api.url'), [
                    'query' => $this->accountNumber,
                ]);

            if ($response->status() === 429) {
                $this->release((int) $response->header('Retry-After') ?: 60);

                return;
            }

            if ($response->failed()) {
                throw new RuntimeException("HTTP {$response->status()}");
            }

            if (self::isAccountNotFound($response->json())) {
                $this->recordNotFound($run, $item, trim((string) $response->json('response')));

                return;
            }

            $rawBalance = $response->json('balance');

            if ($rawBalance === null) {
                throw new RuntimeException('Response missing balance field');
            }

            $this->recordSuccess($run, $item, self::parseBalance($rawBalance));
        } catch (Throwable $e) {
            $item->update([
                'last_error' => substr($e->getMessage(), 0, 250),
                'attempts' => min($item->attempts + 1, 255),
            ]);

            $this->checkCircuitBreaker($run);

            throw $e;
        }
    }

    /**
     * Called by the queue once the job will not run again: maxExceptions
     * reached, or retryUntil passed.
     *
     * An item that was tried at least once is marked failed. One never tried
     * (rate limited or paused until the deadline) stays pending, so
     * balance:close-run reports it as not attempted.
     */
    public function failed(?Throwable $e): void
    {
        $run = BalanceSyncRun::find($this->runId);
        $item = $this->pendingItem();

        if (! $run || ! $item || $item->attempts === 0) {
            return;
        }

        $marked = BalanceSyncItem::whereKey($item->id)
            ->where('status', 'pending')
            ->update(['status' => 'failed']);

        if ($marked) {
            BalanceSyncRun::whereKey($run->id)->incrementEach(['failed_count' => 1, 'processed_count' => 1]);
        }
    }

    /**
     * Convert the API's formatted balance to a decimal string.
     * Example: "-10,343.45" becomes "-10343.45".
     */
    public static function parseBalance(string|int|float $raw): string
    {
        return str_replace(',', '', (string) $raw);
    }

    /**
     * HTTP client for the balance API, with its timeout and TLS settings from
     * config('services.balance_api'). Shared with balance:resume-paused.
     *
     * TLS verification uses, in order: verify_ssl = false (no verification),
     * ca_bundle (trust that CA file), or the php.ini/bundled CA store.
     * use_system_ca additionally trusts the operating system's certificate
     * store (curl's native CA option), for CAs installed there.
     */
    public static function balanceApi(): PendingRequest
    {
        $config = config('services.balance_api');

        $verify = match (true) {
            ! filter_var($config['verify_ssl'] ?? true, FILTER_VALIDATE_BOOL) => false,
            ! empty($config['ca_bundle']) => $config['ca_bundle'],
            default => true,
        };

        $options = ['verify' => $verify];

        if ($verify !== false && filter_var($config['use_system_ca'] ?? false, FILTER_VALIDATE_BOOL)) {
            $options['curl'] = [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA];
        }

        return Http::timeout($config['timeout'])->withOptions($options);
    }

    /**
     * Whether a successful (200) response says the account does not exist.
     *
     * The API reports this as {"status": "ERROR", "response": " Account Not Found"}.
     * Other ERROR responses are not matched and stay retryable errors.
     *
     * @param  mixed  $body  Decoded JSON body.
     */
    public static function isAccountNotFound(mixed $body): bool
    {
        return is_array($body)
            && strtoupper(trim((string) ($body['status'] ?? ''))) === 'ERROR'
            && str_contains(strtolower((string) ($body['response'] ?? '')), 'not found');
    }

    private function pendingItem(): ?BalanceSyncItem
    {
        return BalanceSyncItem::where('run_id', $this->runId)
            ->where('account_number', $this->accountNumber)
            ->where('status', 'pending')
            ->first();
    }

    /**
     * Mark the item successful and copy the balance to the customer account.
     * Does nothing if the item already left 'pending' (for example the run was
     * closed while the request was in flight).
     */
    private function recordSuccess(BalanceSyncRun $run, BalanceSyncItem $item, string $balance): void
    {
        $marked = BalanceSyncItem::whereKey($item->id)
            ->where('status', 'pending')
            ->update([
                'status' => 'success',
                'balance' => $balance,
                'last_error' => null,
                'attempts' => min($item->attempts + 1, 255),
                'updated_at' => now(),
            ]);

        if (! $marked) {
            return;
        }

        CustomerAccount::where('account_number', $this->accountNumber)->update([
            'balance' => $balance,
            'checked_at' => now(),
        ]);

        BalanceSyncRun::whereKey($run->id)->incrementEach(['success_count' => 1, 'processed_count' => 1]);
    }

    /**
     * Mark the item as unknown to the balance API. Final on the first answer:
     * asking again would get the same reply. The customer account's stored
     * balance is left unchanged.
     */
    private function recordNotFound(BalanceSyncRun $run, BalanceSyncItem $item, string $message): void
    {
        $marked = BalanceSyncItem::whereKey($item->id)
            ->where('status', 'pending')
            ->update([
                'status' => 'not_found',
                'last_error' => substr($message ?: 'Account Not Found', 0, 250),
                'attempts' => min($item->attempts + 1, 255),
                'updated_at' => now(),
            ]);

        if ($marked) {
            BalanceSyncRun::whereKey($run->id)->incrementEach(['not_found_count' => 1, 'processed_count' => 1]);
        }
    }

    /**
     * Pause the run when the API keeps failing, so the remaining jobs wait
     * instead of using up their error budget. balance:resume-paused restarts it.
     */
    private function checkCircuitBreaker(BalanceSyncRun $run): void
    {
        // Not-found answers mean the API is working; only real errors count.
        $recentErrors = BalanceSyncItem::where('run_id', $run->id)
            ->whereIn('status', ['pending', 'failed'])
            ->whereNotNull('last_error')
            ->where('updated_at', '>=', now()->subMinutes(self::BREAKER_WINDOW_MINUTES))
            ->count();

        if ($recentErrors < self::BREAKER_ERRORS) {
            return;
        }

        $paused = BalanceSyncRun::whereKey($run->id)
            ->where('status', 'running')
            ->update([
                'status' => 'paused_api_down',
                'meta' => json_encode(array_merge($run->meta ?? [], ['paused_at' => now()->toIso8601String()])),
                'updated_at' => now(),
            ]);

        // Only the job that actually flipped the status sends the notification.
        if ($paused) {
            SystemNotification::create([
                'title' => 'Balance sync paused',
                'message' => "Run #{$run->id} paused after {$recentErrors} balance API errors in "
                    . self::BREAKER_WINDOW_MINUTES . ' minutes. It resumes automatically once the API responds.',
                'type' => 'warning',
            ]);
        }
    }
}

// TODO: None
