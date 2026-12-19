<?php

namespace Tests\Unit\MySql;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\MySql\MySqlIsolationGuard;

/**
 * The forced configuration check of the MySQL isolation guard (M8), without a MySQL connection: the default
 * connection must be exactly "mysql" with the mysql driver, and host, port, database and username must be exact.
 */
class MySqlIsolationGuardConfigTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function exact(): array
    {
        return [
            'database.default' => 'mysql',
            'database.connections.mysql.driver' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => '3306',
            'database.connections.mysql.database' => 'brightpath_test',
            'database.connections.mysql.username' => 'brightpath_test',
        ];
    }

    public function test_the_exact_forced_configuration_is_accepted(): void
    {
        $this->assertNull(MySqlIsolationGuard::configViolation(self::exact()));
    }

    public function test_an_integer_port_is_accepted(): void
    {
        $this->assertNull(MySqlIsolationGuard::configViolation(
            array_merge(self::exact(), ['database.connections.mysql.port' => 3306]),
        ));
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function violations(): array
    {
        return [
            'default connection sqlite' => ['database.default', 'sqlite'],
            'default connection mariadb' => ['database.default', 'mariadb'],
            'default connection upper-case' => ['database.default', 'MySQL'],
            'default connection missing' => ['database.default', null],
            'mysql connection with another driver' => ['database.connections.mysql.driver', 'mariadb'],
            'driver missing' => ['database.connections.mysql.driver', null],
            'development database' => ['database.connections.mysql.database', 'brightpath_dev'],
            'differently cased database' => ['database.connections.mysql.database', 'BrightPath_Test'],
            'another host' => ['database.connections.mysql.host', 'localhost'],
            'another port' => ['database.connections.mysql.port', '3307'],
            'root account' => ['database.connections.mysql.username', 'root'],
            'non-scalar value' => ['database.default', ['mysql']],
        ];
    }

    #[DataProvider('violations')]
    public function test_any_deviation_is_refused(string $key, mixed $value): void
    {
        $violation = MySqlIsolationGuard::configViolation(array_merge(self::exact(), [$key => $value]));

        $this->assertNotNull($violation);
        $this->assertStringContainsString($key, $violation);
    }

    public function test_a_missing_key_is_refused(): void
    {
        $config = self::exact();
        unset($config['database.default']);

        $this->assertNotNull(MySqlIsolationGuard::configViolation($config));
    }
}
