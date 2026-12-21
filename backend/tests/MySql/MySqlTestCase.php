<?php

namespace Tests\MySql;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\MailIsolation;

/**
 * Base class for the MySQL suite (tests/MySql).
 *
 * Runs only against brightpath_test via phpunit.mysql.xml.
 * MySqlIsolationGuard runs in createApplication() before any migration.
 * migrate:fresh runs before each test method to guarantee a clean schema.
 *
 * Do NOT use RefreshDatabase, DatabaseMigrations or DatabaseTransactions here:
 * those traits target the SQLite connection configured by phpunit.xml, not MySQL.
 * Tests extend this class and add their own assertions against the MySQL connection.
 */
abstract class MySqlTestCase extends BaseTestCase
{
    /**
     * Boot the application and immediately run the isolation guard.
     * Any guard failure throws \RuntimeException, which PHPUnit surfaces as a test error
     * before any migration or assertion runs.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        MySqlIsolationGuard::assertSafe($app);

        return $app;
    }

    /**
     * Reset the schema to a clean state before every test method.
     * Uses migrate:fresh (drop all + migrate up) so constraints, triggers and
     * stored procedures are always recreated from the current migration files.
     */
    protected function setUp(): void
    {
        // Feature 003 (T008, N3): the MySQL suite also sends mail only to the in-memory array transport.
        MailIsolation::captureInheritedEnvironment();

        parent::setUp();

        MailIsolation::assertIsolated($this->app);

        $this->artisan('migrate:fresh');
    }
}
