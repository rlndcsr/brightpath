<?php

namespace Tests\Unit\Coach;

use App\Coach\Photos\CoachPhotoDirectory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PhotoDirectoryFixtures;
use Tests\TestCase;

/**
 * C-1 / R10 — CoachPhotoDirectory safety and listing.
 * Written test-first (T020); implementation follows in T021.
 */
class CoachPhotoDirectoryTest extends TestCase
{
    use PhotoDirectoryFixtures;

    // A valid 26-char Crockford base32 ULID for each format.
    private const ULID_A = '01JGEABC1234567890ABCDEFMJ';

    private const ULID_B = '01JGEABC1234567890ABCDEFMK';

    private string $testRoot;

    /** @var list<string> */
    private array $extraDirs = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->testRoot = rtrim(
            str_replace(['/', '\\'], DIRECTORY_SEPARATOR, storage_path('framework/testing/disks/coach_photos')),
            DIRECTORY_SEPARATOR,
        );
        $this->wipeDir($this->testRoot);
        // Ensure the parent directory exists so mkdir($this->testRoot) can succeed later.
        @mkdir(dirname($this->testRoot), 0755, true);
    }

    protected function tearDown(): void
    {
        $this->wipeDir($this->testRoot);
        foreach ($this->extraDirs as $dir) {
            $this->wipeDir($dir);
        }
        parent::tearDown();
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function wipeDir(string $path): void
    {
        $this->removeFixturePath($path);
    }

    private function useMySqlTestingIdentity(string $database = 'brightpath_test'): void
    {
        // In-memory configuration only; no connection is opened.
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.driver' => 'mysql',
            'database.connections.mysql.database' => $database,
        ]);
    }

    private function mkRoot(): void
    {
        @mkdir($this->testRoot, 0755, true);
    }

    private function writeMarker(string $dir, array $override = []): void
    {
        $data = array_merge([
            'purpose' => 'coach-photos',
            'kind' => CoachPhotoDirectory::TESTING_SQLITE,
            'database' => ':memory:',
        ], $override);
        file_put_contents(
            $dir.DIRECTORY_SEPARATOR.'.brightpath-coach-photos.json',
            json_encode($data),
        );
    }

    private function mkTempDir(): string
    {
        $path = storage_path('framework/testing/unit_bpd_'.bin2hex(random_bytes(4)));
        mkdir($path, 0755, true);
        $this->extraDirs[] = $path;

        return $path;
    }

    private function directory(): CoachPhotoDirectory
    {
        return CoachPhotoDirectory::forEnvironment();
    }

    // ─── forEnvironment() ────────────────────────────────────────────────────

    public function test_resolves_testing_kind_and_root_in_testing_environment(): void
    {
        $dir = $this->directory();
        $this->assertSame(CoachPhotoDirectory::TESTING_SQLITE, $dir->kind);
        $this->assertSame($this->testRoot, $dir->root);
    }

    // ─── assertSafe(): auto-initialize (empty / missing root) ────────────────

    public function test_creates_root_and_marker_when_root_does_not_exist(): void
    {
        // setUp() already removed the dir; call assertSafe() without creating it.
        $this->directory()->assertSafe();

        $this->assertDirectoryExists($this->testRoot);
        $markerPath = $this->testRoot.DIRECTORY_SEPARATOR.'.brightpath-coach-photos.json';
        $this->assertFileExists($markerPath);
        $decoded = json_decode(file_get_contents($markerPath), true);
        $this->assertSame('coach-photos', $decoded['purpose']);
        $this->assertSame(CoachPhotoDirectory::TESTING_SQLITE, $decoded['kind']);
    }

    public function test_creates_marker_for_existing_empty_root(): void
    {
        $this->mkRoot(); // dir exists but has no marker

        $this->directory()->assertSafe();

        $this->assertFileExists($this->testRoot.DIRECTORY_SEPARATOR.'.brightpath-coach-photos.json');
    }

    public function test_valid_root_with_existing_marker_passes(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);

        $this->directory()->assertSafe(); // Must not throw.

        $this->assertTrue(true);
    }

    // ─── assertSafe(): marker failures ───────────────────────────────────────

    public function test_refuses_non_empty_root_with_missing_marker(): void
    {
        $this->mkRoot();
        file_put_contents($this->testRoot.DIRECTORY_SEPARATOR.'decoy.txt', 'x');

        $this->expectException(\RuntimeException::class);
        $this->directory()->assertSafe();
    }

    public function test_refuses_malformed_marker_json(): void
    {
        $this->mkRoot();
        file_put_contents(
            $this->testRoot.DIRECTORY_SEPARATOR.'.brightpath-coach-photos.json',
            '{not:json]',
        );

        $this->expectException(\RuntimeException::class);
        $this->directory()->assertSafe();
    }

    public function test_refuses_marker_with_wrong_kind(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot, ['kind' => 'development']);

        $this->expectException(\RuntimeException::class);
        $this->directory()->assertSafe();
    }

    public function test_refuses_marker_with_wrong_database(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot, ['database' => 'brightpath_dev']);

        $this->expectException(\RuntimeException::class);
        $this->directory()->assertSafe();
    }

    public function test_refuses_marker_with_wrong_purpose(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot, ['purpose' => 'wrong-purpose']);

        $this->expectException(\RuntimeException::class);
        $this->directory()->assertSafe();
    }

    public function test_refuses_marker_missing_required_fields(): void
    {
        $this->mkRoot();
        file_put_contents(
            $this->testRoot.DIRECTORY_SEPARATOR.'.brightpath-coach-photos.json',
            json_encode(['purpose' => 'coach-photos']), // missing kind and database
        );

        $this->expectException(\RuntimeException::class);
        $this->directory()->assertSafe();
    }

    // ─── assertSafe(): decoy survival ────────────────────────────────────────

    public function test_decoy_files_survive_assert_safe(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);
        file_put_contents($this->testRoot.DIRECTORY_SEPARATOR.'decoy.txt', 'decoy');
        file_put_contents($this->testRoot.DIRECTORY_SEPARATOR.self::ULID_A.'.jpg', 'img');

        $this->directory()->assertSafe();

        $this->assertFileExists($this->testRoot.DIRECTORY_SEPARATOR.'decoy.txt');
        $this->assertFileExists($this->testRoot.DIRECTORY_SEPARATOR.self::ULID_A.'.jpg');
    }

    // ─── assertSafe(): root is a symlink ─────────────────────────────────────

    public function test_refuses_root_that_is_a_symlink(): void
    {
        $real = $this->mkTempDir();
        $this->writeMarker($real);
        file_put_contents($real.DIRECTORY_SEPARATOR.self::ULID_A.'.jpg', 'decoy');
        $this->makeSymlinkOrSkip($real, $this->testRoot);

        try {
            $this->directory()->assertSafe();
            $this->fail('A symlinked root must be refused.');
        } catch (\RuntimeException) {
            $this->assertFileExists($real.DIRECTORY_SEPARATOR.self::ULID_A.'.jpg');
        }
    }

    public function test_refuses_root_that_is_a_junction_and_deletes_nothing(): void
    {
        $real = $this->mkTempDir();
        $this->writeMarker($real);
        $decoy = $real.DIRECTORY_SEPARATOR.self::ULID_A.'.jpg';
        file_put_contents($decoy, 'decoy');
        $this->makeJunctionOrSkip($this->testRoot, $real);

        try {
            $this->directory()->assertSafe();
            $this->fail('A junction root must be refused.');
        } catch (\RuntimeException) {
            // expected
        }
        try {
            $this->directory()->deleteFile(self::ULID_A.'.jpg');
            $this->fail('Deletion through a junction root must be refused.');
        } catch (\RuntimeException) {
            // expected
        }
        $this->assertFileExists($decoy, 'Nothing behind a junction root is deleted.');
        $this->assertTrue(CoachPhotoDirectory::isLinkOrReparsePoint($this->testRoot), 'The junction itself survives.');
    }

    // ─── assertSafe(): environment refusals ──────────────────────────────────

    public function test_refuses_production_environment(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(\RuntimeException::class);
        CoachPhotoDirectory::forEnvironment()->assertSafe();
    }

    public function test_refuses_staging_environment(): void
    {
        $this->app['env'] = 'staging';

        $this->expectException(\RuntimeException::class);
        CoachPhotoDirectory::forEnvironment()->assertSafe();
    }

    // ─── assertRootNotDangerous(): dangerous location refusals ───────────────

    public function test_refuses_storage_app_private_as_root(): void
    {
        $this->expectException(\RuntimeException::class);
        CoachPhotoDirectory::assertRootNotDangerous(storage_path('app/private'));
    }

    public function test_refuses_storage_app_as_root(): void
    {
        $this->expectException(\RuntimeException::class);
        CoachPhotoDirectory::assertRootNotDangerous(storage_path('app'));
    }

    public function test_refuses_storage_path_as_root(): void
    {
        $this->expectException(\RuntimeException::class);
        CoachPhotoDirectory::assertRootNotDangerous(storage_path());
    }

    public function test_refuses_storage_app_public_as_root(): void
    {
        $this->expectException(\RuntimeException::class);
        CoachPhotoDirectory::assertRootNotDangerous(storage_path('app/public'));
    }

    public function test_refuses_base_path_as_root(): void
    {
        $this->expectException(\RuntimeException::class);
        CoachPhotoDirectory::assertRootNotDangerous(base_path());
    }

    public function test_refuses_repository_root_as_root(): void
    {
        // base_path('..') is one level above the backend directory = the repo root.
        $repoRoot = realpath(base_path('..'));
        $this->assertNotFalse($repoRoot);
        $this->expectException(\RuntimeException::class);
        CoachPhotoDirectory::assertRootNotDangerous($repoRoot);
    }

    public function test_refuses_path_outside_storage(): void
    {
        $outside = realpath(sys_get_temp_dir());
        $this->assertNotFalse($outside);
        $this->expectException(\RuntimeException::class);
        CoachPhotoDirectory::assertRootNotDangerous($outside);
    }

    // ─── isValidFilename() ───────────────────────────────────────────────────

    public function test_valid_ulid_jpg_filename(): void
    {
        $this->assertTrue(CoachPhotoDirectory::isValidFilename(self::ULID_A.'.jpg'));
    }

    public function test_valid_ulid_png_filename(): void
    {
        $this->assertTrue(CoachPhotoDirectory::isValidFilename(self::ULID_A.'.png'));
    }

    public function test_valid_ulid_webp_filename(): void
    {
        $this->assertTrue(CoachPhotoDirectory::isValidFilename(self::ULID_A.'.webp'));
    }

    public function test_rejects_ulid_too_short(): void
    {
        $this->assertFalse(CoachPhotoDirectory::isValidFilename('01JGEABC.jpg'));
    }

    public function test_rejects_ulid_too_long(): void
    {
        // 27 chars before the extension.
        $this->assertFalse(CoachPhotoDirectory::isValidFilename('01JGEABC1234567890ABCDEFMJX.jpg'));
    }

    public function test_rejects_ulid_with_invalid_crockford_chars(): void
    {
        // 'I' is excluded from Crockford base32 (chars 24–25 = "IM").
        $this->assertFalse(CoachPhotoDirectory::isValidFilename('01JGEABC1234567890ABCDEFIM.jpg'));
    }

    public function test_rejects_lowercase_ulid(): void
    {
        $lower = strtolower(self::ULID_A);
        $this->assertFalse(CoachPhotoDirectory::isValidFilename("{$lower}.jpg"));
    }

    public function test_rejects_non_image_extension(): void
    {
        $this->assertFalse(CoachPhotoDirectory::isValidFilename(self::ULID_A.'.gif'));
    }

    public function test_rejects_marker_filename(): void
    {
        $this->assertFalse(CoachPhotoDirectory::isValidFilename('.brightpath-coach-photos.json'));
    }

    public function test_rejects_path_with_directory_separator(): void
    {
        $this->assertFalse(CoachPhotoDirectory::isValidFilename('subdir/'.self::ULID_A.'.jpg'));
    }

    public function test_rejects_path_traversal(): void
    {
        $this->assertFalse(CoachPhotoDirectory::isValidFilename('../'.self::ULID_A.'.jpg'));
    }

    public function test_rejects_empty_string(): void
    {
        $this->assertFalse(CoachPhotoDirectory::isValidFilename(''));
    }

    // ─── path(): full-path construction ──────────────────────────────────────

    public function test_path_returns_absolute_path_for_valid_filename(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);
        $dir = $this->directory();
        $expected = $this->testRoot.DIRECTORY_SEPARATOR.self::ULID_A.'.jpg';

        $this->assertSame($expected, $dir->path(self::ULID_A.'.jpg'));
    }

    public function test_path_rejects_traversal_in_filename(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);

        $this->expectException(\InvalidArgumentException::class);
        $this->directory()->path('../../../etc/passwd.jpg');
    }

    public function test_path_rejects_subdirectory_in_filename(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);

        $this->expectException(\InvalidArgumentException::class);
        $this->directory()->path('subdir/'.self::ULID_A.'.jpg');
    }

    public function test_path_rejects_non_ulid_filename(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);

        $this->expectException(\InvalidArgumentException::class);
        $this->directory()->path('not-a-ulid.jpg');
    }

    // ─── listMatchingFiles() ─────────────────────────────────────────────────

    public function test_lists_only_matching_ulid_files(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);
        file_put_contents($this->testRoot.DIRECTORY_SEPARATOR.self::ULID_A.'.jpg', 'img');
        file_put_contents($this->testRoot.DIRECTORY_SEPARATOR.self::ULID_B.'.png', 'img');
        file_put_contents($this->testRoot.DIRECTORY_SEPARATOR.'decoy.txt', 'decoy');
        file_put_contents($this->testRoot.DIRECTORY_SEPARATOR.'not-a-ulid.jpg', 'decoy');

        $files = $this->directory()->listMatchingFiles();

        $this->assertContains(self::ULID_A.'.jpg', $files);
        $this->assertContains(self::ULID_B.'.png', $files);
        $this->assertNotContains('decoy.txt', $files);
        $this->assertNotContains('not-a-ulid.jpg', $files);
        $this->assertNotContains('.brightpath-coach-photos.json', $files);
        $this->assertCount(2, $files);
    }

    public function test_decoy_files_survive_listing(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);
        $decoys = ['decoy.txt', 'not-a-ulid.jpg'];
        foreach ($decoys as $name) {
            file_put_contents($this->testRoot.DIRECTORY_SEPARATOR.$name, 'decoy');
        }

        $this->directory()->listMatchingFiles();

        foreach ($decoys as $name) {
            $this->assertFileExists($this->testRoot.DIRECTORY_SEPARATOR.$name, "Decoy '{$name}' was deleted");
        }
    }

    public function test_marker_file_survives_listing(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);

        $this->directory()->listMatchingFiles();

        $this->assertFileExists($this->testRoot.DIRECTORY_SEPARATOR.'.brightpath-coach-photos.json');
    }

    public function test_subdirectory_not_listed_or_deleted(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);
        $subdir = $this->testRoot.DIRECTORY_SEPARATOR.'subdir';
        mkdir($subdir, 0755);
        // A matching ULID filename inside the subdirectory must not appear in the listing.
        file_put_contents($subdir.DIRECTORY_SEPARATOR.self::ULID_A.'.jpg', 'inside');

        $files = $this->directory()->listMatchingFiles();

        $this->assertNotContains(self::ULID_A.'.jpg', $files);
        $this->assertNotContains('subdir', $files);
        $this->assertDirectoryExists($subdir);
        $this->assertFileExists($subdir.DIRECTORY_SEPARATOR.self::ULID_A.'.jpg');
    }

    public function test_no_recursion_in_listing(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);
        $deep = $this->testRoot.DIRECTORY_SEPARATOR.'a'.DIRECTORY_SEPARATOR.'b';
        mkdir($deep, 0755, true);
        file_put_contents($deep.DIRECTORY_SEPARATOR.self::ULID_A.'.webp', 'deep');

        $files = $this->directory()->listMatchingFiles();

        $this->assertNotContains(self::ULID_A.'.webp', $files);
        $this->assertDirectoryExists($deep);
    }

    // ─── Links and junctions with matching names (M6) ─────────────────────────

    public function test_symlink_with_matching_name_is_not_listed_or_deleted(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);
        $target = $this->mkTempDir().DIRECTORY_SEPARATOR.self::ULID_A.'.jpg';
        file_put_contents($target, 'img');
        $link = $this->testRoot.DIRECTORY_SEPARATOR.self::ULID_A.'.jpg';
        $this->makeSymlinkOrSkip($target, $link);

        $this->assertNotContains(self::ULID_A.'.jpg', $this->directory()->listMatchingFiles());
        try {
            $this->directory()->deleteFile(self::ULID_A.'.jpg');
            $this->fail('A symlink with a matching name must be refused.');
        } catch (\RuntimeException) {
            // expected
        }
        $this->assertTrue(is_link($link), 'The symlink must be skipped, not removed.');
        $this->assertFileExists($target);
    }

    public function test_junction_with_matching_name_is_not_listed_or_deleted(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);
        $outside = $this->mkTempDir();
        $outsideFile = $outside.DIRECTORY_SEPARATOR.'keep.jpg';
        file_put_contents($outsideFile, 'outside');
        $link = $this->testRoot.DIRECTORY_SEPARATOR.self::ULID_A.'.jpg';
        $this->makeJunctionOrSkip($link, $outside);

        $this->assertNotContains(self::ULID_A.'.jpg', $this->directory()->listMatchingFiles());
        try {
            $this->directory()->deleteFile(self::ULID_A.'.jpg');
            $this->fail('A junction with a matching name must be refused.');
        } catch (\RuntimeException) {
            // expected
        }
        $this->assertTrue(CoachPhotoDirectory::isLinkOrReparsePoint($link), 'The junction must survive.');
        $this->assertFileExists($outsideFile, 'The junction target must survive.');
    }

    public function test_junction_subdirectory_is_not_listed_or_entered(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);
        $outside = $this->mkTempDir();
        file_put_contents($outside.DIRECTORY_SEPARATOR.self::ULID_B.'.jpg', 'outside');
        $link = $this->testRoot.DIRECTORY_SEPARATOR.'junction_subdir';
        $this->makeJunctionOrSkip($link, $outside);

        $files = $this->directory()->listMatchingFiles();

        $this->assertNotContains('junction_subdir', $files);
        $this->assertNotContains(self::ULID_B.'.jpg', $files, 'Listing never descends into a junction.');
        $this->assertFileExists($outside.DIRECTORY_SEPARATOR.self::ULID_B.'.jpg');
    }

    // ─── Suite identities and separate roots (B1) ─────────────────────────────

    public function test_sqlite_suite_identity_resolves_the_sqlite_root(): void
    {
        $dir = $this->directory();

        $this->assertSame(CoachPhotoDirectory::TESTING_SQLITE, $dir->kind);
        $this->assertSame($this->testRoot, $dir->root);
    }

    public function test_mysql_suite_identity_resolves_a_separate_fixed_root(): void
    {
        $this->useMySqlTestingIdentity();
        $dir = $this->directory();

        $this->assertSame(CoachPhotoDirectory::TESTING_MYSQL, $dir->kind);
        $this->assertSame(
            str_replace(['/', '\\'], DIRECTORY_SEPARATOR, storage_path('framework/testing/disks/coach_photos_mysql')),
            $dir->root,
        );
        $this->assertNotSame($this->testRoot, $dir->root);
        // Neither root contains the other.
        $this->assertFalse(str_starts_with(strtolower($dir->root.DIRECTORY_SEPARATOR), strtolower($this->testRoot.DIRECTORY_SEPARATOR)));
        $this->assertFalse(str_starts_with(strtolower($this->testRoot.DIRECTORY_SEPARATOR), strtolower($dir->root.DIRECTORY_SEPARATOR)));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: mixed}>
     */
    public static function unapprovedTestingIdentities(): array
    {
        return [
            'mysql development database' => ['mysql', 'mysql', 'brightpath_dev'],
            'mysql production-like database' => ['mysql', 'mysql', 'brightpath'],
            'arbitrary _test suffix' => ['mysql', 'mysql', 'other_test'],
            'browser-test database' => ['mysql', 'mysql', 'brightpath_browser_test'],
            'differently cased name' => ['mysql', 'mysql', 'BrightPath_Test'],
            'upper-case name' => ['mysql', 'mysql', 'BRIGHTPATH_TEST'],
            'name with trailing space' => ['mysql', 'mysql', 'brightpath_test '],
            'mysql connection with pgsql driver' => ['mysql', 'pgsql', 'brightpath_test'],
            'mariadb connection' => ['mariadb', 'mariadb', 'brightpath_test'],
            'sqlite file database' => ['sqlite', 'sqlite', 'database.sqlite'],
            'sqlite connection named for brightpath_test' => ['sqlite', 'sqlite', 'brightpath_test'],
            'sqlite memory upper-case' => ['sqlite', 'sqlite', ':MEMORY:'],
            'missing database' => ['mysql', 'mysql', null],
        ];
    }

    #[DataProvider('unapprovedTestingIdentities')]
    public function test_refuses_unapproved_testing_identities(string $connection, string $driver, mixed $database): void
    {
        config([
            'database.default' => $connection,
            "database.connections.{$connection}.driver" => $driver,
            "database.connections.{$connection}.database" => $database,
        ]);

        $this->expectException(\RuntimeException::class);
        CoachPhotoDirectory::forEnvironment();
    }

    public function test_testing_kind_recognizes_only_the_two_exact_identities(): void
    {
        $this->assertSame(CoachPhotoDirectory::TESTING_SQLITE, CoachPhotoDirectory::testingKind('sqlite', 'sqlite', ':memory:'));
        $this->assertSame(CoachPhotoDirectory::TESTING_MYSQL, CoachPhotoDirectory::testingKind('mysql', 'mysql', 'brightpath_test'));
        $this->assertNull(CoachPhotoDirectory::testingKind('sqlite', 'mysql', ':memory:'));
        $this->assertNull(CoachPhotoDirectory::testingKind('mysql', 'sqlite', 'brightpath_test'));
        $this->assertNull(CoachPhotoDirectory::testingKind(null, null, null));
    }

    public function test_legacy_shared_marker_claimed_by_mysql_is_refused_and_not_rewritten(): void
    {
        // The exact state left by the former shared-root design: the SQLite root claimed by brightpath_test.
        $this->mkRoot();
        $this->writeMarker($this->testRoot, ['kind' => 'testing', 'database' => 'brightpath_test']);
        $this->assertMarkerRefusedAndUnchanged();
    }

    public function test_mysql_suite_marker_in_the_sqlite_root_is_refused_and_not_rewritten(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot, ['kind' => CoachPhotoDirectory::TESTING_MYSQL, 'database' => 'brightpath_test']);
        $this->assertMarkerRefusedAndUnchanged();
    }

    public function test_sqlite_kind_marker_with_the_mysql_database_is_refused_and_not_rewritten(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot, ['database' => 'brightpath_test']);
        $this->assertMarkerRefusedAndUnchanged();
    }

    public function test_marker_database_comparison_is_case_sensitive_and_strictly_typed(): void
    {
        foreach ([':MEMORY:', ' :memory:', ['x'], 0] as $database) {
            $this->wipeDir($this->testRoot);
            $this->mkRoot();
            $this->writeMarker($this->testRoot, ['database' => $database]);
            $this->assertMarkerRefusedAndUnchanged();
        }
    }

    public function test_marker_that_is_a_directory_is_refused(): void
    {
        $this->mkRoot();
        mkdir($this->testRoot.DIRECTORY_SEPARATOR.CoachPhotoDirectory::MARKER_NAME);

        $this->expectException(\RuntimeException::class);
        $this->directory()->assertSafe();
    }

    public function test_root_that_is_a_regular_file_is_refused(): void
    {
        file_put_contents($this->testRoot, 'not a directory');

        $this->expectException(\RuntimeException::class);
        $this->directory()->assertSafe();
    }

    public function test_the_common_parent_of_both_suite_roots_is_refused(): void
    {
        $this->expectException(\RuntimeException::class);
        CoachPhotoDirectory::assertRootNotDangerous(storage_path('framework/testing/disks'));
    }

    public function test_both_suite_roots_pass_the_dangerous_location_checks(): void
    {
        CoachPhotoDirectory::assertRootNotDangerous(storage_path('framework/testing/disks/coach_photos'));
        CoachPhotoDirectory::assertRootNotDangerous(storage_path('framework/testing/disks/coach_photos_mysql'));
        $this->addToAssertionCount(2);
    }

    private function assertMarkerRefusedAndUnchanged(): void
    {
        $markerPath = $this->testRoot.DIRECTORY_SEPARATOR.CoachPhotoDirectory::MARKER_NAME;
        $decoy = $this->testRoot.DIRECTORY_SEPARATOR.self::ULID_A.'.jpg';
        file_put_contents($decoy, 'other suite file');
        $before = file_get_contents($markerPath);

        try {
            $this->directory()->assertSafe();
            $this->fail('A marker for another identity must be refused.');
        } catch (\RuntimeException) {
            // expected
        }

        $this->assertSame($before, file_get_contents($markerPath), 'A mismatched marker is never refreshed or adopted.');
        $this->assertFileExists($decoy, 'Nothing in a mismatched root is deleted.');
        unlink($decoy);
    }

    // ─── deleteFile(): file-level checks immediately before deletion (B4) ─────

    public function test_delete_file_removes_a_regular_generated_file(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);
        $file = $this->testRoot.DIRECTORY_SEPARATOR.self::ULID_A.'.jpg';
        file_put_contents($file, 'img');

        $this->assertTrue($this->directory()->deleteFile(self::ULID_A.'.jpg'));
        $this->assertFileDoesNotExist($file);
        $this->assertFileExists($this->testRoot.DIRECTORY_SEPARATOR.CoachPhotoDirectory::MARKER_NAME);
    }

    public function test_delete_file_reports_confirmed_absence(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);

        $this->assertFalse($this->directory()->deleteFile(self::ULID_A.'.jpg'));
    }

    public function test_delete_file_refuses_invalid_names_including_the_marker(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);
        $dir = $this->directory();

        foreach ([CoachPhotoDirectory::MARKER_NAME, '..'.DIRECTORY_SEPARATOR.self::ULID_A.'.jpg', strtolower(self::ULID_A).'.jpg', 'decoy.txt'] as $name) {
            try {
                $dir->deleteFile($name);
                $this->fail("Name '{$name}' must be refused.");
            } catch (\InvalidArgumentException) {
                // expected
            }
        }
        $this->assertFileExists($this->testRoot.DIRECTORY_SEPARATOR.CoachPhotoDirectory::MARKER_NAME);
    }

    public function test_delete_file_refuses_a_directory_with_a_matching_name(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);
        $sub = $this->testRoot.DIRECTORY_SEPARATOR.self::ULID_A.'.jpg';
        mkdir($sub);
        file_put_contents($sub.DIRECTORY_SEPARATOR.'inner.jpg', 'inner');

        try {
            $this->directory()->deleteFile(self::ULID_A.'.jpg');
            $this->fail('A directory must never be deleted.');
        } catch (\RuntimeException) {
            // expected
        }
        $this->assertDirectoryExists($sub);
        $this->assertFileExists($sub.DIRECTORY_SEPARATOR.'inner.jpg');
    }

    public function test_delete_file_reports_a_failed_deletion_and_keeps_the_file(): void
    {
        $this->mkRoot();
        $this->writeMarker($this->testRoot);
        $file = $this->testRoot.DIRECTORY_SEPARATOR.self::ULID_A.'.jpg';
        file_put_contents($file, 'img');
        $this->makeUndeletableOrSkip($file);

        try {
            $this->directory()->deleteFile(self::ULID_A.'.jpg');
            $this->fail('A failed deletion must throw.');
        } catch (\RuntimeException) {
            $this->assertFileExists($file);
        } finally {
            $this->restoreDeletable($file);
        }
    }
}
