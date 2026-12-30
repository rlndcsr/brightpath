<?php

namespace Tests\Feature\CoachServices;

use App\Enums\CoachState;
use App\Enums\ServiceStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Concerns\InteractsWithServices;
use Tests\TestCase;

/** US4 and TR-003: every pair of statuses, repeats, and withdrawal without completeness (FR-029, FR-034, FR-035, FR-038). */
class ServiceLifecycleTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, InteractsWithServices, RefreshDatabase;

    private const ACTIONS = ['publish' => 'published', 'unpublish' => 'unpublished', 'archive' => 'archived'];

    private const PERMITTED = ['draft>publish', 'draft>archive', 'published>unpublish', 'unpublished>publish', 'unpublished>archive'];

    public function test_every_status_and_action_pair(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        foreach (ServiceStatus::cases() as $status) {
            foreach (self::ACTIONS as $action => $target) {
                $service = $this->makeService($user, $status);
                $before = $this->serviceRow($service);
                $response = $this->api('POST', $this->serviceUri($service, $action), ['revision' => 1]);
                $label = "{$status->value}>{$action}";

                if (in_array($label, self::PERMITTED, true)) {
                    $response->assertOk()->assertJsonPath('data.status', $target);
                    $after = $this->serviceRow($service);
                    $this->assertSame([...$before, 'status' => $target, 'revision' => 2, 'updated_at' => $after['updated_at']], $after, $label);

                    continue;
                }

                $response->assertConflict()->assertExactJson(['message' => match (true) {
                    $status === ServiceStatus::Archived => "This service is archived, so it can't be changed.",
                    $label === 'published>archive' => 'Unpublish this service before you archive it.',
                    default => "This change can't be made from the service's current status.",
                }]);
                $this->assertSame($before, $this->serviceRow($service), $label);
            }
        }
    }

    public function test_the_enum_allows_exactly_the_fr_029_pairs(): void
    {
        $allowed = [];
        foreach (ServiceStatus::cases() as $from) {
            foreach (ServiceStatus::cases() as $to) {
                if ($from->canBecome($to)) {
                    $allowed[] = "{$from->value}>{$to->value}";
                }
            }
        }
        $this->assertSame(['draft>published', 'draft>archived', 'published>unpublished', 'unpublished>published', 'unpublished>archived'], $allowed);
    }

    public function test_repeating_a_completed_request_has_no_further_effect(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        foreach ([['publish', ServiceStatus::Draft], ['unpublish', ServiceStatus::Published], ['archive', ServiceStatus::Draft]] as [$action, $from]) {
            $service = $this->makeService($user, $from);
            $this->api('POST', $this->serviceUri($service, $action), ['revision' => 1])->assertOk();
            $after = $this->serviceRow($service);

            $this->api('POST', $this->serviceUri($service, $action), ['revision' => 1])->assertConflict();
            $this->api('POST', $this->serviceUri($service, $action), ['revision' => 2])->assertConflict();
            $this->assertSame($after, $this->serviceRow($service));
        }
    }

    public function test_a_paused_coach_withdraws_incomplete_outdated_and_restricted_services(): void
    {
        $user = $this->signedInCoach(CoachState::Paused);

        foreach ([['price_centavos' => null], ['learning_area' => 'languages'], $this->faceToFace(['area_id' => 'OLD-A', 'city_id' => 'OLD-C'])] as $attributes) {
            foreach ([false, true] as $restricted) {
                $service = $this->makeService($user, ServiceStatus::Published, $attributes);
                $draft = $this->makeService($user, ServiceStatus::Draft, $attributes);
                if ($restricted) {
                    $this->restrictService($service);
                    $this->restrictService($draft);
                }
                $this->api('POST', $this->serviceUri($service, 'unpublish'), ['revision' => 1])->assertOk();
                $this->api('POST', $this->serviceUri($service, 'archive'), ['revision' => 2])->assertOk();
                $this->api('POST', $this->serviceUri($draft, 'archive'), ['revision' => 1])->assertOk();
                $this->travel(61)->seconds();
            }
        }
    }
}
