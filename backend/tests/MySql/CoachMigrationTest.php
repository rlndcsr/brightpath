<?php

namespace Tests\MySql;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Verifies that the Feature 002 coach migrations apply cleanly over Feature 001
 * accounts and that rolling them back restores the exact Feature 001 schema.
 *
 * MySqlTestCase::setUp() calls migrate:fresh before every test, so each test
 * starts with the full schema applied to brightpath_test.
 */
class CoachMigrationTest extends MySqlTestCase
{
    /** The Feature 002 migrations, in run order. */
    private const COACH_MIGRATIONS = [
        '2026_12_11_100000_create_coach_photos_table',
        '2026_12_11_100100_create_coach_profiles_table',
        '2026_12_11_100200_create_coach_profile_attribute_tables',
        '2026_12_11_100300_create_coach_onboarding_drafts_table',
        '2026_12_11_100400_create_coach_status_events_table',
    ];

    // ─── Table existence ──────────────────────────────────────────────────────

    public function test_all_coach_tables_created(): void
    {
        $tables = [
            'coach_photos',
            'coach_profiles',
            'coach_onboarding_drafts',
            'coach_profile_languages',
            'coach_profile_learning_areas',
            'coach_profile_skills',
            'coach_status_events',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected table {$table} to exist.");
        }
    }

    public function test_feature_001_tables_still_exist_after_coach_migrations(): void
    {
        foreach (['users', 'user_profiles', 'personal_access_tokens', 'password_reset_tokens', 'sessions', 'cache', 'jobs'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Feature 001 table {$table} must exist.");
        }
    }

    // ─── Column verification ──────────────────────────────────────────────────

    public function test_coach_photos_has_expected_columns(): void
    {
        $expected = [
            'id', 'public_id', 'user_id', 'state', 'path',
            'mime', 'width', 'height', 'size_bytes',
            'state_changed_at', 'created_at', 'updated_at',
        ];

        foreach ($expected as $col) {
            $this->assertTrue(Schema::hasColumn('coach_photos', $col), "Missing column coach_photos.{$col}");
        }
    }

    public function test_coach_profiles_has_expected_columns(): void
    {
        $expected = [
            'id', 'user_id', 'headline', 'introduction', 'experience',
            'education', 'certifications', 'portfolio_links', 'photo_id',
            'participation_status', 'restricted_at', 'activation_basis',
            'activated_at', 'revision', 'status_revision', 'created_at', 'updated_at',
        ];

        foreach ($expected as $col) {
            $this->assertTrue(Schema::hasColumn('coach_profiles', $col), "Missing column coach_profiles.{$col}");
        }
    }

    public function test_coach_onboarding_drafts_has_expected_columns(): void
    {
        $expected = [
            'id', 'public_id', 'user_id', 'current_step',
            'data', 'schema_version', 'photo_id', 'revision',
            'created_at', 'updated_at',
        ];

        foreach ($expected as $col) {
            $this->assertTrue(Schema::hasColumn('coach_onboarding_drafts', $col), "Missing column coach_onboarding_drafts.{$col}");
        }
    }

    public function test_coach_profile_skills_has_expected_columns(): void
    {
        $expected = ['id', 'coach_profile_id', 'name', 'name_key', 'position'];

        foreach ($expected as $col) {
            $this->assertTrue(Schema::hasColumn('coach_profile_skills', $col), "Missing column coach_profile_skills.{$col}");
        }
    }

    public function test_coach_status_events_has_expected_columns(): void
    {
        // coach_status_events is append-only: no updated_at column.
        $expected = [
            'id', 'coach_profile_id', 'event', 'from_status', 'to_status',
            'participation_status', 'actor_type', 'activation_basis',
            'reason_category', 'created_at',
        ];

        foreach ($expected as $col) {
            $this->assertTrue(Schema::hasColumn('coach_status_events', $col), "Missing column coach_status_events.{$col}");
        }

        $this->assertFalse(
            Schema::hasColumn('coach_status_events', 'updated_at'),
            'coach_status_events must not have updated_at (append-only table).'
        );
    }

    // ─── Coexistence with Feature 001 data ───────────────────────────────────

    public function test_feature_001_accounts_coexist_with_coach_tables(): void
    {
        // Insert a Feature 001 user and profile.
        $userId = DB::table('users')->insertGetId([
            'email' => 'alice@example.com',
            'password' => '$2y$04$usesomesillystringfore7hnbdA3FKunEXAMPLEKEYXXXXXXXXXXXXXXXXXX',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('user_profiles')->insert([
            'user_id' => $userId,
            'first_name' => 'Alice',
            'last_name' => 'Example',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(1, DB::table('users')->count());
        $this->assertSame(1, DB::table('user_profiles')->count());

        // Insert a coach photo referencing the Feature 001 user.
        $photoId = DB::table('coach_photos')->insertGetId([
            'public_id' => '01JGEABC1234567890ABCDEFMJ',
            'user_id' => $userId,
            'state' => 'staged',
            'path' => 'coach/01JGEABC1234567890ABCDEFMJ.jpg',
            'mime' => 'image/jpeg',
            'width' => 400,
            'height' => 400,
            'size_bytes' => 20480,
            'state_changed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(1, DB::table('coach_photos')->count());
        $this->assertSame($userId, (int) DB::table('coach_photos')->value('user_id'));

        // Deleting the user must cascade to coach_photos and user_profiles.
        DB::table('users')->where('id', $userId)->delete();

        $this->assertSame(0, DB::table('users')->count());
        $this->assertSame(0, DB::table('user_profiles')->count());
        $this->assertSame(0, DB::table('coach_photos')->count());
    }

    // ─── Rollback restores Feature 001 schema ────────────────────────────────

    public function test_rollback_drops_coach_tables_and_preserves_feature_001(): void
    {
        // Insert a Feature 001 user to verify data survives the rollback.
        DB::table('users')->insert([
            'email' => 'bob@example.com',
            'password' => '$2y$04$usesomesillystringfore7hnbdA3FKunEXAMPLEKEYXXXXXXXXXXXXXXXXXX',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Roll back to the boundary before the first coach migration. migrate:fresh records every migration in one
        // batch, and --step rolls back the newest N by name, so a fixed count stops at the wrong boundary once a later
        // feature adds a migration (Feature 003's email_verifications made "--step 5" leave coach_photos in place).
        // The step count is therefore derived from the recorded migrations; migrations of later features are rolled
        // back first, as they must be to reach the Feature 002 boundary.
        $ran = DB::table('migrations')->orderBy('id')->pluck('migration')->all();
        $boundary = array_search(self::COACH_MIGRATIONS[0], $ran, true);
        $this->assertNotFalse($boundary, 'The first coach migration has run.');
        $this->assertSame(self::COACH_MIGRATIONS, array_slice($ran, $boundary, count(self::COACH_MIGRATIONS)),
            'The 5 coach migrations ran consecutively, in order.');

        $this->artisan('migrate:rollback', ['--step' => count($ran) - $boundary])->assertExitCode(0);

        // Exactly the pre-coach (Feature 001) migrations remain recorded.
        $this->assertSame(array_slice($ran, 0, $boundary), DB::table('migrations')->orderBy('id')->pluck('migration')->all());

        // Later features' tables are gone too (Feature 003).
        $this->assertFalse(Schema::hasTable('email_verifications'), 'Later migrations are rolled back before the coach boundary.');

        // All coach tables must be gone.
        foreach ([
            'coach_photos', 'coach_profiles', 'coach_onboarding_drafts',
            'coach_profile_languages', 'coach_profile_learning_areas',
            'coach_profile_skills', 'coach_status_events',
        ] as $table) {
            $this->assertFalse(Schema::hasTable($table), "Coach table {$table} must not exist after rollback.");
        }

        // Feature 001 tables must survive.
        foreach (['users', 'user_profiles', 'personal_access_tokens', 'password_reset_tokens', 'sessions', 'cache', 'jobs'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Feature 001 table {$table} must survive rollback.");
        }

        // Feature 001 user data must survive.
        $this->assertSame(1, DB::table('users')->count());

        // users table: columns added by Feature 001 (status, remember_expires_at) must be present.
        foreach (['id', 'email', 'password', 'status', 'remember_token', 'remember_expires_at', 'created_at', 'updated_at'] as $col) {
            $this->assertTrue(Schema::hasColumn('users', $col), "users.{$col} must survive rollback.");
        }

        // user_profiles: all Feature 001 personal fields must be present.
        foreach ([
            'id', 'user_id', 'first_name', 'middle_name', 'last_name',
            'suffix', 'display_name', 'bio', 'mobile_number',
            'created_at', 'updated_at',
        ] as $col) {
            $this->assertTrue(Schema::hasColumn('user_profiles', $col), "user_profiles.{$col} must survive rollback.");
        }
    }
}
