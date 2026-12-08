<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 001, Increment 2 (D-AUTH.2, OD-1, OD-2; research R14).
 *
 * - Removes users.name: names now live in user_profiles (first_name, last_name).
 *   The table held 0 rows when this was written (re-verified immediately before migrating).
 * - Adds users.status (active | suspended; unknown values fail closed in the application).
 * - Adds users.remember_expires_at, the server-side bound for Remember Me (backend-only).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('name');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('status', 32)->default('active')->after('password');
            $table->timestamp('remember_expires_at')->nullable()->after('remember_token');
        });
    }

    /**
     * Note: values dropped by up() (users.name) are not recoverable; down() restores a nullable column only.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['status', 'remember_expires_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->nullable()->after('id');
        });
    }
};
