<?php

namespace Database\Seeders\BrowserTest;

use App\Coach\Photos\CoachPhotoDirectory;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Guards for the isolated browser-test environment (research R17; tasks.md T065).
 *
 * Every browser-test seeder calls assertSafe() before it writes anything. It refuses unless ALL of these hold:
 * - the environment is exactly "local" and BRIGHTPATH_BROWSER_TEST is true;
 * - configuration is not cached (a cached configuration would ignore the launcher's process-only variables);
 * - the live connection reports DATABASE() = brightpath_browser_test and a CURRENT_USER() whose user name is
 *   brightpath_browser_test (never the development database or account);
 * - the Coach photo directory resolves to the browser-test kind and passes CoachPhotoDirectory::assertSafe().
 *
 * Messages name the failed rule only; no value from the environment is echoed.
 */
final class BrowserTestEnvironment
{
    public const DATABASE = 'brightpath_browser_test';

    public const ACCOUNT = 'brightpath_browser_test';

    public static function assertSafe(): CoachPhotoDirectory
    {
        if (app()->environment() !== 'local') {
            throw new RuntimeException('Browser-test guard: the environment is not exactly "local"; refused.');
        }

        if (! filter_var(env('BRIGHTPATH_BROWSER_TEST', false), FILTER_VALIDATE_BOOL)) {
            throw new RuntimeException('Browser-test guard: BRIGHTPATH_BROWSER_TEST is not true; refused.');
        }

        if (app()->configurationIsCached()) {
            throw new RuntimeException('Browser-test guard: configuration is cached; refused.');
        }

        if (DB::connection()->getDriverName() !== 'mysql') {
            throw new RuntimeException('Browser-test guard: the connection is not MySQL; refused.');
        }

        $row = DB::selectOne('SELECT DATABASE() AS db, CURRENT_USER() AS usr');
        $database = is_object($row) ? (string) ($row->db ?? '') : '';
        $user = is_object($row) ? (string) ($row->usr ?? '') : '';
        $userName = str_contains($user, '@') ? substr($user, 0, (int) strrpos($user, '@')) : $user;

        if ($database !== self::DATABASE) {
            throw new RuntimeException('Browser-test guard: the live database is not '.self::DATABASE.'; refused.');
        }

        if ($userName !== self::ACCOUNT) {
            throw new RuntimeException('Browser-test guard: the live account is not '.self::ACCOUNT.'; refused.');
        }

        $partialRevokes = DB::selectOne('SELECT @@GLOBAL.partial_revokes AS v');
        $partialRevokesOff = is_object($partialRevokes) && (string) ($partialRevokes->v ?? '') === '0';
        $grants = array_map(
            fn (object $row) => (string) array_values((array) $row)[0],
            DB::select('SHOW GRANTS FOR CURRENT_USER()'),
        );
        $violation = self::grantViolation($grants, $user, $partialRevokesOff);
        if ($violation !== null) {
            throw new RuntimeException("Browser-test guard: {$violation} Refused.");
        }

        $directory = CoachPhotoDirectory::forEnvironment();
        if ($directory->kind !== 'browser-test') {
            throw new RuntimeException('Browser-test guard: the photo directory is not the browser-test kind; refused.');
        }
        $directory->assertSafe();

        return $directory;
    }

    /** Database-level privileges the account may hold on brightpath_browser_test (no GRANT OPTION). */
    private const DATABASE_PRIVILEGES = [
        'SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'DROP', 'REFERENCES', 'INDEX', 'ALTER',
        'CREATE TEMPORARY TABLES', 'LOCK TABLES', 'EXECUTE', 'CREATE VIEW', 'SHOW VIEW', 'CREATE ROUTINE',
        'ALTER ROUTINE', 'EVENT', 'TRIGGER',
    ];

    /**
     * Pure check of SHOW GRANTS output, with the same rules as the MySQL suite's MySqlIsolationGuard (which lives in
     * the test namespace): only `GRANT USAGE ON *.*` and database-level grants on the escaped, exact
     * `brightpath\_browser\_test`, to the connected account, with partial_revokes OFF. An unescaped `_` is a
     * wildcard in database-level grants, so the unescaped name is refused. Anything else fails closed.
     *
     * @param  list<string>  $grants
     * @return string|null the violation (line number and rule, never the grant text), or null if acceptable
     */
    public static function grantViolation(array $grants, string $currentUser, bool $partialRevokesOff): ?string
    {
        if (! $partialRevokesOff) {
            return 'partial_revokes is not OFF, so the escaped grant is not proven to name '.self::DATABASE.' exactly.';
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
                return "{$line} unexpected GRANT statement shape.";
            }
            if ([str_replace('``', '`', $m[4]), str_replace('``', '`', $m[5])] !== $expectedGrantee) {
                return "{$line} the grantee is not the connected account.";
            }
            if ($m['target'] === '*.*') {
                if ($m['privileges'] !== 'USAGE') {
                    return "{$line} global privileges beyond USAGE are not allowed.";
                }

                continue;
            }

            $database = str_replace('``', '`', $m[3]);
            if ($database === self::DATABASE) {
                return "{$line} the database name has an unescaped underscore (a wildcard); only the escaped name is accepted.";
            }
            if ($database !== str_replace('_', '\\_', self::DATABASE)) {
                return "{$line} privileges on another database are not allowed.";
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

        return $databaseGrantFound ? null : 'no grant on '.self::DATABASE.' was found.';
    }
}
