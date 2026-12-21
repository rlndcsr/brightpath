<?php

namespace App\Coach\Photos;

/**
 * Encapsulates the fixed per-kind photo root with fails-closed safety checks.
 * The root is never free-form configuration (C-1, R10).
 *
 * assertSafe() must pass before any write or delete operation.
 * Re-validate at the start of every purge, sweep and reset batch.
 */
final class CoachPhotoDirectory
{
    public const MARKER_NAME = '.brightpath-coach-photos.json';

    private const MARKER_PURPOSE = 'coach-photos';

    private const FILENAME_PATTERN = '/^[0-9A-HJKMNP-TV-Z]{26}\.(jpg|png|webp)$/';

    public readonly string $root;

    public readonly string $kind;

    private readonly string $database;

    private function __construct(string $root, string $kind, string $database)
    {
        $this->root = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $root), DIRECTORY_SEPARATOR);
        $this->kind = $kind;
        $this->database = $database;
    }

    // ─── Factory ──────────────────────────────────────────────────────────────

    /**
     * The two automated-test identities. Each owns its own fixed root and marker, so neither suite can adopt,
     * refresh or clean the other's directory (research R10, C-1). Matching is exact and case-sensitive on the
     * default connection name, its driver and its database; nothing else is recognized in the testing environment.
     */
    public const TESTING_SQLITE = 'testing-sqlite';

    public const TESTING_MYSQL = 'testing-mysql';

    private const KIND_ROOTS = [
        self::TESTING_SQLITE => 'framework/testing/disks/coach_photos',
        self::TESTING_MYSQL => 'framework/testing/disks/coach_photos_mysql',
        'browser-test' => 'app/browser-test/coach-photos',
        'development' => 'app/coach-photos',
    ];

    /**
     * Derive the photo directory from the current environment and database identity.
     * Throws for production, all unknown environments and any unrecognized testing identity.
     */
    public static function forEnvironment(): self
    {
        $env = app()->environment();
        $connection = config('database.default');
        $driver = is_string($connection) ? config("database.connections.{$connection}.driver") : null;
        $db = is_string($connection) ? config("database.connections.{$connection}.database") : null;

        if ($env === 'testing') {
            $kind = self::testingKind($connection, $driver, $db);
            if ($kind === null) {
                throw new \RuntimeException(
                    'Coach photo directory refuses an unrecognized testing database identity.'
                );
            }

            return new self(self::kindRoot($kind), $kind, (string) $db);
        }

        if ($env === 'local') {
            $isBrowserTest = (bool) env('BRIGHTPATH_BROWSER_TEST', false)
                || config('app.brightpath_browser_test', false);

            if ($isBrowserTest && $db === 'brightpath_browser_test') {
                return new self(self::kindRoot('browser-test'), 'browser-test', (string) $db);
            }

            return new self(self::kindRoot('development'), 'development', (string) $db);
        }

        // production, staging, and anything else: refused until UD-8.
        throw new \RuntimeException(
            "Coach photo directory is not configured for environment '{$env}'."
        );
    }

    /**
     * The testing kind for an exact (connection, driver, database) identity, or null when it is not approved:
     * the SQLite in-memory suite (phpunit.xml) or the dedicated brightpath_test MySQL suite (phpunit.mysql.xml).
     */
    public static function testingKind(mixed $connection, mixed $driver, mixed $database): ?string
    {
        if ($connection === 'sqlite' && $driver === 'sqlite' && $database === ':memory:') {
            return self::TESTING_SQLITE;
        }
        if ($connection === 'mysql' && $driver === 'mysql' && $database === 'brightpath_test') {
            return self::TESTING_MYSQL;
        }

        return null;
    }

    /**
     * Create a SQLite-testing-kind directory at an arbitrary root without calling assertSafe().
     * Use ONLY in tests that need to inject an unwritable or artificial path; assertSafe() refuses any root
     * other than the kind's fixed root. Never use in production code.
     */
    public static function forTest(string $root): self
    {
        return new self($root, self::TESTING_SQLITE, ':memory:');
    }

    private static function kindRoot(string $kind): string
    {
        return storage_path(self::KIND_ROOTS[$kind]);
    }

    // ─── Safety validation ────────────────────────────────────────────────────

    /**
     * Validate that this directory is safe to use.
     * Fails closed: throws \RuntimeException on any check failure.
     * Creates the root and marker when the root does not yet exist or is empty.
     */
    public function assertSafe(): void
    {
        // 1. Root must not be a symlink, junction or other reparse point.
        if (self::isLinkOrReparsePoint($this->root)) {
            throw new \RuntimeException(
                'Coach photo root is a symbolic link or junction; refused.'
            );
        }

        // 2. Defense-in-depth: refuse dangerous locations (always, even if root-match passes).
        self::assertRootNotDangerous($this->root);

        // 3. An existing root must be a real directory whose canonical path is the root itself (no link or junction
        //    anywhere between storage/ and the root).
        clearstatcache(true, $this->root);
        if (file_exists($this->root)) {
            if (! is_dir($this->root)) {
                throw new \RuntimeException('Coach photo root exists but is not a directory; refused.');
            }
            $canonical = realpath($this->root);
            if ($canonical === false) {
                throw new \RuntimeException('Cannot resolve canonical path for coach photo root.');
            }
            if (! self::pathEq(rtrim($canonical, DIRECTORY_SEPARATOR), $this->root)) {
                throw new \RuntimeException(
                    'Coach photo root canonical path does not match (symlink in path?).'
                );
            }
        }

        // 4. Verify root matches the expected location for this kind.
        $this->assertRootMatchesKind();

        // 5. Create root + marker if needed; otherwise validate the existing marker.
        $this->ensureMarker();
    }

    /**
     * Defense-in-depth: refuse dangerous root locations regardless of kind.
     * Call assertSafe() in production code — this method is public for direct testing.
     *
     * @throws \RuntimeException
     */
    public static function assertRootNotDangerous(string $root): void
    {
        $root = self::norm($root);
        $storage = self::norm(storage_path());

        // Must be strictly under storage/ (not equal to it, not a parent of it).
        if (strtolower($root) === strtolower($storage)) {
            throw new \RuntimeException('Coach photo root cannot be storage/ itself.');
        }
        if (! str_starts_with(strtolower($root.DIRECTORY_SEPARATOR), strtolower($storage.DIRECTORY_SEPARATOR))) {
            throw new \RuntimeException('Coach photo root must be under storage/.');
        }

        // Filesystem roots (/, C:\, D:\, …).
        if (self::isFilesystemRoot($root)) {
            throw new \RuntimeException('Coach photo root cannot be a filesystem root.');
        }

        // Explicitly refused paths under storage.
        $explicit = [
            self::norm(storage_path()),
            self::norm(storage_path('app')),
            self::norm(storage_path('app/private')),
            self::norm(storage_path('app/public')),
        ];
        foreach ($explicit as $bad) {
            if (self::pathEq($root, $bad)) {
                throw new \RuntimeException("Coach photo root '{$root}' is a refused location.");
            }
            // Also refuse if root is a parent of a refused path ("root contains a refused location").
            if (self::isStrictDescendant($bad, $root)) {
                throw new \RuntimeException("Coach photo root '{$root}' contains a refused location.");
            }
        }

        // base_path() and repo root (base_path('..')).
        $basePaths = [base_path()];
        $repoRoot = realpath(base_path('..'));
        if ($repoRoot !== false) {
            $basePaths[] = $repoRoot;
        }
        foreach ($basePaths as $b) {
            $bNorm = self::norm($b);
            if (self::pathEq($root, $bNorm)) {
                throw new \RuntimeException('Coach photo root cannot be the application or repository root.');
            }
        }

        // Home directory.
        $home = $_SERVER['HOME'] ?? $_SERVER['USERPROFILE'] ?? null;
        if ($home !== null) {
            $homeNorm = self::norm($home);
            if (self::pathEq($root, $homeNorm)) {
                throw new \RuntimeException('Coach photo root cannot be the user home directory.');
            }
        }

        // Refuse a root that contains another environment kind's root as a subdirectory.
        $kindRoots = array_map(
            static fn (string $relative): string => self::norm(storage_path($relative)),
            array_values(self::KIND_ROOTS),
        );
        foreach ($kindRoots as $kr) {
            if (self::pathEq($root, $kr)) {
                continue; // exact match = this IS that kind's root; skip the ancestor check
            }
            if (self::isStrictDescendant($kr, $root)) {
                throw new \RuntimeException("Coach photo root '{$root}' contains another environment's root.");
            }
        }
    }

    // ─── File validation ──────────────────────────────────────────────────────

    /**
     * Return true if $filename is a valid ULID photo filename.
     * Checks the pattern ^[0-9A-HJKMNP-TV-Z]{26}\.(jpg|png|webp)$ (no path separators).
     */
    public static function isValidFilename(string $filename): bool
    {
        return preg_match(self::FILENAME_PATTERN, $filename) === 1;
    }

    // ─── Path construction ────────────────────────────────────────────────────

    /**
     * Return the absolute path for $filename inside this root.
     *
     * @throws \InvalidArgumentException if $filename is not a valid ULID photo filename.
     */
    public function path(string $filename): string
    {
        if (! self::isValidFilename($filename)) {
            throw new \InvalidArgumentException(
                "Invalid photo filename '{$filename}': must match {ULID}.{jpg|png|webp}."
            );
        }

        return $this->root.DIRECTORY_SEPARATOR.$filename;
    }

    // ─── File listing ─────────────────────────────────────────────────────────

    /**
     * List matching photo filenames (not full paths) directly in the root.
     * Skips subdirectories, symlinks, and non-matching names.
     * Returns an empty array when the root does not exist.
     */
    public function listMatchingFiles(): array
    {
        if (! is_dir($this->root)) {
            return [];
        }

        $entries = scandir($this->root, SCANDIR_SORT_NONE);
        if ($entries === false) {
            return [];
        }

        $results = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = $this->root.DIRECTORY_SEPARATOR.$entry;
            // Skip symlinks, junctions, and non-regular-file entries.
            if (self::isLinkOrReparsePoint($full) || ! is_file($full)) {
                continue;
            }
            if (self::isValidFilename($entry)) {
                $results[] = $entry;
            }
        }

        return $results;
    }

    // ─── Guarded deletion ─────────────────────────────────────────────────────

    /**
     * Delete one photo file after the file-level checks of research R10 step 5, run immediately before unlink().
     * The caller owns the database condition (a locked discarded, unreferenced row; or no row in any state) and must
     * have called assertSafe() for this batch. Never recursive; never deletes a directory, link or other entry.
     *
     * @return bool true when the file was deleted, false when it was confirmed absent.
     *
     * @throws \InvalidArgumentException when the filename is not a generated photo name.
     * @throws \RuntimeException when the entry is unsafe (link, junction, directory, other entry, outside the root)
     *                           or the deletion failed; nothing is deleted in that case.
     */
    public function deleteFile(string $filename): bool
    {
        $path = $this->path($filename); // validates the strict generated name

        clearstatcache(true, $path);
        if (self::isLinkOrReparsePoint($path)) {
            throw new \RuntimeException("Coach photo entry '{$filename}' is a link or junction; refused.");
        }
        if (! file_exists($path)) {
            return false; // Confirmed absent.
        }
        if (! is_file($path)) {
            throw new \RuntimeException("Coach photo entry '{$filename}' is not a regular file; refused.");
        }

        // The entry must be directly in the fixed root: realpath() of its parent, and of the entry itself, must equal
        // the fixed root path (never realpath() of the root, which would follow a junction or link), and the root
        // itself must not be a link or junction (R10 steps 2 and 5).
        if (self::isLinkOrReparsePoint($this->root)) {
            throw new \RuntimeException('Coach photo root is a symbolic link or junction; refused.');
        }
        $parent = realpath(dirname($path));
        $resolved = realpath($path);
        if ($parent === false || $resolved === false
            || ! self::pathEq(rtrim($parent, DIRECTORY_SEPARATOR), $this->root)
            || ! self::pathEq($resolved, $this->root.DIRECTORY_SEPARATOR.$filename)) {
            throw new \RuntimeException("Coach photo entry '{$filename}' is not directly in the root; refused.");
        }

        if (! @unlink($path)) {
            clearstatcache(true, $path);
            if (file_exists($path) || is_link($path)) {
                throw new \RuntimeException("Failed to delete coach photo file '{$filename}'.");
            }
        }

        return true;
    }

    // ─── Guarded read ─────────────────────────────────────────────────────────

    /**
     * Read one photo file for owner-only retrieval (contracts §5.2), with the same file-level checks as deleteFile():
     * a generated name, a regular file directly in the fixed root, and neither the root nor the entry a link or
     * junction. Never creates the root (unlike assertSafe()). Returns null when the file is absent or unsafe, so the
     * caller answers the generic 404; the caller logs the public ID only.
     *
     * @throws \InvalidArgumentException when the filename is not a generated photo name.
     */
    public function readFile(string $filename): ?string
    {
        $path = $this->path($filename); // validates the strict generated name

        clearstatcache(true, $path);
        if (self::isLinkOrReparsePoint($this->root) || self::isLinkOrReparsePoint($path) || ! is_file($path)) {
            return null;
        }

        $parent = realpath(dirname($path));
        $resolved = realpath($path);
        if ($parent === false || $resolved === false
            || ! self::pathEq(rtrim($parent, DIRECTORY_SEPARATOR), $this->root)
            || ! self::pathEq($resolved, $this->root.DIRECTORY_SEPARATOR.$filename)) {
            return null;
        }

        $bytes = @file_get_contents($path);

        return $bytes === false ? null : $bytes;
    }

    // ─── Internals ────────────────────────────────────────────────────────────

    private function assertRootMatchesKind(): void
    {
        $expected = isset(self::KIND_ROOTS[$this->kind])
            ? self::norm(storage_path(self::KIND_ROOTS[$this->kind]))
            : null;
        if ($expected === null || ! self::pathEq($this->root, $expected)) {
            throw new \RuntimeException(
                "Coach photo root does not match the expected location for kind '{$this->kind}'."
            );
        }
    }

    private function ensureMarker(): void
    {
        $markerPath = $this->root.DIRECTORY_SEPARATOR.self::MARKER_NAME;

        if (! is_dir($this->root)) {
            // Root does not exist: create it and write the marker.
            if (! @mkdir($this->root, 0755, true) && ! is_dir($this->root)) {
                throw new \RuntimeException("Cannot create coach photo root '{$this->root}'.");
            }
            $this->writeMarker($markerPath);

            return;
        }

        if (! file_exists($markerPath)) {
            // Dir exists: only auto-initialize when it is empty (safe to claim ownership).
            $entries = array_diff((array) scandir($this->root), ['.', '..']);
            if (! empty($entries)) {
                throw new \RuntimeException(
                    'Coach photo root exists without a valid marker and is not empty; refused.'
                );
            }
            $this->writeMarker($markerPath);

            return;
        }

        // Marker exists: it must be a regular file, never a link (R10 step 4).
        if (self::isLinkOrReparsePoint($markerPath) || ! is_file($markerPath)) {
            throw new \RuntimeException('Coach photo marker is not a regular file; refused.');
        }
        $raw = @file_get_contents($markerPath);
        if ($raw === false) {
            throw new \RuntimeException('Cannot read coach photo marker file.');
        }
        $data = json_decode($raw, true);
        if (! is_array($data)) {
            throw new \RuntimeException('Coach photo marker contains invalid JSON.');
        }
        if (($data['purpose'] ?? '') !== self::MARKER_PURPOSE) {
            throw new \RuntimeException("Coach photo marker has wrong 'purpose'.");
        }
        if (($data['kind'] ?? '') !== $this->kind) {
            $markerKind = is_string($data['kind'] ?? null) ? $data['kind'] : '(missing)';
            throw new \RuntimeException(
                "Coach photo marker kind '{$markerKind}' does not match current kind '{$this->kind}'."
            );
        }
        if (! isset($data['database'])) {
            throw new \RuntimeException("Coach photo marker is missing 'database'.");
        }
        // Exact, case-sensitive identity. A mismatched marker is never refreshed, adopted or repurposed: ownership
        // of a root cannot move between databases (research R10, C-1). An operator must resolve it by hand.
        if (! is_string($data['database']) || $data['database'] !== $this->database) {
            throw new \RuntimeException(
                'Coach photo marker database does not match the current database.'
            );
        }
    }

    private function writeMarker(string $markerPath): void
    {
        $json = json_encode([
            'purpose' => self::MARKER_PURPOSE,
            'kind' => $this->kind,
            'database' => $this->database,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        if (@file_put_contents($markerPath, $json) === false) {
            throw new \RuntimeException("Cannot write coach photo marker to '{$markerPath}'.");
        }
    }

    // ─── Path utilities ───────────────────────────────────────────────────────

    /**
     * True for a symbolic link, a Windows junction or other reparse point, and any special entry. PHP on Windows
     * reports a junction with is_link(), is_file() and is_dir() all false and filetype() "unknown" (readlink() is not
     * usable there: it returns the final path of every entry). An existing entry counts as a plain entry only when
     * is_link() is false and filetype() is exactly "file" or "dir".
     */
    public static function isLinkOrReparsePoint(string $path): bool
    {
        clearstatcache(true, $path);
        if (is_link($path)) {
            return true;
        }
        if (! file_exists($path)) {
            return false;
        }

        return ! in_array(@filetype($path), ['file', 'dir'], true);
    }

    private static function norm(string $path): string
    {
        $path = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
        $real = realpath($path);
        if ($real !== false) {
            return rtrim($real, DIRECTORY_SEPARATOR);
        }

        // realpath() fails for non-existent paths; normalize separators and trim.
        return rtrim($path, DIRECTORY_SEPARATOR);
    }

    private static function pathEq(string $a, string $b): bool
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return strtolower($a) === strtolower($b);
        }

        return $a === $b;
    }

    private static function isStrictDescendant(string $path, string $ancestor): bool
    {
        $p = strtolower($path).strtolower(DIRECTORY_SEPARATOR);
        $a = strtolower($ancestor).strtolower(DIRECTORY_SEPARATOR);

        return str_starts_with($p, $a) && strtolower($path) !== strtolower($ancestor);
    }

    private static function isFilesystemRoot(string $path): bool
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return (bool) preg_match('/^[A-Za-z]:[\\\\]?$/', $path);
        }

        return $path === '/';
    }
}
