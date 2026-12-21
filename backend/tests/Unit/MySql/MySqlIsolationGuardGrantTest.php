<?php

namespace Tests\Unit\MySql;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\MySql\MySqlIsolationGuard;

/**
 * SHOW GRANTS parsing in the MySQL isolation guard (M-10, research R16), without a MySQL connection.
 *
 * Regression: the previous patterns ended in `\*\b`, and a word boundary never follows `*` before a space, so
 * every canonical MySQL 8.4 grant line was refused as an "unexpected GRANT statement shape".
 */
class MySqlIsolationGuardGrantTest extends TestCase
{
    private const USER = 'brightpath_test@localhost';

    private const USAGE = 'GRANT USAGE ON *.* TO `brightpath_test`@`localhost`';

    /**
     * @return array<string, array{list<string>, string}>
     */
    public static function acceptedGrants(): array
    {
        return [
            'all privileges on the test database' => [[
                self::USAGE,
                'GRANT ALL PRIVILEGES ON `brightpath\_test`.* TO `brightpath_test`@`localhost`',
            ], self::USER],
            'an explicit privilege list' => [[
                self::USAGE,
                'GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, REFERENCES, INDEX, ALTER, CREATE TEMPORARY TABLES, '.
                'LOCK TABLES, EXECUTE, CREATE VIEW, SHOW VIEW, CREATE ROUTINE, ALTER ROUTINE, EVENT, TRIGGER '.
                'ON `brightpath\_test`.* TO `brightpath_test`@`localhost`',
            ], self::USER],
            'usage listed after the database grant' => [[
                'GRANT ALL PRIVILEGES ON `brightpath\_test`.* TO `brightpath_test`@`localhost`',
                self::USAGE,
            ], self::USER],
            'a 127.0.0.1 host' => [[
                'GRANT USAGE ON *.* TO `brightpath_test`@`127.0.0.1`',
                'GRANT SELECT, INSERT ON `brightpath\_test`.* TO `brightpath_test`@`127.0.0.1`',
            ], 'brightpath_test@127.0.0.1'],
            'a wildcard host' => [[
                'GRANT USAGE ON *.* TO `brightpath_test`@`%`',
                'GRANT ALL PRIVILEGES ON `brightpath\_test`.* TO `brightpath_test`@`%`',
            ], 'brightpath_test@%'],
        ];
    }

    /**
     * @param  list<string>  $grants
     */
    #[DataProvider('acceptedGrants')]
    public function test_the_allowed_grant_set_is_accepted(array $grants, string $currentUser): void
    {
        $this->assertNull(MySqlIsolationGuard::grantViolation($grants, $currentUser, partialRevokesOff: true));
    }

    /**
     * @return array<string, array{list<string>, string}>
     */
    public static function refusedGrants(): array
    {
        $db = static fn (string $grant): array => [self::USAGE, $grant];

        return [
            'a global privilege' => [[
                'GRANT SELECT ON *.* TO `brightpath_test`@`localhost`',
                'GRANT ALL PRIVILEGES ON `brightpath\_test`.* TO `brightpath_test`@`localhost`',
            ], 'global privileges beyond USAGE'],
            'usage combined with another global privilege' => [[
                'GRANT USAGE, PROCESS ON *.* TO `brightpath_test`@`localhost`',
                'GRANT ALL PRIVILEGES ON `brightpath\_test`.* TO `brightpath_test`@`localhost`',
            ], 'global privileges beyond USAGE'],
            'all privileges globally' => [[
                'GRANT ALL PRIVILEGES ON *.* TO `brightpath_test`@`localhost`',
            ], 'global privileges beyond USAGE'],
            'dynamic global privileges' => [[
                self::USAGE,
                'GRANT APPLICATION_PASSWORD_ADMIN,SYSTEM_USER ON *.* TO `brightpath_test`@`localhost`',
                'GRANT ALL PRIVILEGES ON `brightpath\_test`.* TO `brightpath_test`@`localhost`',
            ], 'unexpected GRANT statement shape'],
            'the development database' => [
                $db('GRANT SELECT ON `brightpath_dev`.* TO `brightpath_test`@`localhost`'),
                'database other than brightpath_test',
            ],
            'the production-named database' => [
                $db('GRANT SELECT ON `brightpath`.* TO `brightpath_test`@`localhost`'),
                'database other than brightpath_test',
            ],
            'a database wildcard pattern' => [
                $db('GRANT ALL PRIVILEGES ON `brightpath%`.* TO `brightpath_test`@`localhost`'),
                'database other than brightpath_test',
            ],
            'a lookalike database name' => [
                $db('GRANT ALL PRIVILEGES ON `brightpath_test2`.* TO `brightpath_test`@`localhost`'),
                'database other than brightpath_test',
            ],
            'the unescaped name, whose underscore is a wildcard' => [
                $db('GRANT ALL PRIVILEGES ON `brightpath_test`.* TO `brightpath_test`@`localhost`'),
                'unescaped underscore',
            ],
            'the unescaped name beside the escaped one' => [[
                self::USAGE,
                'GRANT ALL PRIVILEGES ON `brightpath\_test`.* TO `brightpath_test`@`localhost`',
                'GRANT SELECT ON `brightpath_test`.* TO `brightpath_test`@`localhost`',
            ], 'unescaped underscore'],
            'an escaped name with a percent wildcard' => [
                $db('GRANT ALL PRIVILEGES ON `brightpath\_test%`.* TO `brightpath_test`@`localhost`'),
                'database other than brightpath_test',
            ],
            'a percent wildcard in place of the underscore' => [
                $db('GRANT ALL PRIVILEGES ON `brightpath%test`.* TO `brightpath_test`@`localhost`'),
                'database other than brightpath_test',
            ],
            'a double-escaped name' => [
                $db('GRANT ALL PRIVILEGES ON `brightpath\\\\_test`.* TO `brightpath_test`@`localhost`'),
                'database other than brightpath_test',
            ],
            'with grant option on the test database' => [
                $db('GRANT ALL PRIVILEGES ON `brightpath\_test`.* TO `brightpath_test`@`localhost` WITH GRANT OPTION'),
                'unexpected GRANT statement shape',
            ],
            'with grant option on usage' => [[
                'GRANT USAGE ON *.* TO `brightpath_test`@`localhost` WITH GRANT OPTION',
                'GRANT ALL PRIVILEGES ON `brightpath\_test`.* TO `brightpath_test`@`localhost`',
            ], 'unexpected GRANT statement shape'],
            'a privilege outside the database-level set' => [
                $db('GRANT SELECT, FILE ON `brightpath\_test`.* TO `brightpath_test`@`localhost`'),
                'outside the allowed database-level set',
            ],
            'grant option inside the privilege list' => [
                $db('GRANT SELECT, GRANT OPTION ON `brightpath\_test`.* TO `brightpath_test`@`localhost`'),
                'outside the allowed database-level set',
            ],
            'a table-level grant' => [
                $db('GRANT SELECT ON `brightpath_test`.`users` TO `brightpath_test`@`localhost`'),
                'unexpected GRANT statement shape',
            ],
            'a column-level grant' => [
                $db('GRANT SELECT (`email`) ON `brightpath_test`.`users` TO `brightpath_test`@`localhost`'),
                'unexpected GRANT statement shape',
            ],
            'a role grant' => [
                $db('GRANT `dba_role`@`%` TO `brightpath_test`@`localhost`'),
                'unexpected GRANT statement shape',
            ],
            'a proxy grant' => [
                $db("GRANT PROXY ON ''@'' TO 'brightpath_test'@'localhost'"),
                'unexpected GRANT statement shape',
            ],
            'a partial revoke line' => [
                $db('REVOKE SELECT ON `mysql`.* FROM `brightpath_test`@`localhost`'),
                'unexpected GRANT statement shape',
            ],
            'another grantee' => [
                $db('GRANT ALL PRIVILEGES ON `brightpath\_test`.* TO `root`@`localhost`'),
                'grantee is not the connected account',
            ],
            'another grantee host' => [
                $db('GRANT ALL PRIVILEGES ON `brightpath\_test`.* TO `brightpath_test`@`%`'),
                'grantee is not the connected account',
            ],
            'lowercase or non-canonical output' => [
                $db('grant all privileges on `brightpath_test`.* to `brightpath_test`@`localhost`'),
                'unexpected GRANT statement shape',
            ],
            'a second statement on the same line' => [
                $db("GRANT SELECT ON `brightpath\_test`.* TO `brightpath_test`@`localhost`\nGRANT SELECT ON *.* TO `brightpath_test`@`localhost`"),
                'unexpected GRANT statement shape',
            ],
            'a trailing newline' => [
                $db("GRANT SELECT ON `brightpath\_test`.* TO `brightpath_test`@`localhost`\n"),
                'unexpected GRANT statement shape',
            ],
            'usage only, with no test database grant' => [[self::USAGE], 'no grant on brightpath_test'],
            'no grants at all' => [[], 'no grant on brightpath_test'],
        ];
    }

    /**
     * @param  list<string>  $grants
     */
    #[DataProvider('refusedGrants')]
    public function test_anything_outside_the_allowed_grant_set_is_refused(array $grants, string $reason): void
    {
        $violation = MySqlIsolationGuard::grantViolation($grants, self::USER, partialRevokesOff: true);

        $this->assertNotNull($violation);
        $this->assertStringContainsString($reason, $violation);
    }

    public function test_an_escaped_grant_is_refused_unless_partial_revokes_is_off(): void
    {
        $grants = [self::USAGE, 'GRANT ALL PRIVILEGES ON `brightpath\_test`.* TO `brightpath_test`@`localhost`'];

        $violation = MySqlIsolationGuard::grantViolation($grants, self::USER, partialRevokesOff: false);

        $this->assertNotNull($violation);
        $this->assertStringContainsString('partial_revokes is not OFF', $violation);
        $this->assertNull(MySqlIsolationGuard::grantViolation($grants, self::USER, partialRevokesOff: true));
    }

    public function test_a_malformed_current_user_is_refused(): void
    {
        $this->assertNotNull(MySqlIsolationGuard::grantViolation([self::USAGE], 'brightpath_test', partialRevokesOff: true));
    }

    public function test_the_violation_never_repeats_the_grant_text(): void
    {
        $grant = 'GRANT SELECT ON `secret_marker_db`.* TO `brightpath_test`@`localhost`';

        $violation = (string) MySqlIsolationGuard::grantViolation([self::USAGE, $grant], self::USER, partialRevokesOff: true);

        $this->assertStringContainsString('grant line 2:', $violation);
        $this->assertStringNotContainsString('secret_marker_db', $violation);
        $this->assertStringNotContainsString('localhost', $violation);
    }
}
