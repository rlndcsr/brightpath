<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 001, Increment 3 (D-PROFILE.1 Option B; data-model.md "Increment 3"; FR-086, FR-087).
 * Additive only: five optional personal fields. Existing rows keep their data and get NULL here.
 * The mobile number is deliberately neither indexed nor unique: it is never an identifier (BR-12).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->string('middle_name', 100)->nullable()->after('first_name');
            $table->string('suffix', 20)->nullable()->after('last_name');
            $table->string('display_name', 100)->nullable()->after('suffix');
            $table->text('bio')->nullable()->after('display_name');
            $table->string('mobile_number', 20)->nullable()->after('bio');
        });
    }

    public function down(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->dropColumn(['middle_name', 'suffix', 'display_name', 'bio', 'mobile_number']);
        });
    }
};
