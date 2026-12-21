<?php

namespace Tests\MySql;

use App\Models\CoachOnboardingDraft;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Verifies MySQL-specific constraints on the Feature 002 coach tables:
 *
 *  - Unique key enforcement (single-column and composite)
 *  - utf8mb4_bin collation on coach_profile_skills.name_key (accents are significant)
 *  - Strict-mode VARCHAR length enforcement
 *  - JSON column round-trip fidelity
 *  - RESTRICT foreign-key enforcement on coach_photos deletes
 *
 * MySqlTestCase::setUp() runs migrate:fresh before every test.
 */
class CoachConstraintTest extends MySqlTestCase
{
    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function insertUser(string $email = 'test@example.com'): int
    {
        return DB::table('users')->insertGetId([
            'email' => $email,
            'password' => '$2y$04$usesomesillystringfore7hnbdA3FKunEXAMPLEKEYXXXXXXXXXXXXXXXXXX',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function insertPhoto(int $userId, string $publicId, string $path): int
    {
        return DB::table('coach_photos')->insertGetId([
            'public_id' => $publicId,
            'user_id' => $userId,
            'state' => 'staged',
            'path' => $path,
            'mime' => 'image/jpeg',
            'width' => 400,
            'height' => 400,
            'size_bytes' => 20480,
            'state_changed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function insertProfile(int $userId, ?int $photoId = null): int
    {
        $row = [
            'user_id' => $userId,
            'headline' => 'Professional Tutor',
            'introduction' => 'I help students succeed.',
            'participation_status' => 'active',
            'activation_basis' => 'development',
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if ($photoId !== null) {
            $row['photo_id'] = $photoId;
        }

        return DB::table('coach_profiles')->insertGetId($row);
    }

    private function insertDraft(int $userId, ?int $photoId = null): int
    {
        $row = [
            'public_id' => '01JGEABC1234567890ABCDEFMJ',
            'user_id' => $userId,
            'current_step' => 1,
            'data' => json_encode(['schema_version' => 1]),
            'schema_version' => 1,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if ($photoId !== null) {
            $row['photo_id'] = $photoId;
        }

        return DB::table('coach_onboarding_drafts')->insertGetId($row);
    }

    // ─── Unique key: coach_photos ─────────────────────────────────────────────

    public function test_coach_photos_public_id_unique(): void
    {
        $userId = $this->insertUser();
        $this->insertPhoto($userId, '01JGEABC1234567890ABCDEFMJ', 'coach/photo-a.jpg');

        $this->expectException(QueryException::class);

        $this->insertPhoto($userId, '01JGEABC1234567890ABCDEFMJ', 'coach/photo-b.jpg');
    }

    public function test_coach_photos_path_unique(): void
    {
        $userId = $this->insertUser();
        $this->insertPhoto($userId, '01JGEABC1234567890ABCDEFMJ', 'coach/photo.jpg');

        $this->expectException(QueryException::class);

        $this->insertPhoto($userId, '01JGEABC1234567890ABCDEFMK', 'coach/photo.jpg');
    }

    // ─── Unique key: coach_profiles ───────────────────────────────────────────

    public function test_coach_profiles_user_id_unique(): void
    {
        $userId = $this->insertUser();
        $this->insertProfile($userId);

        // A second profile for the same user must be rejected.
        $this->expectException(QueryException::class);

        $this->insertProfile($userId);
    }

    public function test_coach_profiles_photo_id_unique(): void
    {
        $userA = $this->insertUser('a@example.com');
        $userB = $this->insertUser('b@example.com');
        $photoId = $this->insertPhoto($userA, '01JGEABC1234567890ABCDEFMJ', 'coach/photo.jpg');

        $this->insertProfile($userA, $photoId);

        // A second profile referencing the same photo must be rejected.
        $this->expectException(QueryException::class);

        $this->insertProfile($userB, $photoId);
    }

    // ─── Unique key: coach_onboarding_drafts ─────────────────────────────────

    public function test_coach_onboarding_drafts_user_id_unique(): void
    {
        $userId = $this->insertUser();
        $this->insertDraft($userId);

        $this->expectException(QueryException::class);

        // Second draft for the same user: same public_id would also fail, so use a different one.
        DB::table('coach_onboarding_drafts')->insert([
            'public_id' => '01JGEABC1234567890ABCDEFMK',
            'user_id' => $userId,
            'current_step' => 1,
            'data' => json_encode(['schema_version' => 1]),
            'schema_version' => 1,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_coach_onboarding_drafts_public_id_unique(): void
    {
        $userA = $this->insertUser('a@example.com');
        $userB = $this->insertUser('b@example.com');
        $this->insertDraft($userA); // public_id = '01JGEABC1234567890ABCDEFMJ'

        $this->expectException(QueryException::class);

        DB::table('coach_onboarding_drafts')->insert([
            'public_id' => '01JGEABC1234567890ABCDEFMJ', // same public_id
            'user_id' => $userB,
            'current_step' => 1,
            'data' => json_encode(['schema_version' => 1]),
            'schema_version' => 1,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // ─── Unique key: attribute tables ─────────────────────────────────────────

    public function test_coach_profile_languages_composite_unique(): void
    {
        $userId = $this->insertUser();
        $profileId = $this->insertProfile($userId);

        DB::table('coach_profile_languages')->insert([
            'coach_profile_id' => $profileId,
            'language' => 'en',
            'position' => 1,
        ]);

        $this->expectException(QueryException::class);

        // Same (profile_id, language) pair.
        DB::table('coach_profile_languages')->insert([
            'coach_profile_id' => $profileId,
            'language' => 'en',
            'position' => 2,
        ]);
    }

    public function test_coach_profile_learning_areas_composite_unique(): void
    {
        $userId = $this->insertUser();
        $profileId = $this->insertProfile($userId);

        DB::table('coach_profile_learning_areas')->insert([
            'coach_profile_id' => $profileId,
            'learning_area' => 'mathematics',
            'position' => 1,
        ]);

        $this->expectException(QueryException::class);

        DB::table('coach_profile_learning_areas')->insert([
            'coach_profile_id' => $profileId,
            'learning_area' => 'mathematics',
            'position' => 2,
        ]);
    }

    // ─── utf8mb4_bin on coach_profile_skills.name_key ────────────────────────

    public function test_name_key_column_uses_utf8mb4_bin_collation(): void
    {
        $row = DB::selectOne(
            "SELECT COLLATION_NAME
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME   = 'coach_profile_skills'
               AND COLUMN_NAME  = 'name_key'"
        );

        $this->assertNotNull($row, 'Could not read collation from information_schema.');
        $this->assertSame('utf8mb4_bin', $row->COLLATION_NAME);
    }

    public function test_name_key_bin_treats_accented_and_unaccented_as_distinct(): void
    {
        $userId = $this->insertUser();
        $profileId = $this->insertProfile($userId);

        // 'español' and 'espanol' are distinct binary strings.
        DB::table('coach_profile_skills')->insert([
            'coach_profile_id' => $profileId,
            'name' => 'Español',
            'name_key' => 'español',
            'position' => 1,
        ]);

        DB::table('coach_profile_skills')->insert([
            'coach_profile_id' => $profileId,
            'name' => 'Espanol',
            'name_key' => 'espanol',
            'position' => 2,
        ]);

        $count = DB::table('coach_profile_skills')
            ->where('coach_profile_id', $profileId)
            ->count();

        $this->assertSame(2, $count, 'Accented and unaccented name_keys must be stored as distinct rows.');
    }

    public function test_name_key_composite_unique_blocks_exact_duplicate(): void
    {
        $userId = $this->insertUser();
        $profileId = $this->insertProfile($userId);

        DB::table('coach_profile_skills')->insert([
            'coach_profile_id' => $profileId,
            'name' => 'Python',
            'name_key' => 'python',
            'position' => 1,
        ]);

        try {
            DB::table('coach_profile_skills')->insert([
                'coach_profile_id' => $profileId,
                'name' => 'python',
                'name_key' => 'python', // exact same binary value
                'position' => 2,
            ]);
            $this->fail('Expected QueryException for duplicate (coach_profile_id, name_key) was not thrown.');
        } catch (QueryException $e) {
            $this->assertStringContainsStringIgnoringCase('duplicate', $e->getMessage());
        }
    }

    // ─── Strict-mode VARCHAR limits ───────────────────────────────────────────

    public function test_coach_profiles_headline_varchar_limit_enforced(): void
    {
        $userId = $this->insertUser();

        try {
            DB::table('coach_profiles')->insert([
                'user_id' => $userId,
                'headline' => str_repeat('a', 81), // exceeds VARCHAR(80)
                'introduction' => 'Valid introduction.',
                'participation_status' => 'active',
                'activation_basis' => 'development',
                'activated_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('Expected QueryException for headline exceeding VARCHAR(80).');
        } catch (QueryException $e) {
            $this->assertSame(0, DB::table('coach_profiles')->count());
        }
    }

    public function test_coach_profiles_introduction_varchar_limit_enforced(): void
    {
        $userId = $this->insertUser();

        try {
            DB::table('coach_profiles')->insert([
                'user_id' => $userId,
                'headline' => 'Valid headline',
                'introduction' => str_repeat('a', 601), // exceeds VARCHAR(600)
                'participation_status' => 'active',
                'activation_basis' => 'development',
                'activated_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('Expected QueryException for introduction exceeding VARCHAR(600).');
        } catch (QueryException $e) {
            $this->assertSame(0, DB::table('coach_profiles')->count());
        }
    }

    public function test_coach_profile_languages_language_varchar_limit_enforced(): void
    {
        $userId = $this->insertUser();
        $profileId = $this->insertProfile($userId);

        try {
            DB::table('coach_profile_languages')->insert([
                'coach_profile_id' => $profileId,
                'language' => str_repeat('x', 9), // exceeds VARCHAR(8)
                'position' => 1,
            ]);
            $this->fail('Expected QueryException for language exceeding VARCHAR(8).');
        } catch (QueryException $e) {
            $this->assertSame(0, DB::table('coach_profile_languages')->count());
        }
    }

    // ─── JSON round-trip (M2) ─────────────────────────────────────────────────

    /**
     * A draft data document v1 exactly as data-model §4 defines it (schema_version is a separate column), with
     * nulls, Unicode (Filipino, Spanish, CJK, emoji, an escaped slash and quote) and learning areas.
     *
     * @return array<string, mixed>
     */
    private static function draftDocumentV1(): array
    {
        return [
            'headline' => 'Guro ng Laravel at disenyo — "Español" ✓ 🚀',
            'introduction' => null,
            'languages' => ['fil', 'en'],
            'learning_areas' => ['technology', 'languages'],
            'skills' => ['Laravel', 'Web design', 'Español', 'Espanol', '数据'],
            'experience' => "Line one\nLine two with ñ",
            'education' => null,
            'certifications' => 'TESDA NC II / AWS',
            'portfolio_links' => ['https://example.com/work', 'https://example.com/a?b=c&d=%C3%B1'],
        ];
    }

    /**
     * Strict semantic JSON equality: objects compare by key set (order-insensitive, as MySQL normalizes key order)
     * and recursively by value; lists compare by length and order; scalars compare by type and value; an object
     * never equals a list, and an empty object never equals an empty list. Returns null when equal, otherwise the
     * path and reason of the first difference.
     */
    private static function jsonDifference(mixed $expected, mixed $actual, string $path = '$'): ?string
    {
        if ($expected instanceof \stdClass || $actual instanceof \stdClass) {
            if (! ($expected instanceof \stdClass) || ! ($actual instanceof \stdClass)) {
                return "{$path}: object versus non-object";
            }
            $e = get_object_vars($expected);
            $a = get_object_vars($actual);
            if ($missing = array_diff_key($e, $a)) {
                return "{$path}: missing key(s) ".implode(',', array_keys($missing));
            }
            if ($extra = array_diff_key($a, $e)) {
                return "{$path}: extra key(s) ".implode(',', array_keys($extra));
            }
            foreach ($e as $k => $v) {
                if (($d = self::jsonDifference($v, $a[$k], "{$path}.{$k}")) !== null) {
                    return $d;
                }
            }

            return null;
        }
        if (is_array($expected) || is_array($actual)) {
            if (! is_array($expected) || ! is_array($actual) || ! array_is_list($expected) || ! array_is_list($actual)) {
                return "{$path}: list versus non-list";
            }
            if (count($expected) !== count($actual)) {
                return "{$path}: list length ".count($expected).' versus '.count($actual);
            }
            foreach ($expected as $i => $v) {
                if (($d = self::jsonDifference($v, $actual[$i], "{$path}[{$i}]")) !== null) {
                    return $d;
                }
            }

            return null;
        }

        return $expected === $actual ? null
            : sprintf('%s: %s %s versus %s %s', $path, get_debug_type($expected), var_export($expected, true),
                get_debug_type($actual), var_export($actual, true));
    }

    private function assertJsonSemanticallyEqual(string $expectedJson, string $actualJson, string $message): void
    {
        $difference = self::jsonDifference(
            json_decode($expectedJson, false, 512, JSON_THROW_ON_ERROR),
            json_decode($actualJson, false, 512, JSON_THROW_ON_ERROR),
        );
        $this->assertNull($difference, $message.' '.$difference);
    }

    private function insertDraftWithData(string $json): void
    {
        DB::table('coach_onboarding_drafts')->insert([
            'public_id' => '01JGEABC1234567890ABCDEFMJ',
            'user_id' => $this->insertUser(),
            'current_step' => 3,
            'data' => $json,
            'schema_version' => 1,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_coach_onboarding_drafts_data_column_is_native_json(): void
    {
        $type = DB::selectOne(
            "SELECT DATA_TYPE AS t FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'coach_onboarding_drafts' AND COLUMN_NAME = 'data'"
        )->t;
        $this->assertSame('json', strtolower($type));
    }

    public function test_coach_onboarding_drafts_data_json_round_trip(): void
    {
        $json = json_encode(self::draftDocumentV1(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->insertDraftWithData($json);

        $raw = (string) DB::table('coach_onboarding_drafts')->value('data');

        $this->assertJsonSemanticallyEqual($json, $raw, 'coach_onboarding_drafts.data must round-trip exactly.');
        // Lists keep their order exactly.
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['fil', 'en'], $decoded['languages']);
        $this->assertSame(['Laravel', 'Web design', 'Español', 'Espanol', '数据'], $decoded['skills']);
        $this->assertNull($decoded['introduction']);
        $this->assertArrayHasKey('education', $decoded, 'A null value stays present, not missing.');
    }

    public function test_coach_onboarding_drafts_data_round_trips_through_the_model_cast(): void
    {
        $user = User::factory()->create();
        $draft = new CoachOnboardingDraft;
        $draft->forceFill([
            'public_id' => '01JGEABC1234567890ABCDEFMK',
            'user_id' => $user->id,
            'current_step' => 2,
            'data' => self::draftDocumentV1(),
            'schema_version' => 1,
            'revision' => 1,
        ])->save();

        $fresh = CoachOnboardingDraft::query()->findOrFail($draft->id);

        $this->assertJsonSemanticallyEqual(
            json_encode(self::draftDocumentV1(), JSON_THROW_ON_ERROR),
            json_encode($fresh->data, JSON_THROW_ON_ERROR),
            'The array cast must round-trip the document exactly.',
        );
    }

    public function test_json_object_and_list_distinctions_survive_the_round_trip(): void
    {
        $json = '{"empty_object":{},"empty_list":[],"nested":{"list":[1,"1",true,null,1.5],"object":{"k":"v"}}}';
        $this->insertDraftWithData($json);

        $raw = (string) DB::table('coach_onboarding_drafts')->value('data');

        $this->assertJsonSemanticallyEqual($json, $raw, 'Objects, lists and scalar types must be preserved.');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function semanticallyDifferentDocuments(): array
    {
        $base = self::draftDocumentV1();

        $missing = $base;
        unset($missing['education']);
        $extra = $base + ['unexpected' => 'x'];
        $reordered = $base;
        $reordered['languages'] = ['en', 'fil'];
        $typed = $base;
        $typed['skills'][0] = 1;
        $nullVersusEmpty = $base;
        $nullVersusEmpty['introduction'] = '';
        $shorter = $base;
        array_pop($shorter['portfolio_links']);
        $accent = $base;
        $accent['skills'][2] = 'Espanol';

        $encode = fn (array $d) => json_encode($d, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $asObject = $encode($base);
        $asObject = str_replace('"languages":["fil","en"]', '"languages":{"0":"fil","1":"en"}', $asObject);

        return [
            'missing key' => [$encode($missing)],
            'extra key' => [$encode($extra)],
            'reordered list' => [$encode($reordered)],
            'string versus integer' => [$encode($typed)],
            'null versus empty string' => [$encode($nullVersusEmpty)],
            'shorter list' => [$encode($shorter)],
            'accent removed' => [$encode($accent)],
            'list versus object' => [$asObject],
        ];
    }

    /**
     * The comparison is not vacuous: each semantic change to the stored document is detected after the round trip.
     */
    #[DataProvider('semanticallyDifferentDocuments')]
    public function test_the_round_trip_comparison_detects_semantic_differences(string $different): void
    {
        $json = json_encode(self::draftDocumentV1(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->insertDraftWithData($json);
        $raw = (string) DB::table('coach_onboarding_drafts')->value('data');

        $this->assertNull(self::jsonDifference(json_decode($json), json_decode($raw)));
        $this->assertNotNull(self::jsonDifference(json_decode($different), json_decode($raw)),
            'A semantically different document must not compare equal.');
    }

    public function test_invalid_json_is_rejected_by_the_column(): void
    {
        $this->expectException(QueryException::class);
        $this->insertDraftWithData('{"headline": "unterminated"');
    }

    public function test_coach_profiles_portfolio_links_json_round_trip(): void
    {
        $userId = $this->insertUser();
        $links = ['https://example.com/work', 'https://example.com/ñ?a=1&b=2', 'https://example.org/'];

        DB::table('coach_profiles')->insert([
            'user_id' => $userId,
            'headline' => 'Tutor',
            'introduction' => 'Introduction.',
            'portfolio_links' => json_encode($links, JSON_UNESCAPED_UNICODE),
            'participation_status' => 'active',
            'activation_basis' => 'development',
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $raw = (string) DB::table('coach_profiles')->value('portfolio_links');

        $this->assertJsonSemanticallyEqual(json_encode($links), $raw, 'portfolio_links must round-trip exactly.');
        $this->assertSame($links, json_decode($raw, true), 'Order and values are preserved.');
    }

    public function test_coach_profiles_empty_portfolio_links_stays_an_empty_list(): void
    {
        $userId = $this->insertUser();
        DB::table('coach_profiles')->insert([
            'user_id' => $userId,
            'headline' => 'Tutor',
            'introduction' => 'Introduction.',
            'portfolio_links' => '[]',
            'participation_status' => 'active',
            'activation_basis' => 'development',
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertJsonSemanticallyEqual('[]', (string) DB::table('coach_profiles')->value('portfolio_links'),
            'An empty list must not become an object or null.');
    }

    // ─── RESTRICT on coach_photos deletions ───────────────────────────────────

    public function test_coach_photo_delete_blocked_when_referenced_by_coach_profile(): void
    {
        $userId = $this->insertUser();
        $photoId = $this->insertPhoto($userId, '01JGEABC1234567890ABCDEFMJ', 'coach/photo.jpg');
        $this->insertProfile($userId, $photoId);

        // coach_profiles.photo_id uses RESTRICT; deleting the photo must be blocked.
        try {
            DB::table('coach_photos')->where('id', $photoId)->delete();
            $this->fail('Expected QueryException for RESTRICT FK violation on coach_profiles.photo_id.');
        } catch (QueryException $e) {
            // Photo must still exist.
            $this->assertSame(1, DB::table('coach_photos')->count());
        }
    }

    public function test_coach_photo_delete_blocked_when_referenced_by_draft(): void
    {
        $userId = $this->insertUser();
        $photoId = $this->insertPhoto($userId, '01JGEABC1234567890ABCDEFMJ', 'coach/photo.jpg');
        $this->insertDraft($userId, $photoId);

        // coach_onboarding_drafts.photo_id uses RESTRICT.
        try {
            DB::table('coach_photos')->where('id', $photoId)->delete();
            $this->fail('Expected QueryException for RESTRICT FK violation on coach_onboarding_drafts.photo_id.');
        } catch (QueryException $e) {
            $this->assertSame(1, DB::table('coach_photos')->count());
        }
    }

    public function test_unreferenced_coach_photo_can_be_deleted(): void
    {
        $userId = $this->insertUser();
        $photoId = $this->insertPhoto($userId, '01JGEABC1234567890ABCDEFMJ', 'coach/photo.jpg');

        // No coach_profile or draft references this photo.
        DB::table('coach_photos')->where('id', $photoId)->delete();

        $this->assertSame(0, DB::table('coach_photos')->count());
    }
}
