<?php

namespace Tests\Unit\Coach;

use App\Coach\CoachReadinessChecklist;
use App\Models\CoachProfile;
use Tests\TestCase;

/**
 * Unit tests for CoachReadinessChecklist (T035, TR-010, FR-069, research R13).
 *
 * Verifies:
 * - Exactly four items in the fixed order (FR-069).
 * - Item 1 (profile_setup) is complete when a profile exists and not complete otherwise.
 * - Items 2 and 4 always have state coming_soon and can NEVER be complete (FR-069).
 * - Item 3 (first_service) follows the saved services (Feature 004 FR-066, which supersedes FR-069 for it).
 * - No metric values are included in the result (OD-4c).
 *
 * Does not use RefreshDatabase: CoachReadinessChecklist is a pure function that only
 * inspects whether a profile object exists; no database reads are needed.
 */
class CoachReadinessChecklistTest extends TestCase
{
    private CoachReadinessChecklist $checklist;

    protected function setUp(): void
    {
        parent::setUp();
        $this->checklist = new CoachReadinessChecklist;
    }

    public function test_has_exactly_four_items(): void
    {
        $this->assertCount(4, $this->checklist->forProfile(null));
        $this->assertCount(4, $this->checklist->forProfile(new CoachProfile));
    }

    public function test_items_returned_in_fr069_order(): void
    {
        $keys = array_column($this->checklist->forProfile(null), 'key');

        $this->assertSame(['profile_setup', 'identity_verification', 'first_service', 'availability'], $keys);
    }

    public function test_profile_setup_is_complete_when_profile_exists(): void
    {
        $item = $this->checklist->forProfile(new CoachProfile)[0];

        $this->assertSame('profile_setup', $item['key']);
        $this->assertSame('complete', $item['state']);
    }

    public function test_profile_setup_is_not_complete_when_no_profile(): void
    {
        $item = $this->checklist->forProfile(null)[0];

        $this->assertSame('profile_setup', $item['key']);
        $this->assertNotEquals('complete', $item['state'], 'Item 1 must not be complete when no profile exists.');
    }

    public function test_secondary_items_are_always_coming_soon(): void
    {
        // Items 2 and 4 must be coming_soon regardless of whether a profile exists (FR-069).
        foreach ([[1, 'identity_verification'], [3, 'availability']] as [$index, $key]) {
            $this->assertSame($key, $this->checklist->forProfile(null)[$index]['key'], "{$key} key (no profile)");
            $this->assertSame('coming_soon', $this->checklist->forProfile(null)[$index]['state'], "{$key} state (no profile)");

            $this->assertSame($key, $this->checklist->forProfile(new CoachProfile)[$index]['key'], "{$key} key (with profile)");
            $this->assertSame('coming_soon', $this->checklist->forProfile(new CoachProfile)[$index]['state'], "{$key} state (with profile)");
        }
    }

    public function test_the_first_service_item_is_complete_only_with_a_current_service(): void
    {
        $this->assertSame(['key' => 'first_service', 'state' => 'incomplete'], $this->checklist->forProfile(new CoachProfile)[2]);
        $this->assertSame(['key' => 'first_service', 'state' => 'incomplete'], $this->checklist->forProfile(new CoachProfile, false)[2]);
        $this->assertSame(['key' => 'first_service', 'state' => 'complete'], $this->checklist->forProfile(new CoachProfile, true)[2]);
    }

    public function test_secondary_items_can_never_be_complete(): void
    {
        // Design invariant (FR-069): items 2 and 4 must NEVER have state "complete".
        foreach ([null, new CoachProfile] as $profile) {
            foreach ([1, 3] as $index) {
                $item = $this->checklist->forProfile($profile)[$index];
                $this->assertNotEquals(
                    'complete',
                    $item['state'],
                    "Item {$item['key']} must never be complete; got '{$item['state']}'.",
                );
            }
        }
    }

    public function test_result_contains_only_key_and_state_per_item(): void
    {
        // No metric values or extra fields in the checklist (OD-4c).
        foreach ($this->checklist->forProfile(new CoachProfile) as $item) {
            $this->assertSame(['key', 'state'], array_keys($item), 'Each checklist item must have exactly key and state.');
        }
    }
}
