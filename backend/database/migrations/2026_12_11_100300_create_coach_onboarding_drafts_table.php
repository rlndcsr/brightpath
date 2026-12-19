<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 002, Increment 1 (data-model §3.2, §4; research R3). The single private, resumable onboarding draft
 * of an account without a Coach profile. public_id is the draft generation identifier (draft_id in the API),
 * new for every draft, so a request for a discarded draft never matches a replacement. data holds the
 * validated JSON document (schema_version 1). No expiry exists (FR-037).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coach_onboarding_drafts', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('current_step')->default(1);
            $table->json('data');
            $table->unsignedSmallInteger('schema_version')->default(1);
            $table->foreignId('photo_id')->nullable()->unique()->constrained('coach_photos')->restrictOnDelete();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coach_onboarding_drafts');
    }
};
