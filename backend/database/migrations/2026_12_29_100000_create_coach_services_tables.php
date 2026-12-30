<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 004 (data-model §1, §2). Services of a Coach profile and their private restriction records.
 *
 * UNIQUE(coach_profile_id, creation_key) is the final guard against duplicate creation. Prices are integer centavos.
 * restricted_at is an overlay, separate from the status. Additive only; down() destroys every service, so it is for
 * environments without real services.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coach_services', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('coach_profile_id')->constrained()->cascadeOnDelete();
            $table->char('creation_key', 36);
            $table->string('status', 16);
            $table->string('title', 80);
            $table->string('learning_area', 32)->nullable();
            $table->string('description', 2000)->nullable();
            $table->json('skills');
            $table->string('experience_level', 16)->nullable();
            $table->json('outcomes');
            $table->string('preparation', 1000)->nullable();
            $table->string('delivery_format', 16)->nullable();
            $table->string('area_id', 16)->nullable();
            $table->string('area_name', 120)->nullable();
            $table->string('city_id', 16)->nullable();
            $table->string('city_name', 120)->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->unsignedInteger('price_centavos')->nullable();
            $table->timestamp('restricted_at')->nullable();
            $table->string('restriction_explanation', 500)->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();

            $table->unique(['coach_profile_id', 'creation_key'], 'coach_services_profile_creation_key_unique');
            $table->index(['coach_profile_id', 'updated_at', 'id'], 'coach_services_profile_updated_index');
            $table->index(['coach_profile_id', 'status', 'updated_at', 'id'], 'coach_services_profile_status_updated_index');
        });

        Schema::create('coach_service_restriction_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_service_id')
                ->constrained('coach_services', 'id', 'coach_service_restriction_events_service_foreign')
                ->cascadeOnDelete();
            $table->string('event', 24);
            $table->string('actor_type', 16);
            $table->string('reason_category', 32)->nullable();
            $table->string('coach_explanation', 500)->nullable();
            $table->json('evidence')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coach_service_restriction_events');
        Schema::dropIfExists('coach_services');
    }
};
