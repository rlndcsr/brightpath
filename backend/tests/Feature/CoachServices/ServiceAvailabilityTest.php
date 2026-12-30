<?php

namespace Tests\Feature\CoachServices;

use App\Coach\CoachAccess;
use App\CoachServices\Locations\LocationReference;
use App\CoachServices\LockedService;
use App\CoachServices\ServiceAvailability;
use App\Enums\CoachState;
use App\Enums\ServiceStatus;
use App\Models\CoachService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Concerns\InteractsWithServices;
use Tests\TestCase;

/** TR-008: each FR-041 condition lost and restored with the status unchanged, and nothing ever discoverable (FR-039 to FR-042). */
class ServiceAvailabilityTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, InteractsWithServices, RefreshDatabase;

    /** @return array{list<string>, bool} the reasons and discoverability */
    private function evaluate(User $user, CoachService $service): array
    {
        $standing = app(CoachAccess::class)->state($user->fresh());
        $areas = LockedService::declaredAreas($standing->profile);
        $availability = app(ServiceAvailability::class);
        $service = $service->fresh();

        $this->assertSame($availability->reasons($service, $standing, $areas) === [], $availability->isMarketplaceReady($service, $standing, $areas));

        return [$availability->reasons($service, $standing, $areas), $availability->isDiscoverable($service, $standing, $areas)];
    }

    public function test_each_condition_is_lost_and_restored_without_touching_the_service(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $service = $this->makeService($user, ServiceStatus::Published, $this->faceToFace());
        $before = $this->serviceRow($service);
        $profile = $this->coachProfile($user);
        $set = fn (array $values) => fn () => $profile->forceFill($values)->save();

        foreach ([
            'coach_paused' => [$set(['participation_status' => 'paused']), $set(['participation_status' => 'active'])],
            'coach_deactivated' => [$set(['participation_status' => 'deactivated']), $set(['participation_status' => 'active'])],
            'coach_suspended' => [$set(['restricted_at' => now()]), $set(['restricted_at' => null])],
            'coach_unavailable' => [fn () => $this->removeFromCoachAllowlist($user), fn () => $this->allowlistForCoachActivation($user->email)],
            'outdated_learning_area' => [fn () => $this->declareAreas($user, 'academics'), fn () => $this->declareAreas($user, 'technology')],
            'outdated_location' => [fn () => $this->useShippedLocations(), fn () => $this->setUpInteractsWithServices()],
            'location_unavailable' => [fn () => $this->useLocations(LocationReference::unavailable()), fn () => $this->setUpInteractsWithServices()],
        ] as $reason => [$lose, $restore]) {
            $this->assertSame([[], false], $this->evaluate($user, $service), "before {$reason}");
            $lose();
            $this->assertSame([[$reason], false], $this->evaluate($user, $service));
            $restore();
        }

        $this->assertSame([[], false], $this->evaluate($user, $service));
        $this->assertSame($before, $this->serviceRow($service));
    }

    public function test_only_published_complete_services_are_marketplace_ready(): void
    {
        $user = $this->makeCoach(CoachState::Active);

        foreach ([ServiceStatus::Draft, ServiceStatus::Unpublished, ServiceStatus::Archived] as $status) {
            $this->assertSame([['not_published'], false], $this->evaluate($user, $this->makeService($user, $status)));
        }
        $this->assertSame([['incomplete'], false], $this->evaluate($user, $this->makeService($user, ServiceStatus::Published, ['price_centavos' => null])));
    }

    public function test_no_service_is_discoverable_through_either_local_pathway(): void
    {
        foreach ([$this->makeCoach(CoachState::Active), $this->makeStandardCoach(CoachState::Active)] as $user) {
            $this->assertSame([[], false], $this->evaluate($user, $this->makeService($user, ServiceStatus::Published)));
        }
    }

    public function test_no_service_is_ready_or_discoverable_outside_the_local_environment(): void
    {
        $services = [];
        foreach ([$this->makeCoach(CoachState::Active), $this->makeStandardCoach(CoachState::Active)] as $user) {
            $services[] = [$user, $this->makeService($user, ServiceStatus::Published)];
        }

        foreach (['testing', 'staging', 'production'] as $environment) {
            $this->setEnvironment($environment);
            foreach ($services as [$user, $service]) {
                $this->assertSame([['coach_unavailable'], false], $this->evaluate($user, $service), $environment);
                $this->assertSame(ServiceStatus::Published, $service->fresh()->status);
            }
        }
    }

    public function test_reasons_are_reported_together_in_a_fixed_order(): void
    {
        $user = $this->makeCoach(CoachState::Paused);
        $service = $this->restrictService($this->makeService($user, ServiceStatus::Draft, ['learning_area' => 'languages', 'price_centavos' => null]));

        $this->assertSame(['coach_paused', 'restricted', 'not_published', 'outdated_learning_area', 'incomplete'], $this->evaluate($user, $service)[0]);
    }
}
