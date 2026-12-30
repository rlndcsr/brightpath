<?php

namespace Tests\Feature\CoachServices;

use App\CoachServices\Locations\LocationReference;
use App\CoachServices\ServiceRules;
use App\Enums\CoachState;
use App\Enums\ServiceStatus;
use App\Models\CoachService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Concerns\InteractsWithServices;
use Tests\TestCase;

/** TR-017: every FR-067 row, for learning areas and locations, in each status. */
class OutdatedReferenceTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, InteractsWithServices, RefreshDatabase;

    private const KINDS = ['learning_area' => ServiceRules::OUTDATED_AREA, 'location' => ServiceRules::OUTDATED_LOCATION];

    /** A service whose learning area or location was valid when saved and no longer is. */
    private function outdated(User $user, string $kind, ServiceStatus $status): CoachService
    {
        return $kind === 'learning_area'
            ? $this->makeService($user, $status, ['learning_area' => 'languages'])
            : $this->makeService($user, $status, $this->faceToFace(['area_id' => 'OLD-A', 'area_name' => 'Old Province', 'city_id' => 'OLD-C', 'city_name' => 'Old City']));
    }

    public function test_it_is_flagged_without_changing_the_service(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        foreach (self::KINDS as $kind => $message) {
            foreach ([ServiceStatus::Draft, ServiceStatus::Published, ServiceStatus::Unpublished] as $status) {
                $service = $this->outdated($user, $kind, $status);
                $data = $this->api('GET', $this->serviceUri($service))->assertOk()->json('data');

                $this->assertSame([['field' => $kind, 'kind' => 'outdated', 'message' => $message]], $data['issues']);
                $this->assertContains("outdated_{$kind}", $data['availability']['reasons']);
                $this->assertFalse($data['availability']['ready']);
                $this->assertSame($status->value, $data['status']);
            }
        }
        $this->assertSame('Old City', $data['fields']['location']['city']['name'] ?? null);
    }

    public function test_drafts_and_unpublished_services_can_be_saved_while_it_is_unchanged(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        foreach (array_keys(self::KINDS) as $kind) {
            foreach ([ServiceStatus::Draft, ServiceStatus::Unpublished] as $status) {
                $service = $this->outdated($user, $kind, $status);
                $same = $kind === 'learning_area' ? ['learning_area' => 'languages'] : ['location' => ['area_id' => 'OLD-A', 'city_id' => 'OLD-C']];

                $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['title' => 'Another title', ...$same]])->assertOk()
                    ->assertJsonPath('data.issues.0.kind', 'outdated')->assertJsonPath('data.fields.title', 'Another title');
                $this->api('POST', $this->serviceUri($service, 'publish'), ['revision' => 2])->assertUnprocessable()
                    ->assertJsonValidationErrors(["fields.{$kind}"]);
                $this->assertSame($status->value, $this->serviceRow($service)['status']);
            }
        }
    }

    public function test_a_published_service_must_be_corrected_to_be_saved(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        foreach (['learning_area' => ['learning_area' => 'technology'], 'location' => ['location' => self::SAMPLE_CITY]] as $kind => $correction) {
            $service = $this->outdated($user, $kind, ServiceStatus::Published);
            $before = $this->serviceRow($service);

            $errors = $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['title' => 'Another title']])->assertUnprocessable()->json('errors');
            $this->assertSame(["fields.{$kind}" => [self::KINDS[$kind]]], $errors);
            $this->assertSame($before, $this->serviceRow($service));

            $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => $correction])->assertOk()
                ->assertJsonPath('data.issues', [])->assertJsonPath('data.availability.ready', true)->assertJsonPath('data.status', 'published');
        }

        $online = $this->outdated($user, 'location', ServiceStatus::Published);
        $this->api('PATCH', $this->serviceUri($online), ['revision' => 1, 'fields' => ['delivery_format' => 'online']])->assertOk()->assertJsonPath('data.availability.ready', true);
    }

    public function test_both_references_must_be_corrected_together_on_a_published_service(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $service = $this->makeService($user, ServiceStatus::Published, $this->faceToFace(['learning_area' => 'languages', 'area_id' => 'OLD-A', 'city_id' => 'OLD-C']));

        $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['learning_area' => 'technology']])->assertUnprocessable()->assertJsonValidationErrors(['fields.location']);
        $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['learning_area' => 'technology', 'location' => self::SAMPLE_CITY]])->assertOk();
    }

    public function test_it_can_never_be_newly_selected_even_if_used_before(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        foreach ([ServiceStatus::Draft, ServiceStatus::Published, ServiceStatus::Unpublished] as $status) {
            foreach ([
                'learning_area' => [['learning_area' => 'technology'], ['learning_area' => 'languages']],
                'location' => [['location' => self::SAMPLE_CITY], ['location' => ['area_id' => 'OLD-A', 'city_id' => 'OLD-C']]],
            ] as $kind => [$correct, $back]) {
                $service = $this->outdated($user, $kind, $status);
                $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => $correct])->assertOk();
                $this->api('PATCH', $this->serviceUri($service), ['revision' => 2, 'fields' => $back])->assertUnprocessable()->assertJsonValidationErrors(["fields.{$kind}"]);
            }
        }
        $this->api('POST', self::SERVICES, $this->creation($this->serviceFields(['learning_area' => 'languages'])))->assertUnprocessable();
    }

    public function test_it_never_blocks_unpublishing_or_archiving(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        foreach (array_keys(self::KINDS) as $kind) {
            $service = $this->outdated($user, $kind, ServiceStatus::Published);
            $this->api('POST', $this->serviceUri($service, 'unpublish'), ['revision' => 1])->assertOk();
            $this->api('POST', $this->serviceUri($service, 'archive'), ['revision' => 2])->assertOk()->assertJsonPath('data.status', 'archived');
        }
    }

    public function test_declaring_the_area_again_restores_readiness_without_republishing(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $service = $this->makeService($user, ServiceStatus::Published);
        $before = $this->serviceRow($service);

        $this->api('PATCH', '/api/v1/coach/profile', ['revision' => 1, 'fields' => ['learning_areas' => ['academics']]])->assertOk();
        $this->api('GET', $this->serviceUri($service))->assertJsonPath('data.availability.reasons', ['outdated_learning_area'])->assertJsonPath('data.status', 'published');
        $this->api('PATCH', '/api/v1/coach/profile', ['revision' => 2, 'fields' => ['learning_areas' => ['academics', 'technology']]])->assertOk();
        $this->api('GET', $this->serviceUri($service))->assertJsonPath('data.availability.ready', true);

        $this->assertSame($before, $this->serviceRow($service));
    }

    public function test_a_renamed_renumbered_or_moved_place_is_not_outdated(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        // TEST-C8 is a previous code of a town that was also renamed; TEST-C3 is saved under its former area.
        foreach ([['TEST-A1', 'TEST-C8', 'Renamed Example Town'], ['TEST-A1', 'TEST-C3', 'Placeholder City']] as [$area, $city, $name]) {
            $service = $this->makeService($user, ServiceStatus::Published, $this->faceToFace(['area_id' => $area, 'city_id' => $city, 'city_name' => 'Its former name']));
            $this->api('GET', $this->serviceUri($service))->assertJsonPath('data.availability.ready', true)->assertJsonPath('data.fields.location.city.name', $name);
            $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['title' => 'Another title']])->assertOk()->assertJsonPath('data.fields.location.city.name', $name);
        }
    }

    public function test_the_location_list_needs_a_coach_profile_and_is_empty_without_a_reference(): void
    {
        $this->signedInCoach(CoachState::Active);
        $this->api('GET', '/api/v1/coach/service-locations')->assertOk()
            ->assertJsonPath('data.areas.0', ['id' => 'TEST-A1', 'name' => 'Testland Province', 'cities' => [['id' => 'TEST-C1', 'name' => 'Sample City'], ['id' => 'TEST-C2', 'name' => 'Renamed Example Town']]]);

        $this->useLocations(LocationReference::fromArray(['schema' => 1, 'fictional' => false, 'areas' => []]));
        $this->api('GET', '/api/v1/coach/service-locations')->assertOk()->assertExactJson(['data' => ['edition' => null, 'areas' => []]]);

        $this->jar = [];
        $this->signedInCoach(CoachState::Draft);
        $this->api('GET', '/api/v1/coach/service-locations')->assertNotFound()->assertExactJson(['message' => 'No Coach profile found.']);
    }
}
