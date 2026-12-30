<?php

namespace Tests\Feature\Coach;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * MySQL identifier compatibility of the Feature 002 migrations (TR-013), checked without MySQL.
 *
 * MySQL refuses table, column, index and constraint names longer than 64 characters (error 1059). Laravel
 * generates index and foreign key names as "{table}_{columns}_{type}", which SQLite accepts at any length, so the
 * SQLite suite alone cannot catch an overlong name. This test records every Blueprint the five migrations build
 * (the migrations run in pretend mode on the in-memory SQLite connection, so nothing is executed and no MySQL
 * connection is opened) and checks every identifier MySQL would receive.
 *
 * Regression: coach_profile_learning_areas_coach_profile_id_learning_area_unique (66 characters) failed the
 * MySQL suite's migration setup.
 */
class MigrationIdentifierLengthTest extends TestCase
{
    private const MYSQL_IDENTIFIER_LIMIT = 64;

    /**
     * @return array<string, list<array{kind: string, name: string}>> identifiers by migration file name
     */
    private function identifiers(): array
    {
        $paths = [...glob(database_path('migrations/2026_12_11_1*.php')) ?: [], ...glob(database_path('migrations/2026_12_29_1*.php')) ?: []];
        $this->assertCount(6, $paths, 'Expected exactly the five Feature 002 migrations and the Feature 004 one.');

        /** @var list<Blueprint> $blueprints */
        $blueprints = [];
        $this->app->bind(Blueprint::class, function ($app, array $parameters) use (&$blueprints) {
            $blueprint = new Blueprint($parameters['connection'], $parameters['table'], $parameters['callback'] ?? null);
            $blueprints[] = $blueprint;

            return $blueprint;
        });

        $identifiers = [];
        foreach ($paths as $path) {
            $blueprints = [];
            $migration = require $path;
            $this->assertInstanceOf(Migration::class, $migration);

            DB::connection()->pretend(fn () => $migration->up());
            $this->assertNotEmpty($blueprints, basename($path).' built no tables.');

            foreach ($blueprints as $blueprint) {
                $found = [['kind' => 'table', 'name' => $blueprint->getTable()]];
                foreach ($blueprint->getColumns() as $column) {
                    $found[] = ['kind' => 'column', 'name' => (string) $column->name];
                }
                foreach ($blueprint->getCommands() as $command) {
                    if (is_string($command->index ?? null)) {
                        $found[] = ['kind' => (string) $command->name, 'name' => $command->index];
                    }
                }
                $identifiers[basename($path)] = [...($identifiers[basename($path)] ?? []), ...$found];
            }
        }

        return $identifiers;
    }

    public function test_every_feature_002_identifier_fits_the_mysql_limit(): void
    {
        $tooLong = [];
        $indexCount = 0;
        foreach ($this->identifiers() as $file => $identifiers) {
            foreach ($identifiers as ['kind' => $kind, 'name' => $name]) {
                $indexCount += in_array($kind, ['unique', 'index', 'foreign', 'primary'], true) ? 1 : 0;
                if (strlen($name) > self::MYSQL_IDENTIFIER_LIMIT) {
                    $tooLong[] = "{$file}: {$kind} {$name} (".strlen($name).')';
                }
            }
        }

        // Every UNIQUE, index and foreign key of data-model §3 is recorded, so the check cannot pass vacuously.
        $this->assertGreaterThanOrEqual(22, $indexCount);
        $this->assertSame([], $tooLong, 'MySQL identifiers are limited to 64 characters.');
    }

    public function test_foreign_key_names_are_unique_across_the_schema(): void
    {
        // MySQL constraint names share one namespace per database, unlike index names (per table).
        $names = [];
        foreach ($this->identifiers() as $identifiers) {
            foreach ($identifiers as ['kind' => $kind, 'name' => $name]) {
                if ($kind === 'foreign') {
                    $names[] = $name;
                }
            }
        }

        $this->assertCount(11, $names);
        $this->assertSame($names, array_values(array_unique($names)));
    }

    public function test_the_learning_area_set_keeps_its_composite_unique_under_an_explicit_name(): void
    {
        $unique = [];
        foreach ($this->identifiers()['2026_12_11_100200_create_coach_profile_attribute_tables.php'] as $identifier) {
            if ($identifier['kind'] === 'unique') {
                $unique[] = $identifier['name'];
            }
        }

        $this->assertContains('coach_profile_learning_areas_profile_area_unique', $unique);
        $this->assertContains('coach_profile_languages_coach_profile_id_language_unique', $unique);
        $this->assertContains('coach_profile_skills_coach_profile_id_name_key_unique', $unique);
    }
}
