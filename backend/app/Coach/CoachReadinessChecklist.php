<?php

namespace App\Coach;

use App\Models\CoachProfile;

/**
 * Readiness checklist items derived from saved Coach state (R13, FR-069).
 *
 * Returns four items in fixed order. Item 1 (profile_setup) is `complete` only
 * when a Coach profile exists; items 2–4 are always `coming_soon` and can never
 * be `complete` in Feature 002.
 */
final class CoachReadinessChecklist
{
    /**
     * @return list<array{key: string, state: string}>
     */
    public function forProfile(?CoachProfile $profile): array
    {
        return [
            ['key' => 'profile_setup', 'state' => $profile !== null ? 'complete' : 'incomplete'],
            ['key' => 'identity_verification', 'state' => 'coming_soon'],
            ['key' => 'first_service', 'state' => 'coming_soon'],
            ['key' => 'availability', 'state' => 'coming_soon'],
        ];
    }
}
