<?php

namespace Tests\Support;

use App\Coach\Photos\CoachPhotoDirectory;

/**
 * Test-only helpers for unsafe photo-directory entries (C-1, research R10 negative tests).
 *
 * Links and junctions are created only where the platform permits it; otherwise the test is marked UNTESTED, never
 * passed. OS restrictions are never bypassed. Cleanup never follows a link or junction into its target.
 */
trait PhotoDirectoryFixtures
{
    /**
     * Remove $path. A link or junction is removed itself (rmdir() removes a Windows junction) and never entered.
     */
    protected function removeFixturePath(string $path): void
    {
        if (CoachPhotoDirectory::isLinkOrReparsePoint($path)) {
            if (! @rmdir($path)) {
                @unlink($path);
            }

            return;
        }
        if (! file_exists($path)) {
            return;
        }
        if (! is_dir($path)) {
            @chmod($path, 0666);
            @unlink($path);

            return;
        }
        foreach ((array) scandir($path) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $this->removeFixturePath($path.DIRECTORY_SEPARATOR.$entry);
        }
        @rmdir($path);
    }

    /**
     * Empty a suite root, keeping only its marker. Use only on the root owned by the running suite.
     */
    protected function emptyPhotoRootKeepingMarker(string $root): void
    {
        if (CoachPhotoDirectory::isLinkOrReparsePoint($root) || ! is_dir($root)) {
            return;
        }
        foreach ((array) scandir($root) as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === CoachPhotoDirectory::MARKER_NAME) {
                continue;
            }
            $this->removeFixturePath($root.DIRECTORY_SEPARATOR.$entry);
        }
    }

    protected function makeJunctionOrSkip(string $link, string $target): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->markTestSkipped('UNTESTED: junctions are Windows-specific.');
        }
        exec(sprintf('mklink /J "%s" "%s" 2>NUL', $link, $target), $out, $rc);
        if ($rc !== 0 || ! CoachPhotoDirectory::isLinkOrReparsePoint($link)) {
            $this->markTestSkipped('UNTESTED: junction creation is not permitted in this environment.');
        }
    }

    protected function makeSymlinkOrSkip(string $target, string $link): void
    {
        if (! @symlink($target, $link) || ! is_link($link)) {
            $this->markTestSkipped('UNTESTED: symbolic link creation is not permitted in this environment.');
        }
    }

    /**
     * Make a file undeletable: the read-only attribute on Windows, a read-only parent directory elsewhere. Marked
     * UNTESTED when the platform still permits the deletion (for example when running as root).
     */
    protected function makeUndeletableOrSkip(string $file): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            chmod($file, 0444);
            clearstatcache();

            return;
        }
        chmod(dirname($file), 0555);
        clearstatcache();
        $probe = dirname($file).DIRECTORY_SEPARATOR.'probe-'.bin2hex(random_bytes(3));
        if (@touch($probe)) {
            @unlink($probe);
            $this->restoreDeletable($file);
            $this->markTestSkipped('UNTESTED: the platform permits deletion despite read-only permissions.');
        }
    }

    protected function restoreDeletable(string $file): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            @chmod($file, 0666);
        } else {
            @chmod(dirname($file), 0755);
        }
        clearstatcache();
    }

    protected function makeOutsideDirectory(): string
    {
        $path = storage_path('framework/testing/photo_fixture_'.bin2hex(random_bytes(4)));
        mkdir($path, 0755, true);
        $this->beforeApplicationDestroyed(fn () => $this->removeFixturePath($path));

        return $path;
    }
}
