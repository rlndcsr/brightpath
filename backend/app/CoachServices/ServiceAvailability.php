<?php

namespace App\CoachServices;

use App\Coach\CoachEligibility;
use App\Coach\CoachStanding;
use App\Enums\CoachState;
use App\Enums\ServiceStatus;
use App\Models\CoachService;

/**
 * Whether a service could be offered now (Feature 004 FR-039 to FR-042; research R8). Derived on every read, never stored,
 * and separate from the lifecycle status.
 */
final class ServiceAvailability
{
    public function __construct(
        private readonly ServiceRules $rules,
        private readonly CoachEligibility $eligibility,
    ) {}

    /**
     * Why the service is not marketplace-ready, as Coach-visible codes (contracts §2). Empty means marketplace-ready.
     *
     * @param  list<string>  $declaredAreas
     * @return list<string>
     */
    public function reasons(CoachService $service, CoachStanding $standing, array $declaredAreas): array
    {
        if ($service->status === ServiceStatus::Archived) {
            return ['not_published'];
        }

        $issues = $this->rules->issues($service->information(), $declaredAreas);
        $has = fn (string $kind, string $field) => array_filter($issues, fn (array $issue) => $issue['kind'] === $kind && $issue['field'] === $field) !== [];

        return array_values(array_filter([
            match ($standing->state) {
                CoachState::Active => null,
                CoachState::Paused => 'coach_paused',
                CoachState::Deactivated => 'coach_deactivated',
                CoachState::Suspended => 'coach_suspended',
                default => 'coach_unavailable',
            },
            $service->isRestricted() ? 'restricted' : null,
            $service->status === ServiceStatus::Published ? null : 'not_published',
            $has('outdated', 'learning_area') ? 'outdated_learning_area' : null,
            $has('outdated', 'location') ? 'outdated_location' : null,
            $has('unavailable', 'location') ? 'location_unavailable' : null,
            array_filter($issues, fn (array $issue) => ! in_array($issue['kind'], ['outdated', 'unavailable'], true)) !== [] ? 'incomplete' : null,
        ]));
    }

    /**
     * @param  list<string>  $declaredAreas
     */
    public function isMarketplaceReady(CoachService $service, CoachStanding $standing, array $declaredAreas): bool
    {
        return $this->reasons($service, $standing, $declaredAreas) === [];
    }

    /**
     * For later features. Production eligibility is never satisfied today, so this is always false (FR-042).
     *
     * @param  list<string>  $declaredAreas
     */
    public function isDiscoverable(CoachService $service, CoachStanding $standing, array $declaredAreas): bool
    {
        return $this->isMarketplaceReady($service, $standing, $declaredAreas)
            && $standing->profile?->user !== null
            && $this->eligibility->productionPathSatisfied($standing->profile->user);
    }
}
