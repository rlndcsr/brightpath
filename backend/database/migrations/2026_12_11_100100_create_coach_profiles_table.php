<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 002, Increment 1 (data-model §3.3). The single persistent professional profile per account.
 *
 * UNIQUE(user_id) is the final guard against duplicate activation. photo_id is UNIQUE and RESTRICT, so a
 * referenced photo row cannot be deleted. activation_basis is written once; its immutability is
 * application-enforced (research R8), not by the database. restricted_at is the restriction overlay.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coach_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('headline', 80);
            $table->string('introduction', 600);
            $table->string('experience', 1000)->nullable();
            $table->string('education', 500)->nullable();
            $table->string('certifications', 500)->nullable();
            $table->json('portfolio_links')->nullable();
            $table->foreignId('photo_id')->nullable()->unique()->constrained('coach_photos')->restrictOnDelete();
            $table->string('participation_status', 16);
            $table->timestamp('restricted_at')->nullable();
            $table->string('activation_basis', 16);
            $table->timestamp('activated_at');
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedInteger('status_revision')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coach_profiles');
    }
};
