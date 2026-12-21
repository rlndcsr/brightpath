<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 002, Increment 1 (data-model §3.4 to §3.6). Catalog-validated languages and learning areas, and
 * skills unique case-insensitively through name_key (NFC plus full case folding). Each set is replaced as a
 * whole on a profile save, so these tables have no timestamps.
 *
 * name_key uses utf8mb4_bin on MySQL so accents stay significant ("Español" ≠ "Espanol") while folding
 * already made "Python" and "python" equal (research R11; Feature 001 research R31). SQLite compares
 * exactly and needs no change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coach_profile_languages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_profile_id')->constrained()->cascadeOnDelete();
            $table->string('language', 8);
            $table->unsignedTinyInteger('position');

            $table->unique(['coach_profile_id', 'language']);
        });

        Schema::create('coach_profile_learning_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_profile_id')->constrained()->cascadeOnDelete();
            $table->string('learning_area', 32);
            $table->unsignedTinyInteger('position');

            // Explicit name: the generated one (66 characters) exceeds MySQL's 64-character identifier limit.
            $table->unique(['coach_profile_id', 'learning_area'], 'coach_profile_learning_areas_profile_area_unique');
        });

        Schema::create('coach_profile_skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_profile_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->string('name_key', 150);
            $table->unsignedTinyInteger('position');

            $table->unique(['coach_profile_id', 'name_key']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE coach_profile_skills MODIFY name_key VARCHAR(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('coach_profile_skills');
        Schema::dropIfExists('coach_profile_learning_areas');
        Schema::dropIfExists('coach_profile_languages');
    }
};
