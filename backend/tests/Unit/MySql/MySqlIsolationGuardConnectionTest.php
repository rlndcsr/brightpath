<?php

namespace Tests\Unit\MySql;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\MySql\MySqlIsolationGuard;

/**
 * Regression (2026-12-30), without a MySQL connection: the guard's environment check and its comparison of Laravel's
 * effective default connection with the verified PDO connection (MySqlIsolationGuard checks 2 and 7).
 */
class MySqlIsolationGuardConnectionTest extends TestCase
{
    public function test_only_the_exact_testing_environment_is_accepted(): void
    {
        $this->assertNull(MySqlIsolationGuard::environmentViolation('testing'));

        foreach (['local', 'production', 'staging', 'Testing', 'testing ', '', null, ['testing']] as $environment) {
            $this->assertNotNull(MySqlIsolationGuard::environmentViolation($environment), var_export($environment, true));
        }
    }

    private const VERIFIED = ['db' => 'brightpath_test', 'usr' => 'brightpath_test@localhost', 'uuid' => '3e11fa47-71ca-11e1-9e33-c80aa9429562'];

    /** @return array<string, mixed> */
    private static function effective(array $override = []): array
    {
        return array_merge(['name' => 'mysql', 'driver' => 'mysql'] + self::VERIFIED, $override);
    }

    public function test_the_same_server_database_and_account_are_accepted(): void
    {
        $this->assertNull(MySqlIsolationGuard::connectionIdentityViolation(self::VERIFIED, self::effective()));
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function mismatches(): array
    {
        return [
            'another MySQL server' => [['uuid' => '00000000-0000-0000-0000-000000000000'], 'another MySQL server'],
            'no server identity' => [['uuid' => ''], 'another MySQL server'],
            'the development database' => [['db' => 'brightpath_dev'], 'not on brightpath_test'],
            'no database selected' => [['db' => ''], 'not on brightpath_test'],
            'another account' => [['usr' => 'root@localhost'], 'another account'],
            'another connection name' => [['name' => 'sqlite'], 'not the mysql connection'],
            'another driver' => [['driver' => 'mariadb'], 'not the mysql connection'],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('mismatches')]
    public function test_any_difference_from_the_verified_connection_is_refused(array $override, string $reason): void
    {
        $violation = MySqlIsolationGuard::connectionIdentityViolation(self::VERIFIED, self::effective($override));

        $this->assertNotNull($violation);
        $this->assertStringContainsString($reason, (string) $violation);
    }

    public function test_an_unverified_connection_is_never_accepted(): void
    {
        foreach ([['uuid' => ''], ['usr' => ''], ['db' => 'brightpath_dev']] as $broken) {
            $verified = array_merge(self::VERIFIED, $broken);
            $this->assertNotNull(MySqlIsolationGuard::connectionIdentityViolation($verified, self::effective($broken)));
        }
    }
}
