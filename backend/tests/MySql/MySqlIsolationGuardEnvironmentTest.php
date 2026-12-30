<?php

namespace Tests\MySql;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\MySql\Support\WorkerHarness;

/**
 * Regression (2026-12-30): a variable exported in the terminal wins over phpunit.mysql.xml (<env force> never changes
 * $_SERVER, which Laravel's env() reads first). The guard must therefore judge the EFFECTIVE configuration of a process
 * booted with such a variable, and refuse an environment other than "testing", a database URL or a socket before any
 * connection is opened.
 *
 * Each case boots a separate process (guard-probe.php) with the forced test environment plus the exported variable.
 * Only fictional values are used: the URL and socket point to an unroutable documentation address (192.0.2.10,
 * TEST-NET-1) and a database that does not exist; the guard refuses them before connecting. Only the "SAFE" cases
 * connect, and only to brightpath_test.
 */
class MySqlIsolationGuardEnvironmentTest extends MySqlTestCase
{
    private const FICTIONAL_URL = 'mysql://probe_user:fictional-secret@192.0.2.10:3306/brightpath_probe';

    /** @return array<string, array{array<string, string>, string}> */
    public static function refusedEnvironments(): array
    {
        return [
            'APP_ENV local (as browser-test-backend.ps1 exports)' => [['APP_ENV' => 'local'], "environment is 'local'"],
            'APP_ENV production' => [['APP_ENV' => 'production'], "environment is 'production'"],
            'APP_ENV staging' => [['APP_ENV' => 'staging'], "environment is 'staging'"],
            'APP_ENV Testing (case differs)' => [['APP_ENV' => 'Testing'], "environment is 'Testing'"],
            'DB_URL to another server and database' => [['DB_URL' => self::FICTIONAL_URL], "'database.connections.mysql.url' is set"],
            'DB_URL repeating the expected values' => [
                ['DB_URL' => 'mysql://brightpath_test@127.0.0.1:3306/brightpath_test'], "'database.connections.mysql.url' is set",
            ],
            'DB_SOCKET (named pipe)' => [['DB_SOCKET' => '\\\\.\\pipe\\brightpath_probe'], "'database.connections.mysql.unix_socket' is set"],
        ];
    }

    /**
     * @param  array<string, string>  $exported
     */
    #[DataProvider('refusedEnvironments')]
    public function test_an_exported_variable_that_changes_the_effective_configuration_is_refused(array $exported, string $reason): void
    {
        $started = microtime(true);
        $line = $this->probe($exported);

        $this->assertStringStartsWith('REFUSED:', $line);
        $this->assertStringContainsString($reason, $line);
        // Refused from the configuration, before any connection: no network timeout towards 192.0.2.10.
        $this->assertLessThan(20.0, microtime(true) - $started);
        foreach (['fictional-secret', 'probe_user', '192.0.2.10', 'brightpath_probe'] as $value) {
            $this->assertStringNotContainsString($value, $line, 'The refusal never shows the URL or socket.');
        }
    }

    /**
     * The guard judges effective values, not the presence of a variable: Laravel reads the launcher's literal "null"
     * as no URL, and the forced test environment itself passes (and connects only to brightpath_test).
     */
    public function test_values_that_leave_the_effective_configuration_unchanged_are_accepted(): void
    {
        $this->assertSame('SAFE', $this->probe([]));
        $this->assertSame('SAFE', $this->probe(['DB_URL' => 'null', 'DB_SOCKET' => WorkerHarness::EMPTY_VALUE]));
    }

    /**
     * @param  array<string, string>  $exported
     */
    private function probe(array $exported): string
    {
        $script = realpath(__DIR__.'/Support/guard-probe.php');
        $this->assertNotFalse($script);
        $env = array_merge(WorkerHarness::childEnvironment(), $exported);

        $dir = storage_path('framework/testing/guard-probe');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $err = $dir.DIRECTORY_SEPARATOR.bin2hex(random_bytes(6)).'.err';
        $proc = proc_open([PHP_BINARY, $script], [1 => ['pipe', 'w'], 2 => ['file', $err, 'w']], $pipes, dirname($script), $env);
        $this->assertIsResource($proc, 'The probe process must start.');
        $out = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $exit = proc_close($proc);
        $stderr = is_file($err) ? (string) file_get_contents($err) : '';
        @unlink($err);

        $this->assertSame(0, $exit, 'The probe must finish normally: '.substr($stderr, 0, 500));

        return trim($out);
    }
}
