<?php

namespace Tests\Feature\CoachServices;

use App\Enums\CoachState;
use App\Enums\ServiceStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Concerns\InteractsWithServices;
use Tests\TestCase;

/** US3 and TR-006: safe saves in each status and stale edits (FR-012, FR-017, FR-021 to FR-023). */
class ServiceSaveTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, InteractsWithServices, RefreshDatabase;

    public function test_a_valid_save_changes_only_the_submitted_information(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        foreach ([[ServiceStatus::Draft, 'Draft saved.'], [ServiceStatus::Published, 'Changes saved.'], [ServiceStatus::Unpublished, 'Changes saved.']] as [$status, $message]) {
            $service = $this->makeService($user, $status);
            $before = $this->serviceRow($service);
            $this->travel(5)->seconds();

            $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['price' => '99999.99']])->assertOk()
                ->assertJsonPath('message', $message)->assertJsonPath('data.status', $status->value)
                ->assertJsonPath('data.revision', 2)->assertJsonPath('data.fields.price', '99999.99');

            $after = $this->serviceRow($service);
            $this->assertNotSame($before['updated_at'], $after['updated_at']);
            $this->assertSame([...$before, 'price_centavos' => 9999999, 'revision' => 2, 'updated_at' => $after['updated_at']], $after);
        }
    }

    public function test_a_published_service_stays_complete(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $service = $this->makeService($user, ServiceStatus::Published);
        $before = $this->serviceRow($service);

        foreach (['description' => null, 'skills' => [], 'price' => null, 'delivery_format' => 'both'] as $key => $value) {
            $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['title' => 'A valid new title', $key => $value]])->assertUnprocessable();
        }
        $this->assertSame($before, $this->serviceRow($service));
    }

    public function test_drafts_and_unpublished_services_may_be_incomplete_but_never_invalid(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        foreach ([ServiceStatus::Draft, ServiceStatus::Unpublished] as $status) {
            $service = $this->makeService($user, $status);
            $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['description' => 'Short', 'skills' => [], 'price' => null]])
                ->assertOk()->assertJsonPath('data.status', $status->value)->assertJsonCount(3, 'data.issues');
            $this->api('PATCH', $this->serviceUri($service), ['revision' => 2, 'fields' => ['title' => null]])->assertUnprocessable();
            $this->api('PATCH', $this->serviceUri($service), ['revision' => 2, 'fields' => ['price' => '1.005']])->assertUnprocessable();
            $this->assertSame(2, $this->serviceRow($service)['revision']);
        }
    }

    public function test_an_outdated_save_or_action_is_refused_and_the_newer_version_kept(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $service = $this->makeService($user, ServiceStatus::Unpublished);
        $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['title' => 'The newer title']])->assertOk();
        $before = $this->serviceRow($service);
        $stale = ['message' => 'This was changed somewhere else. Load the latest version and try again.'];

        $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['title' => 'The older title']])->assertConflict()->assertExactJson($stale);
        $this->api('PATCH', $this->serviceUri($service), ['revision' => 9, 'fields' => ['title' => 'A future title']])->assertConflict()->assertExactJson($stale);
        $this->api('POST', $this->serviceUri($service, 'publish'), ['revision' => 1])->assertConflict()->assertExactJson($stale);
        $this->api('POST', $this->serviceUri($service, 'archive'), ['revision' => 1])->assertConflict()->assertExactJson($stale);

        $this->assertSame($before, $this->serviceRow($service));
    }

    public function test_a_coach_whose_service_was_archived_elsewhere_is_told_so(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $service = $this->makeService($user);
        $this->api('POST', $this->serviceUri($service, 'archive'), ['revision' => 1])->assertOk();
        $before = $this->serviceRow($service);
        $archived = ['message' => "This service is archived, so it can't be changed."];

        $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['title' => 'From the older tab']])->assertConflict()->assertExactJson($archived);
        $this->api('POST', $this->serviceUri($service, 'publish'), ['revision' => 1, 'fields' => []])->assertConflict()->assertExactJson($archived);

        $this->assertSame($before, $this->serviceRow($service));
    }

    public function test_changing_to_online_removes_the_location_only_when_saved(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $service = $this->makeService($user, ServiceStatus::Published, $this->faceToFace());
        $before = $this->serviceRow($service);

        $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['delivery_format' => 'online', 'title' => 'x']])->assertUnprocessable();
        $this->assertSame($before, $this->serviceRow($service));

        $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['delivery_format' => 'online']])->assertOk()->assertJsonPath('data.fields.location', null);
        $row = $this->serviceRow($service);
        $this->assertSame([null, null, null, null], [$row['area_id'], $row['area_name'], $row['city_id'], $row['city_name']]);

        $this->api('PATCH', $this->serviceUri($service), ['revision' => 2, 'fields' => ['delivery_format' => 'both']])->assertUnprocessable()->assertJsonValidationErrors(['fields.location']);
        $this->api('PATCH', $this->serviceUri($service), ['revision' => 2, 'fields' => ['delivery_format' => 'both', 'location' => self::SAMPLE_CITY]])->assertOk();
    }

    public function test_an_archived_service_is_read_only(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $service = $this->makeService($user, ServiceStatus::Archived);
        $before = $this->serviceRow($service);

        $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['title' => 'A new title']])
            ->assertConflict()->assertExactJson(['message' => "This service is archived, so it can't be changed."]);
        $this->api('GET', $this->serviceUri($service))->assertOk()
            ->assertJsonPath('data.actions', ['edit' => false, 'publish' => false, 'unpublish' => false, 'archive' => false])
            ->assertJsonPath('data.issues', [])->assertJsonPath('data.availability.reasons', ['not_published']);

        $this->assertSame($before, $this->serviceRow($service));
    }

    public function test_protected_values_and_malformed_requests_are_refused(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $service = $this->makeService($user);
        $before = $this->serviceRow($service);

        foreach (['status' => 'published', 'restricted_at' => null, 'coach_profile_id' => 1, 'public_id' => 'x'] as $key => $value) {
            $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => [], $key => $value])->assertUnprocessable()->assertJsonValidationErrors([$key]);
            $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => [$key => $value]])->assertUnprocessable()->assertJsonValidationErrors(["fields.{$key}"]);
            $this->api('POST', $this->serviceUri($service, 'archive'), ['revision' => 1, $key => $value])->assertUnprocessable();
        }
        $this->api('PATCH', $this->serviceUri($service), ['fields' => ['title' => 'A new title']])->assertUnprocessable()->assertJsonValidationErrors(['revision']);
        $this->api('POST', $this->serviceUri($service, 'publish'), [])->assertUnprocessable()->assertJsonValidationErrors(['revision']);

        $this->assertSame($before, $this->serviceRow($service));
    }
}
