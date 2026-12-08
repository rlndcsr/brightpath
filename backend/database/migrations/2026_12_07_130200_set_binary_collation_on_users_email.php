<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Feature 001, Increment 2 (research R31, FR-081).
 *
 * The default utf8mb4_unicode_ci collation is case- AND accent-insensitive, so the unique index would treat
 * different addresses (for example "jose@" and "josé@") as duplicates. Emails are normalized to trimmed
 * lowercase by the application, so uniqueness must compare the exact normalized value: utf8mb4_bin.
 * Only the users.email column changes; the database default collation is untouched. The existing unique
 * index is kept. Other drivers (SQLite in tests) already compare exactly and are left unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE users MODIFY email VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE users MODIFY email VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL');
    }
};
