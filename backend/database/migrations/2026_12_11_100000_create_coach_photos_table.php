<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 002, Increment 1 (data-model §3.1; research R10). One row per upload reservation and sanitized
 * professional photo: pending → staged → attached → discarded. Created first, because drafts and profiles
 * reference it. Only the public ULID is ever exposed; the path is application-generated and never serialized.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coach_photos', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('state', 16);
            $table->string('path', 64)->unique();
            $table->string('mime', 16);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->unsignedInteger('size_bytes');
            $table->timestamp('state_changed_at');
            $table->timestamps();

            $table->index(['user_id', 'state']);
            $table->index(['state', 'state_changed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coach_photos');
    }
};
