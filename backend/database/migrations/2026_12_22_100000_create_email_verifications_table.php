<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 003 (data-model §2, §7; PD-B): one row per counted verification-email request; a "sent" row is also a link.
 * Additive only: no change to users, no backfill. Rollback drops the table (verification evidence is lost; existing
 * users.email_verified_at values remain) and needs owner approval like any destructive command.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_verifications', function (Blueprint $table) {
            // Reservation order: an account's current link is its "sent" row with the highest id (TC-2).
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // sha256 of users.email at issue time; binds the link to the address without copying it (FR-002).
            $table->char('email_hash', 64);
            // sha256 of the raw token; null once failed or consumed. Unique; many nulls allowed (FR-004).
            $table->char('token_hash', 64)->nullable()->unique();
            // pending, sent, failed (App\Enums\EmailVerificationStatus; unknown values fail closed).
            $table->string('status', 16)->default('pending');
            $table->timestamp('requested_at');
            $table->timestamp('expires_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('consumed_at')->nullable();

            $table->index(['user_id', 'requested_at']);
            $table->index(['user_id', 'status', 'id']);
            $table->index(['consumed_at', 'requested_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_verifications');
    }
};
