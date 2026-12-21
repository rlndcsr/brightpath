<?php

namespace Database\Seeders\BrowserTest;

use Illuminate\Database\Seeder;

/**
 * Read-only preflight for the browser-test launcher (tasks.md T065): runs the guards and writes nothing to the
 * database. The launcher runs it before the destructive reset, so `migrate:fresh` never starts unless the live
 * connection is the browser-test database and account. (CoachPhotoDirectory::assertSafe() may create the empty
 * browser-test photo root with its marker on first use, exactly as it does for any request.)
 */
class BrowserTestPreflightSeeder extends Seeder
{
    public function run(): void
    {
        BrowserTestEnvironment::assertSafe();

        $this->command?->info('Browser-test preflight passed.');
    }
}
