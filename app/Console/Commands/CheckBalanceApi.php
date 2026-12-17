<?php

namespace App\Console\Commands;

use App\Jobs\FetchAccountBalanceJob;
use App\Models\BalanceSyncItem;
use App\Models\CustomerAccount;
use Illuminate\Console\Command;
use Throwable;

/**
 * Diagnoses the connection to the balance API using the configured
 * services.balance_api settings, so it works for whatever BALANCE_API_URL is.
 *
 * Shows the TLS settings in effect, the certificate chain the server presents
 * (optionally saved as a PEM file for BALANCE_API_CA_BUNDLE), and the result
 * of one real lookup made exactly as the sync job makes it, with a plain
 * explanation of common cURL errors.
 */
class CheckBalanceApi extends Command
{
    protected $signature = 'balance:check-api
                            {account? : Account number to look up (default: a pending account of the latest run, or any account)}
                            {--save-chain= : Save the certificate chain the server presents to this PEM file}';

    protected $description = 'Tests the balance API connection, TLS certificate and one lookup with the current settings';

    public function handle(): int
    {
        $config = config('services.balance_api');
        $url = (string) ($config['url'] ?? '');
        $parts = parse_url($url);

        if (empty($parts['host'])) {
            $this->error('BALANCE_API_URL is not set or is not a valid URL.');

            return self::FAILURE;
        }

        $scheme = $parts['scheme'] ?? 'http';
        $host = $parts['host'];
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        $this->showSettings($scheme, $host, $port, $parts['path'] ?? '/', $config);

        if ($scheme === 'https') {
            $this->showCertificateChain($host, $port, (int) $config['timeout']);
        }

        return $this->testLookup($url, (int) $config['timeout']);
    }

    /**
     * Print the endpoint (without query string or credentials) and TLS mode.
     */
    private function showSettings(string $scheme, string $host, int $port, string $path, array $config): void
    {
        $this->info('Settings');
        $this->line("  Endpoint: {$scheme}://{$host}:{$port}{$path}");
        $this->line("  Timeout:  {$config['timeout']}s (BALANCE_API_TIMEOUT)");

        $verify = FetchAccountBalanceJob::balanceApi()->getOptions();

        $tls = match (true) {
            $verify['verify'] === false => '<fg=red>certificate checks OFF</> (BALANCE_API_VERIFY_SSL=false)',
            is_string($verify['verify']) => "trust CA file {$verify['verify']}" . (is_file($verify['verify']) ? '' : ' <fg=red>(file not found)</>'),
            default => 'default CA store',
        };

        if (isset($verify['curl'])) {
            $tls .= ' + operating system store (BALANCE_API_USE_SYSTEM_CA)';
        }

        $this->line("  TLS:      {$tls}");
        $this->newLine();
    }

    /**
     * Read the server's certificate chain without trusting it, print each
     * certificate and whether it covers the host, and optionally save it.
     */
    private function showCertificateChain(string $host, int $port, int $timeout): void
    {
        $this->info('Certificate chain presented by the server');

        $context = stream_context_create(['ssl' => [
            'capture_peer_cert_chain' => true,
            'verify_peer' => false,
            'verify_peer_name' => false,
            'SNI_enabled' => true,
            'peer_name' => $host,
        ]]);

        $socket = @stream_socket_client("ssl://{$host}:{$port}", $errno, $error, max($timeout, 1), STREAM_CLIENT_CONNECT, $context);

        if (! $socket) {
            $this->warn("  Could not connect to {$host}:{$port}: {$error}");
            $this->line('  The server is unreachable from this machine (network, firewall or VPN), or too slow to answer.');
            $this->newLine();

            return;
        }

        $chain = stream_context_get_params($socket)['options']['ssl']['peer_certificate_chain'] ?? [];
        fclose($socket);

        $pem = '';

        foreach ($chain as $index => $certificate) {
            $info = openssl_x509_parse($certificate);
            openssl_x509_export($certificate, $exported);
            $pem .= $exported;

            $san = $info['extensions']['subjectAltName'] ?? '';
            $selfSigned = $info['subject'] == $info['issuer'];

            $this->line("  [{$index}] {$info['name']}");
            $this->line('      Issuer:  ' . $this->distinguishedName($info['issuer']) . ($selfSigned ? ' <fg=yellow>(self-signed root)</>' : ''));
            $this->line('      Valid:   ' . date('Y-m-d', $info['validFrom_time_t']) . ' to ' . date('Y-m-d', $info['validTo_time_t'])
                . ($info['validTo_time_t'] < time() ? ' <fg=red>(expired)</>' : ''));
            $this->line('      SHA-256: ' . strtoupper(implode(':', str_split(openssl_x509_fingerprint($certificate, 'sha256'), 2))));

            if ($index === 0) {
                $this->line('      Names:   ' . ($san ?: '(none)'));
                $this->line('      Covers ' . $host . ': ' . ($this->coversHost($san, $info['subject']['CN'] ?? null, $host)
                    ? '<fg=green>yes</>'
                    : '<fg=red>no, expect "certificate subject name does not match" errors</>'));
            }
        }

        if ($path = $this->option('save-chain')) {
            if (@file_put_contents($path, $pem) === false) {
                $this->error("  Could not write {$path}");
            } else {
                $this->line("  Saved " . count($chain) . " certificate(s) to <fg=green>{$path}</>.");
                $this->line('  Confirm the root fingerprint with the API owner, then set BALANCE_API_CA_BUNDLE to this path.');
            }
        }

        $this->newLine();
    }

    /**
     * Make one lookup exactly as FetchAccountBalanceJob does and explain the result.
     */
    private function testLookup(string $url, int $timeout): int
    {
        $account = $this->argument('account')
            ?? BalanceSyncItem::where('status', 'pending')->latest('id')->value('account_number')
            ?? CustomerAccount::value('account_number');

        $this->info('Test lookup' . ($account ? " for account {$account}" : ''));

        $started = microtime(true);

        try {
            $response = FetchAccountBalanceJob::balanceApi()->get($url, ['query' => $account]);
        } catch (Throwable $e) {
            $elapsed = round(microtime(true) - $started, 1);
            $this->error("  Failed after {$elapsed}s: " . trim(strtok($e->getMessage(), '(')));
            $this->line('  ' . $this->explain($e->getMessage(), $timeout));

            return self::FAILURE;
        }

        $elapsed = round(microtime(true) - $started, 1);
        $body = $response->json();

        if ($response->successful() && $response->json('balance') !== null) {
            $this->line("  <fg=green>OK</> in {$elapsed}s: balance {$response->json('balance')}");

            return self::SUCCESS;
        }

        if ($response->successful() && FetchAccountBalanceJob::isAccountNotFound($body)) {
            $this->line("  <fg=green>OK</> in {$elapsed}s: the API answered \"account not found\", so the connection works.");

            return self::SUCCESS;
        }

        $this->error("  HTTP {$response->status()} in {$elapsed}s with an unexpected body:");
        $this->line('  ' . substr($response->body(), 0, 300));

        return self::FAILURE;
    }

    /**
     * Plain-language cause and fix for common cURL errors.
     */
    private function explain(string $message, int $timeout): string
    {
        return match (true) {
            str_contains($message, 'cURL error 28') => "Timed out: the API did not answer within {$timeout}s. If the certificate section above loaded, "
                . 'the server is reachable but slow: raise BALANCE_API_TIMEOUT (e.g. 20). If it did not, check the network path or VPN from this machine.',
            str_contains($message, 'cURL error 60') => 'The server certificate is not trusted. Set BALANCE_API_USE_SYSTEM_CA=true if the CA is installed in the '
                . 'system store, or save the chain with --save-chain=<file> and set BALANCE_API_CA_BUNDLE to it.',
            str_contains($message, 'cURL error 51') || str_contains($message, 'subject name') => 'The certificate is trusted but is not issued for this '
                . 'host name or IP. The certificate must list the host in BALANCE_API_URL, or use a host name it does list.',
            str_contains($message, 'cURL error 7') => 'Connection refused or host unreachable: check the host, port and firewall.',
            str_contains($message, 'cURL error 6') => 'The host name in BALANCE_API_URL could not be resolved (DNS).',
            default => 'See https://curl.se/libcurl/c/libcurl-errors.html for the error code.',
        };
    }

    /**
     * Whether the certificate's names cover $host, including IP SANs and
     * wildcard DNS names.
     */
    private function coversHost(string $san, ?string $commonName, string $host): bool
    {
        $names = array_map('trim', explode(',', $san));
        $isIp = filter_var($host, FILTER_VALIDATE_IP) !== false;

        foreach ($names as $name) {
            if ($isIp && strcasecmp($name, "IP Address:{$host}") === 0) {
                return true;
            }

            if (! $isIp && str_starts_with($name, 'DNS:') && fnmatch(strtolower(substr($name, 4)), strtolower($host))) {
                return true;
            }
        }

        // Clients ignore the common name when SANs exist; it only counts without them.
        return $san === '' && $commonName !== null && strcasecmp($commonName, $host) === 0;
    }

    /**
     * @param  array<string, string|array<string>>  $dn
     */
    private function distinguishedName(array $dn): string
    {
        return implode(', ', array_map(
            fn ($key, $value) => $key . '=' . (is_array($value) ? implode('/', $value) : $value),
            array_keys($dn),
            $dn,
        ));
    }
}

// TODO: None
