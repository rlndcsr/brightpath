<?php

namespace Tests\Feature\Coach;

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * TR-001 (data-model §3, §8, §9): the five additive Coach migrations create exactly the seven tables with the
 * database-enforced constraints, and each down() drops only its own tables, in reverse order, restoring the
 * Feature 001 schema. MySQL-specific behaviour (collation, strict-mode lengths) is covered in tests/MySql.
 *
 * Raw query-builder inserts are deliberate here: the test proves what the database itself enforces, without
 * the application's model guards.
 */
class CoachSchemaTest extends TestCase
{
    use RefreshDatabase;

    /** Migration files in data-model §8 order, with the tables each one creates. */
    private const MIGRATIONS = [
        '2026_12_11_100000_create_coach_photos_table' => ['coach_photos'],
        '2026_12_11_100100_create_coach_profiles_table' => ['coach_profiles'],
        '2026_12_11_100200_create_coach_profile_attribute_tables' => [
            'coach_profile_languages', 'coach_profile_learning_areas', 'coach_profile_skills',
        ],
        '2026_12_11_100300_create_coach_onboarding_drafts_table' => ['coach_onboarding_drafts'],
        '2026_12_11_100400_create_coach_status_events_table' => ['coach_status_events'],
    ];

    private const FEATURE_001_TABLES = ['users', 'user_profiles', 'sessions'];

    public function test_every_coach_table_has_exactly_the_designed_columns(): void
    {
        $expected = [
            'coach_photos' => ['id', 'public_id', 'user_id', 'state', 'path', 'mime', 'width', 'height', 'size_bytes',
                'state_changed_at', 'created_at', 'updated_at'],
            'coach_onboarding_drafts' => ['id', 'public_id', 'user_id', 'current_step', 'data', 'schema_version',
                'photo_id', 'revision', 'created_at', 'updated_at'],
            'coach_profiles' => ['id', 'user_id', 'headline', 'introduction', 'experience', 'education',
                'certifications', 'portfolio_links', 'photo_id', 'participation_status', 'restricted_at',
                'activation_basis', 'activated_at', 'revision', 'status_revision', 'created_at', 'updated_at'],
            'coach_profile_languages' => ['id', 'coach_profile_id', 'language', 'position'],
            'coach_profile_learning_areas' => ['id', 'coach_profile_id', 'learning_area', 'position'],
            'coach_profile_skills' => ['id', 'coach_profile_id', 'name', 'name_key', 'position'],
            'coach_status_events' => ['id', 'coach_profile_id', 'event', 'from_status', 'to_status',
                'participation_status', 'actor_type', 'activation_basis', 'reason_category', 'created_at'],
        ];

        foreach ($expected as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table), "{$table} missing");
            $this->assertEqualsCanonicalizing($columns, Schema::getColumnListing($table), $table);
        }
    }

    public function test_existing_feature_001_tables_gain_no_coach_column(): void
    {
        $this->assertEqualsCanonicalizing(
            ['id', 'email', 'email_verified_at', 'password', 'status', 'remember_token', 'remember_expires_at',
                'created_at', 'updated_at'],
            Schema::getColumnListing('users'),
        );
        $this->assertStringNotContainsString('coach', implode(',', Schema::getColumnListing('user_profiles')));
    }

    public function test_the_lookup_indexes_exist(): void
    {
        $this->assertTrue(Schema::hasIndex('coach_photos', ['user_id', 'state']));
        $this->assertTrue(Schema::hasIndex('coach_photos', ['state', 'state_changed_at']));
        $this->assertTrue(Schema::hasIndex('coach_status_events', ['coach_profile_id', 'id']));
    }

    public function test_one_draft_and_one_profile_per_account(): void
    {
        $user = User::factory()->create();
        $this->insertDraft($user->id);
        $this->insertProfile($user->id);

        $this->assertUniqueViolation(fn () => $this->insertDraft($user->id));
        $this->assertUniqueViolation(fn () => $this->insertProfile($user->id));
    }

    public function test_photo_identifiers_and_paths_are_unique(): void
    {
        $user = User::factory()->create();
        $publicId = (string) Str::ulid();
        $this->insertPhoto($user->id, ['public_id' => $publicId, 'path' => 'A.jpg']);

        $this->assertUniqueViolation(fn () => $this->insertPhoto($user->id, ['public_id' => $publicId]));
        $this->assertUniqueViolation(fn () => $this->insertPhoto($user->id, ['path' => 'A.jpg']));
    }

    public function test_a_photo_is_referenced_at_most_once_per_table(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $photo = $this->insertPhoto($first->id);

        $this->insertProfile($first->id, ['photo_id' => $photo]);
        $this->assertUniqueViolation(fn () => $this->insertProfile($second->id, ['photo_id' => $photo]));

        $draftPhoto = $this->insertPhoto($second->id);
        $this->insertDraft($second->id, ['photo_id' => $draftPhoto]);
        $third = User::factory()->create();
        $this->assertUniqueViolation(fn () => $this->insertDraft($third->id, ['photo_id' => $draftPhoto]));
    }

    public function test_a_referenced_photo_row_cannot_be_deleted(): void
    {
        $user = User::factory()->create();
        $profilePhoto = $this->insertPhoto($user->id);
        $this->insertProfile($user->id, ['photo_id' => $profilePhoto]);

        $other = User::factory()->create();
        $draftPhoto = $this->insertPhoto($other->id);
        $this->insertDraft($other->id, ['photo_id' => $draftPhoto]);

        foreach ([$profilePhoto, $draftPhoto] as $photoId) {
            try {
                DB::table('coach_photos')->where('id', $photoId)->delete();
                $this->fail('A referenced photo row was deleted.');
            } catch (QueryException) {
                $this->assertTrue(DB::table('coach_photos')->where('id', $photoId)->exists());
            }
        }

        $unreferenced = $this->insertPhoto($user->id);
        DB::table('coach_photos')->where('id', $unreferenced)->delete();
        $this->assertFalse(DB::table('coach_photos')->where('id', $unreferenced)->exists());
    }

    public function test_attribute_values_are_unique_per_profile(): void
    {
        $user = User::factory()->create();
        $profile = $this->insertProfile($user->id);
        $other = $this->insertProfile(User::factory()->create()->id);

        DB::table('coach_profile_languages')->insert(['coach_profile_id' => $profile, 'language' => 'en', 'position' => 0]);
        DB::table('coach_profile_learning_areas')->insert(['coach_profile_id' => $profile, 'learning_area' => 'technology', 'position' => 0]);
        DB::table('coach_profile_skills')->insert(['coach_profile_id' => $profile, 'name' => 'Python', 'name_key' => 'python', 'position' => 0]);

        $this->assertUniqueViolation(fn () => DB::table('coach_profile_languages')->insert(['coach_profile_id' => $profile, 'language' => 'en', 'position' => 1]));
        $this->assertUniqueViolation(fn () => DB::table('coach_profile_learning_areas')->insert(['coach_profile_id' => $profile, 'learning_area' => 'technology', 'position' => 1]));
        $this->assertUniqueViolation(fn () => DB::table('coach_profile_skills')->insert(['coach_profile_id' => $profile, 'name' => 'python', 'name_key' => 'python', 'position' => 1]));

        // The same values on another profile are fine.
        DB::table('coach_profile_languages')->insert(['coach_profile_id' => $other, 'language' => 'en', 'position' => 0]);
        DB::table('coach_profile_skills')->insert(['coach_profile_id' => $other, 'name' => 'Python', 'name_key' => 'python', 'position' => 0]);
        $this->assertSame(2, DB::table('coach_profile_skills')->where('name_key', 'python')->count());
    }

    public function test_ownership_references_must_exist(): void
    {
        $missingUser = 999_999;

        $this->assertQueryFails(fn () => $this->insertPhoto($missingUser));
        $this->assertQueryFails(fn () => $this->insertDraft($missingUser));
        $this->assertQueryFails(fn () => $this->insertProfile($missingUser));
        $this->assertQueryFails(fn () => DB::table('coach_profile_languages')->insert(['coach_profile_id' => 999_999, 'language' => 'en', 'position' => 0]));
        $this->assertQueryFails(fn () => DB::table('coach_status_events')->insert([
            'coach_profile_id' => 999_999, 'event' => 'activated', 'to_status' => 'active',
            'participation_status' => 'active', 'actor_type' => 'owner', 'created_at' => now(),
        ]));
    }

    public function test_column_defaults_match_the_data_model(): void
    {
        $user = User::factory()->create();
        DB::table('coach_onboarding_drafts')->insert([
            'public_id' => (string) Str::ulid(), 'user_id' => $user->id, 'data' => '{}',
        ]);

        $draft = DB::table('coach_onboarding_drafts')->where('user_id', $user->id)->first();
        $this->assertSame(1, (int) $draft->current_step);
        $this->assertSame(1, (int) $draft->schema_version);
        $this->assertSame(1, (int) $draft->revision);
        $this->assertNull($draft->photo_id);
    }

    public function test_each_down_drops_only_its_own_tables_in_reverse_order_and_restores_feature_001(): void
    {
        $feature001Columns = collect(self::FEATURE_001_TABLES)
            ->mapWithKeys(fn (string $table) => [$table => Schema::getColumnListing($table)])
            ->all();
        $before = Schema::getTableListing(schemaQualified: false);
        $coachTables = array_merge(...array_values(self::MIGRATIONS));

        foreach (array_reverse(self::MIGRATIONS, true) as $file => $tables) {
            /** @var Migration $migration */
            $migration = require database_path("migrations/{$file}.php");
            $present = Schema::getTableListing(schemaQualified: false);

            $migration->down();

            $after = Schema::getTableListing(schemaQualified: false);
            $this->assertEqualsCanonicalizing(array_values(array_diff($present, $tables)), $after, "{$file} dropped another table");
        }

        $this->assertEqualsCanonicalizing(array_values(array_diff($before, $coachTables)), Schema::getTableListing(schemaQualified: false));

        foreach ($feature001Columns as $table => $columns) {
            $this->assertSame($columns, Schema::getColumnListing($table), "{$table} changed");
        }
    }

    private function insertPhoto(int $userId, array $overrides = []): int
    {
        $id = (string) Str::ulid();

        return DB::table('coach_photos')->insertGetId(array_merge([
            'public_id' => $id, 'user_id' => $userId, 'state' => 'staged', 'path' => $id.'.jpg',
            'mime' => 'image/jpeg', 'width' => 640, 'height' => 640, 'size_bytes' => 1000,
            'state_changed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ], $overrides));
    }

    private function insertDraft(int $userId, array $overrides = []): int
    {
        return DB::table('coach_onboarding_drafts')->insertGetId(array_merge([
            'public_id' => (string) Str::ulid(), 'user_id' => $userId, 'current_step' => 1, 'data' => '{}',
            'schema_version' => 1, 'revision' => 1, 'created_at' => now(), 'updated_at' => now(),
        ], $overrides));
    }

    private function insertProfile(int $userId, array $overrides = []): int
    {
        return DB::table('coach_profiles')->insertGetId(array_merge([
            'user_id' => $userId, 'headline' => 'Fictional coach', 'introduction' => str_repeat('a', 40),
            'participation_status' => 'active', 'activation_basis' => 'development', 'activated_at' => now(),
            'revision' => 1, 'status_revision' => 1, 'created_at' => now(), 'updated_at' => now(),
        ], $overrides));
    }

    private function assertUniqueViolation(callable $insert): void
    {
        $this->assertQueryFails($insert);
    }

    private function assertQueryFails(callable $statement): void
    {
        try {
            $statement();
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('The database accepted a statement its constraints should reject.');
    }
}
