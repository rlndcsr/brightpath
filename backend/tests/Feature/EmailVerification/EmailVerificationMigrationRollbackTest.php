<?php

namespace Tests\Feature\EmailVerification;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Feature 003 migration rollback (T003 guarantee; T026 remediation). SQLite counterpart of the boundary logic used by
 * Tests\MySql\CoachMigrationTest: rolling back is derived from the recorded migrations, never from a fixed count.
 */
class EmailVerificationMigrationRollbackTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = '2026_12_22_100000_create_email_verifications_table';

    private const SERVICES_MIGRATION = '2026_12_29_100000_create_coach_services_tables';

    private const SERVICE_TABLES = ['coach_services', 'coach_service_restriction_events'];

    private const FIRST_COACH_MIGRATION = '2026_12_11_100000_create_coach_photos_table';

    private const COACH_TABLES = [
        'coach_photos', 'coach_profiles', 'coach_onboarding_drafts', 'coach_profile_languages',
        'coach_profile_learning_areas', 'coach_profile_skills', 'coach_status_events',
    ];

    private const FEATURE_001_TABLES = ['users', 'user_profiles', 'personal_access_tokens', 'password_reset_tokens', 'sessions', 'cache', 'jobs'];

    /** @return list<string> */
    private function ran(): array
    {
        return DB::table('migrations')->orderBy('id')->pluck('migration')->all();
    }

    public function test_features_004_and_003_roll_back_one_at_a_time_from_the_newest(): void
    {
        // Feature 004 added a newer migration, so it is rolled back first.
        $this->assertSame(self::SERVICES_MIGRATION, last($this->ran()));
        $this->artisan('migrate:rollback', ['--step' => 1])->assertExitCode(0);
        foreach (self::SERVICE_TABLES as $table) {
            $this->assertFalse(Schema::hasTable($table), "{$table} is rolled back.");
        }
        $this->assertTrue(Schema::hasTable('email_verifications'));

        $before = $this->ran();
        $this->assertSame(self::MIGRATION, end($before));

        $this->artisan('migrate:rollback', ['--step' => 1])->assertExitCode(0);

        $this->assertFalse(Schema::hasTable('email_verifications'));
        $this->assertSame(array_slice($before, 0, -1), $this->ran());
        foreach ([...self::COACH_TABLES, ...self::FEATURE_001_TABLES] as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} survives the Feature 003 rollback.");
        }
    }

    public function test_rolling_back_to_the_coach_boundary_leaves_exactly_feature_001(): void
    {
        $ran = $this->ran();
        $boundary = array_search(self::FIRST_COACH_MIGRATION, $ran, true);
        $this->assertNotFalse($boundary);

        $this->artisan('migrate:rollback', ['--step' => count($ran) - $boundary])->assertExitCode(0);

        $this->assertSame(array_slice($ran, 0, $boundary), $this->ran());
        foreach (['email_verifications', ...self::SERVICE_TABLES, ...self::COACH_TABLES] as $table) {
            $this->assertFalse(Schema::hasTable($table), "{$table} is rolled back.");
        }
        foreach (self::FEATURE_001_TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} survives.");
        }
    }

    public function test_the_former_fixed_count_would_stop_at_the_wrong_boundary(): void
    {
        // Documents the T026 failure: five steps no longer reach the coach boundary.
        $this->artisan('migrate:rollback', ['--step' => 5])->assertExitCode(0);

        $this->assertFalse(Schema::hasTable('email_verifications'));
        $this->assertTrue(Schema::hasTable('coach_photos'), 'coach_photos remains after only five steps.');
    }
}
