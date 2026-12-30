<?php

namespace Tests\Feature\CoachServices;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The Feature 004 schema (data-model §1, §2). MySQL types and constraints are covered by tests/MySql. */
class CoachServiceMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_tables_have_exactly_the_documented_columns_and_keys(): void
    {
        $this->assertSame(['id', 'public_id', 'coach_profile_id', 'creation_key', 'status', 'title', 'learning_area', 'description', 'skills',
            'experience_level', 'outcomes', 'preparation', 'delivery_format', 'area_id', 'area_name', 'city_id', 'city_name', 'duration_minutes',
            'price_centavos', 'restricted_at', 'restriction_explanation', 'revision', 'created_at', 'updated_at'], Schema::getColumnListing('coach_services'));
        $this->assertSame(['id', 'coach_service_id', 'event', 'actor_type', 'reason_category', 'coach_explanation', 'evidence', 'created_at'],
            Schema::getColumnListing('coach_service_restriction_events'));
        $this->assertTrue(Schema::hasIndex('coach_services', ['coach_profile_id', 'creation_key'], 'unique'));
        $this->assertTrue(Schema::hasIndex('coach_services', ['public_id'], 'unique'));
        $this->assertTrue(Schema::hasIndex('coach_services', ['coach_profile_id', 'updated_at', 'id']));
        $this->assertTrue(Schema::hasIndex('coach_services', ['coach_profile_id', 'status', 'updated_at', 'id']));
    }
}
