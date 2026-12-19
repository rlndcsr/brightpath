<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 002, Increment 1 (data-model §3.7; research R18). The private, append-only lifecycle record.
 * Append-only behaviour is application-enforced (the model throws on update and delete). reason_category is
 * confidential and never serialized. No IP address, user agent, free-text reason or administrator identity is
 * stored. created_at is the event time; there is no updated_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coach_status_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_profile_id')->constrained()->cascadeOnDelete();
            $table->string('event', 32);
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->string('participation_status', 16);
            $table->string('actor_type', 16);
            $table->string('activation_basis', 16)->nullable();
            $table->string('reason_category', 32)->nullable();
            $table->timestamp('created_at');

            $table->index(['coach_profile_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coach_status_events');
    }
};
