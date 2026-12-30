<?php

namespace App\Coach;

use App\Models\CoachProfile;

/**
 * Readiness checklist items derived from saved Coach state (R13, FR-069).
 *
 * Returns four items in fixed order. Item 1 (profile_setup) is `complete` only
 * when a Coach profile exists. Item 3 (first_service) is `complete` exactly while
 * the Coach owns a service that is not Archived (Feature 004 FR-066). Items 2 and 4
 * are always `coming_soon`.
 */
final class CoachReadinessChecklist
{
    /**
     * @return list<array{key: string, state: string}>
     */
    public function forProfile(?CoachProfile $profile, bool $hasCurrentService = false): array
    {
        return [
            ['key' => 'profile_setup', 'state' => $profile !== null ? 'complete' : 'incomplete'],
            ['key' => 'identity_verification', 'state' => 'coming_soon'],
            ['key' => 'first_service', 'state' => $hasCurrentService ? 'complete' : 'incomplete'],
            ['key' => 'availability', 'state' => 'coming_soon'],
        ];
    }
}
