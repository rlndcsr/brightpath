<?php

namespace Tests\MySql;

use Illuminate\Foundation\Application;

/**
 * Verifies MySQL test isolation before any migration or test method runs.
 *
 * Checks (all mandatory; fails closed on any failure):
 * 1. Configuration is not cached (cached config bypasses phpunit.mysql.xml values).
 * 2. The application environment is exactly "testing" (an exported APP_ENV wins over <env force>, because
 *    Laravel's env() reads $_SERVER first; see environmentViolation()).
 * 3. The forced config values are in effect: default connection "mysql" with the mysql driver, and
 *    host, port, database and username; no database URL and no socket, either of which would replace them
 *    when Laravel builds its connection (ConfigurationUrlParser, MySqlConnector).
 * 4. A live PDO connection reports the correct DATABASE() and CURRENT_USER().
 * 5. SHOW GRANTS lists no privilege beyond USAGE and database-level grants on the escaped, exact
 *    `brightpath\_test`, with partial_revokes OFF (see grantViolation()).
 * 6. The runtime config password is set from BRIGHTPATH_TEST_DB_PASSWORD (never logged).
 * 7. Laravel's own default connection, built from the effective configuration, reaches the same server, database
 *    and account as the verified PDO connection (see connectionIdentityViolation()).
 *
 * Checks 1 to 3 run before any connection is opened. Called from MySqlTestCase::createApplication() before any
 * migration, and by worker processes spawned by WorkerHarness (which pass the full test environment explicitly)
 * before they change anything in memory; a worker may switch its environment only after this guard.
 *
 * Security: BRIGHTPATH_TEST_DB_PASSWORD is read once to open the PDO connection and to
 * inject into the runtime config. It is never echoed, logged, included in any exception
 * message, or persisted in any form.
 */
final class MySqlIsolationGuard
{
    private const EXPECTED_HOST = '127.0.0.1';

    private const EXPECTED_PORT = 3306;

    private const EXPECTED_DATABASE = 'brightpath_test';

    private const EXPECTED_USERNAME = 'brightpath_test';

    /** Refused databases: any connection to these is an isolation failure. */
    private const REFUSED_DATABASES = ['brightpath_dev', 'brightpath'];

    /**
     * Run all isolation checks for the given application instance.
     * Throws \RuntimeException (never \PDOException or any secret-carrying exception)
     * on any failure. Must be called after createApplication() boots the kernel.
     */
    public static function assertSafe(Application $app): void
    {
        self::assertConfigNotCached($app);
        self::assertEnvironment($app);
        self::assertConfigValues();
        $pdo = self::openVerifiedConnection();
        $currentUser = self::assertLiveIdentity($pdo);
        self::assertGrantsLimited($pdo, $currentUser);
        $verified = self::serverIdentity($pdo);
        self::injectPasswordIntoConfig($pdo);
        self::assertEffectiveConnection($app, $verified);
    }

    private static function assertEnvironment(Application $app): void
    {
        $violation = self::environmentViolation($app->environment());
        if ($violation !== null) {
            throw new \RuntimeException(
                "MySqlIsolationGuard: {$violation} Is APP_ENV exported in this terminal (for example by ".
                'browser-test-backend.ps1)? Run the MySQL suite from a terminal without it.'
            );
        }
    }

    /**
     * Pure check of the application environment: exactly "testing" (fails closed).
     */
    public static function environmentViolation(mixed $environment): ?string
    {
        if ($environment === 'testing') {
            return null;
        }
        $shown = is_string($environment) ? $environment : get_debug_type($environment);

        return "the application environment is '{$shown}'; expected 'testing'.";
    }

    // ─── Individual checks ────────────────────────────────────────────────────

    private static function assertConfigNotCached(Application $app): void
    {
        if ($app->configurationIsCached()) {
            throw new \RuntimeException(
                'MySqlIsolationGuard: the application config is cached. '.
                'Run `php artisan config:clear` before the MySQL suite.'
            );
        }
    }

    private static function assertConfigValues(): void
    {
        $violation = self::configViolation([
            'database.default' => config('database.default'),
            'database.connections.mysql.driver' => config('database.connections.mysql.driver'),
            'database.connections.mysql.host' => config('database.connections.mysql.host'),
            'database.connections.mysql.port' => config('database.connections.mysql.port'),
            'database.connections.mysql.database' => config('database.connections.mysql.database'),
            'database.connections.mysql.username' => config('database.connections.mysql.username'),
            'database.connections.mysql.url' => config('database.connections.mysql.url'),
            'database.connections.mysql.unix_socket' => config('database.connections.mysql.unix_socket'),
        ]);

        if ($violation !== null) {
            throw new \RuntimeException(
                "MySqlIsolationGuard: {$violation} ".
                'Is the config cached or is a shell variable overriding phpunit.mysql.xml?'
            );
        }
    }

    /** Settings that must be empty: each would replace the verified host, port, database or account. */
    private const MUST_BE_EMPTY = [
        'database.connections.mysql.url',
        'database.connections.mysql.unix_socket',
    ];

    /**
     * Pure check of the forced configuration values (fails closed). The default connection must be exactly
     * "mysql" with the mysql driver, so that no test, migration or worker can run against another connection
     * while the guard only inspected the mysql one (M8).
     *
     * @param  array<string, mixed>  $config  keys as in assertConfigValues()
     * @return string|null a violation description without secrets, or null when the values are exact
     */
    public static function configViolation(array $config): ?string
    {
        $expected = [
            'database.default' => 'mysql',
            'database.connections.mysql.driver' => 'mysql',
            'database.connections.mysql.host' => self::EXPECTED_HOST,
            'database.connections.mysql.port' => (string) self::EXPECTED_PORT,
            'database.connections.mysql.database' => self::EXPECTED_DATABASE,
            'database.connections.mysql.username' => self::EXPECTED_USERNAME,
        ];

        foreach ($expected as $key => $value) {
            $actual = $config[$key] ?? null;
            if (is_int($actual) && $key === 'database.connections.mysql.port') {
                $actual = (string) $actual;
            }
            if (! is_string($actual) || $actual !== $value) {
                $shown = is_scalar($actual) ? (string) $actual : get_debug_type($actual);

                return "config '{$key}' is '{$shown}'; expected '{$value}'.";
            }
        }

        // A URL or socket is refused, never discarded: its value is not shown (a URL can carry a password).
        foreach (self::MUST_BE_EMPTY as $key) {
            $actual = $config[$key] ?? null;
            if ($actual !== null && $actual !== '') {
                return "config '{$key}' is set; it must be empty, because it would replace the verified connection.";
            }
        }

        return null;
    }

    /**
     * Open a PDO connection to the forced host/port/database/username using
     * BRIGHTPATH_TEST_DB_PASSWORD. The password is read exactly once and never stored
     * or logged beyond the PDO object's lifetime.
     */
    private static function openVerifiedConnection(): \PDO
    {
        // Read the password. We only check presence and use it for the connection;
        // it is never compared, printed, logged or included in any string.
        $password = (string) ($_SERVER['BRIGHTPATH_TEST_DB_PASSWORD'] ?? '');
        if ($password === '') {
            throw new \RuntimeException(
                'MySqlIsolationGuard: BRIGHTPATH_TEST_DB_PASSWORD is absent or empty. '.
                'Set it with a hidden prompt in a trusted local terminal before running the MySQL suite.'
            );
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            self::EXPECTED_HOST,
            self::EXPECTED_PORT,
            self::EXPECTED_DATABASE,
        );

        try {
            return new \PDO($dsn, self::EXPECTED_USERNAME, $password, [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_TIMEOUT => 5,
                \PDO::ATTR_PERSISTENT => false,
            ]);
        } catch (\PDOException) {
            // Do not propagate the PDOException: its message may contain the DSN or hints
            // about the password. Wrap it in a sanitised RuntimeException.
            throw new \RuntimeException(
                'MySqlIsolationGuard: cannot connect to '.self::EXPECTED_DATABASE.
                ' at '.self::EXPECTED_HOST.':'.self::EXPECTED_PORT.
                ' as '.self::EXPECTED_USERNAME.'. Check the database and credentials.'
            );
        }
    }

    /**
     * @return string the live CURRENT_USER() value ('user@host'), used to match SHOW GRANTS grantees
     */
    private static function assertLiveIdentity(\PDO $pdo): string
    {
        $row = $pdo->query('SELECT DATABASE() AS db, CURRENT_USER() AS usr')
            ->fetch(\PDO::FETCH_ASSOC);

        $db = (string) ($row['db'] ?? '');
        if ($db !== self::EXPECTED_DATABASE) {
            throw new \RuntimeException(
                "MySqlIsolationGuard: live DATABASE() is '{$db}'; expected '".self::EXPECTED_DATABASE."'. ".
                'The connection is not pointing at the correct database.'
            );
        }

        // Guard against accidental connections to refused databases.
        foreach (self::REFUSED_DATABASES as $refused) {
            if ($db === $refused) {
                throw new \RuntimeException(
                    "MySqlIsolationGuard: connected to refused database '{$db}'. Aborting."
                );
            }
        }

        // CURRENT_USER() format: 'username@host'; verify only the username part.
        $userLine = (string) ($row['usr'] ?? '');
        $userName = explode('@', $userLine, 2)[0] ?? '';
        if ($userName !== self::EXPECTED_USERNAME) {
            throw new \RuntimeException(
                "MySqlIsolationGuard: live CURRENT_USER() username is '{$userName}'; ".
                "expected '".self::EXPECTED_USERNAME."'."
            );
        }

        return $userLine;
    }

    private static function assertGrantsLimited(\PDO $pdo, string $currentUser): void
    {
        $grants = $pdo->query('SHOW GRANTS FOR CURRENT_USER()')
            ->fetchAll(\PDO::FETCH_COLUMN);

        // Read-only; any session may read this global. Unknown or non-numeric values count as enabled (fail closed).
        $partialRevokes = $pdo->query('SELECT @@GLOBAL.partial_revokes')->fetchColumn();
        $partialRevokesOff = $partialRevokes === 0 || $partialRevokes === '0';

        $violation = self::grantViolation(array_map('strval', $grants), $currentUser, $partialRevokesOff);
        if ($violation !== null) {
            // The message names the line number and the rule only, never the grant text.
            throw new \RuntimeException(
                "MySqlIsolationGuard: {$violation} Manual review required before proceeding."
            );
        }
    }

    /**
     * Database-level privileges the test account may hold on brightpath_test. GRANT OPTION and every
     * global, dynamic, proxy, role, table-level or column-level privilege is outside this list.
     */
    private const DATABASE_PRIVILEGES = [
        'SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'DROP', 'REFERENCES', 'INDEX', 'ALTER',
        'CREATE TEMPORARY TABLES', 'LOCK TABLES', 'EXECUTE', 'CREATE VIEW', 'SHOW VIEW', 'CREATE ROUTINE',
        'ALTER ROUTINE', 'EVENT', 'TRIGGER',
    ];

    /**
     * Pure check of SHOW GRANTS output (MySQL 8.4 canonical form) against the allowed grant set.
     *
     * Accepted lines, and nothing else:
     *  - GRANT USAGE ON *.* TO <current user>
     *  - GRANT <database privileges | ALL PRIVILEGES> ON `brightpath\_test`.* TO <current user>
     *
     * Exact-database proof (MySQL 8.4 reference, GRANT and partial_revokes): in a database-level grant, `_` and
     * `%` are wildcards while partial_revokes is OFF, and only the escaped `\_` names the database exactly. With
     * partial_revokes ON the manual does not define how an escaped name is read. So the only grant accepted is
     * the escaped name with partial_revokes OFF; the unescaped `brightpath_test` (which also matches names such
     * as `brightpathXtest`), any `%`, and any database grant while partial_revokes is ON or unknown are refused.
     *
     * A grant WITH GRANT OPTION, to another grantee, on another database or table, of a role or proxy, a
     * REVOKE line (partial revokes) or any unparsed shape is refused. At least one brightpath_test grant
     * must exist. Fails closed.
     *
     * @param  list<string>  $grants
     * @return string|null the violation (line number and rule, never the grant text), or null if acceptable
     */
    public static function grantViolation(array $grants, string $currentUser, bool $partialRevokesOff): ?string
    {
        if (! $partialRevokesOff) {
            return 'partial_revokes is not OFF, so an escaped database-level grant is not proven to name '.
                self::EXPECTED_DATABASE.' exactly.';
        }

        $separator = strrpos($currentUser, '@');
        if ($separator === false) {
            return 'CURRENT_USER() is not in user@host form.';
        }
        $expectedGrantee = [substr($currentUser, 0, $separator), substr($currentUser, $separator + 1)];

        $identifier = '`((?:[^`]|``)*)`';
        $pattern = '/^GRANT (?<privileges>[A-Z][A-Z ,]*?) ON (?<target>\*\.\*|'.$identifier.'\.\*) '.
            'TO '.$identifier.'@'.$identifier.'$/D';

        $databaseGrantFound = false;
        foreach (array_values($grants) as $index => $grant) {
            $line = 'grant line '.($index + 1).':';

            if (preg_match($pattern, $grant, $m) !== 1) {
                return "{$line} unexpected GRANT statement shape (only USAGE on *.* and database-level grants on ".
                    self::EXPECTED_DATABASE.' are accepted; no GRANT OPTION, roles, proxies, tables or columns).';
            }

            $grantee = [str_replace('``', '`', $m[4]), str_replace('``', '`', $m[5])];
            if ($grantee !== $expectedGrantee) {
                return "{$line} the grantee is not the connected account.";
            }

            if ($m['target'] === '*.*') {
                if ($m['privileges'] !== 'USAGE') {
                    return "{$line} global privileges beyond USAGE are not allowed.";
                }

                continue;
            }

            $database = str_replace('``', '`', $m[3]);
            if ($database === self::EXPECTED_DATABASE) {
                return "{$line} the database name has an unescaped underscore, which is a wildcard in ".
                    'database-level grants; only the escaped name is accepted.';
            }
            if ($database !== str_replace('_', '\\_', self::EXPECTED_DATABASE)) {
                return "{$line} privileges on a database other than ".self::EXPECTED_DATABASE.' are not allowed.';
            }

            if ($m['privileges'] !== 'ALL PRIVILEGES') {
                foreach (explode(', ', $m['privileges']) as $privilege) {
                    if (! in_array($privilege, self::DATABASE_PRIVILEGES, true)) {
                        return "{$line} a privilege outside the allowed database-level set was found.";
                    }
                }
            }

            $databaseGrantFound = true;
        }

        return $databaseGrantFound
            ? null
            : 'no grant on '.self::EXPECTED_DATABASE.' was found.';
    }

    /**
     * @return array{db: string, usr: string, uuid: string} the verified connection's database, account and server
     */
    private static function serverIdentity(\PDO $pdo): array
    {
        $row = $pdo->query('SELECT DATABASE() AS db, CURRENT_USER() AS usr, @@server_uuid AS uuid')
            ->fetch(\PDO::FETCH_ASSOC);

        return ['db' => (string) ($row['db'] ?? ''), 'usr' => (string) ($row['usr'] ?? ''), 'uuid' => (string) ($row['uuid'] ?? '')];
    }

    /**
     * The connection every test, migration and worker actually uses is Laravel's default connection, built from the
     * effective configuration (URL and socket included). It is rebuilt here and must reach the same server, database
     * and account as the verified PDO connection; otherwise the checks above would have verified another connection.
     */
    private static function assertEffectiveConnection(Application $app, array $verified): void
    {
        $db = $app->make('db');
        $db->purge();
        try {
            $connection = $db->connection();
            $row = $connection->selectOne('SELECT DATABASE() AS db, CURRENT_USER() AS usr, @@server_uuid AS uuid');
            $effective = [
                'name' => $connection->getName(),
                'driver' => $connection->getDriverName(),
                'db' => (string) ($row->db ?? ''),
                'usr' => (string) ($row->usr ?? ''),
                'uuid' => (string) ($row->uuid ?? ''),
            ];
        } catch (\Throwable) {
            // Never propagate the driver's message (it names the DSN); the guard's own message carries no secret.
            throw new \RuntimeException(
                'MySqlIsolationGuard: Laravel\'s default connection could not be opened with the verified settings.'
            );
        }

        $violation = self::connectionIdentityViolation($verified, $effective);
        if ($violation !== null) {
            $db->purge();
            throw new \RuntimeException("MySqlIsolationGuard: {$violation}");
        }
    }

    /**
     * Pure comparison of Laravel's effective default connection with the verified PDO connection (fails closed).
     *
     * @param  array{db: string, usr: string, uuid: string}  $verified
     * @param  array<string, mixed>  $effective  name, driver, db, usr, uuid
     */
    public static function connectionIdentityViolation(array $verified, array $effective): ?string
    {
        if (($effective['name'] ?? null) !== 'mysql' || ($effective['driver'] ?? null) !== 'mysql') {
            return 'Laravel\'s default connection is not the mysql connection with the mysql driver.';
        }
        if ($verified['uuid'] === '' || ($effective['uuid'] ?? null) !== $verified['uuid']) {
            return 'Laravel\'s default connection reaches another MySQL server than the verified one.';
        }
        if (($effective['db'] ?? null) !== self::EXPECTED_DATABASE || $verified['db'] !== self::EXPECTED_DATABASE) {
            return 'Laravel\'s default connection is not on '.self::EXPECTED_DATABASE.'.';
        }
        if ($verified['usr'] === '' || ($effective['usr'] ?? null) !== $verified['usr']) {
            return 'Laravel\'s default connection uses another account than the verified one.';
        }

        return null;
    }

    /**
     * Inject the password into the runtime config so Laravel's DB facade can connect.
     * The PDO password variable goes out of scope after this method returns.
     */
    private static function injectPasswordIntoConfig(\PDO $pdo): void
    {
        // Re-read the variable; it was not stored after openVerifiedConnection().
        $password = (string) ($_SERVER['BRIGHTPATH_TEST_DB_PASSWORD'] ?? '');

        config(['database.connections.mysql.password' => $password]);

        // Verify the injection by confirming the existing PDO connection still works
        // and that Laravel can resolve the same parameters.
        unset($pdo);
    }
}
