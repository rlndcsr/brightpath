<?php

namespace Tests\Feature\CoachServices;

use App\CoachServices\Locations\LocationReference;
use App\CoachServices\ServiceRules;
use App\Enums\CoachState;
use App\Enums\ServiceStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Concerns\InteractsWithServices;
use Tests\TestCase;

/**
 * A missing or damaged location file stops only what needs a trustworthy place. It is never read as a valid empty list,
 * and no saved place is called outdated because of it (FR-012, FR-067).
 */
class LocationReferenceUnavailableTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, InteractsWithServices, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->forgetInstance(LocationReference::class);
        $this->app->singleton(LocationReference::class, fn () => LocationReference::load(storage_path('framework/testing/no-such-reference.json')));
    }

    public function test_the_location_list_is_a_retryable_error_without_internal_details(): void
    {
        $this->signedInCoach(CoachState::Active);

        $this->api('GET', '/api/v1/coach/service-locations')->assertStatus(503)
            ->assertExactJson(['message' => "Locations can't be loaded right now. Please try again later."]);

        $this->jar = [];
        $this->signedInCoach(CoachState::Draft);
        $this->api('GET', '/api/v1/coach/service-locations')->assertNotFound();
    }

    public function test_online_services_and_the_whole_lifecycle_keep_working(): void
    {
        $this->signedInCoach(CoachState::Active);

        $id = $this->api('POST', self::SERVICES, $this->creation($this->serviceFields(), 'publish'))->assertCreated()
            ->assertJsonPath('data.availability.ready', true)->json('data.id');
        $uri = self::SERVICES."/{$id}";
        $this->api('PATCH', $uri, ['revision' => 1, 'fields' => ['title' => 'Another title']])->assertOk();
        $this->api('POST', "{$uri}/unpublish", ['revision' => 2])->assertOk();
        $this->api('POST', "{$uri}/publish", ['revision' => 3])->assertOk();
        $this->api('POST', "{$uri}/unpublish", ['revision' => 4])->assertOk();
        $this->api('POST', "{$uri}/archive", ['revision' => 5])->assertOk()->assertJsonPath('data.status', 'archived');
    }

    public function test_a_saved_place_stays_visible_unchanged_and_withdrawable_but_is_not_published(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $issue = [['field' => 'location', 'kind' => 'unavailable', 'message' => ServiceRules::LOCATION_UNAVAILABLE]];
        $draft = $this->makeService($user, ServiceStatus::Draft, $this->faceToFace());
        $published = $this->makeService($user, ServiceStatus::Published, $this->faceToFace());

        $this->api('GET', self::SERVICES)->assertOk()->assertJsonCount(2, 'data');
        $this->api('GET', $this->serviceUri($draft))->assertOk()->assertJsonPath('data.issues', $issue)
            ->assertJsonPath('data.fields.location.city.name', 'Sample City');
        $this->api('GET', $this->serviceUri($published))->assertOk()->assertJsonPath('data.issues', $issue)
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.availability', ['ready' => false, 'reasons' => ['location_unavailable']]);

        // An unchanged place can be kept in a Draft; a new one, a publication and a save of a Published service cannot.
        $this->api('PATCH', $this->serviceUri($draft), ['revision' => 1, 'fields' => ['title' => 'Another title', 'location' => self::SAMPLE_CITY]])->assertOk();
        $rows = [$this->serviceRow($draft), $this->serviceRow($published)];
        foreach ([
            ['PATCH', $this->serviceUri($draft), ['revision' => 2, 'fields' => ['location' => ['area_id' => 'TEST-A2', 'city_id' => 'TEST-C3']]]],
            ['POST', $this->serviceUri($draft, 'publish'), ['revision' => 2]],
            ['PATCH', $this->serviceUri($published), ['revision' => 1, 'fields' => ['title' => 'Another title']]],
            ['POST', self::SERVICES, $this->creation($this->serviceFields(['delivery_format' => 'both', 'location' => self::SAMPLE_CITY]), 'publish')],
        ] as [$method, $uri, $input]) {
            $this->assertSame(['fields.location' => [ServiceRules::LOCATION_UNAVAILABLE]], $this->api($method, $uri, $input)->assertUnprocessable()->json('errors'));
        }
        $this->assertSame($rows, [$this->serviceRow($draft), $this->serviceRow($published)]);

        $this->api('POST', $this->serviceUri($published, 'unpublish'), ['revision' => 1])->assertOk()->assertJsonPath('data.fields.location.area.name', 'Testland Province');
        $this->api('POST', $this->serviceUri($published, 'archive'), ['revision' => 2])->assertOk();
        $this->api('POST', $this->serviceUri($draft, 'publish'), ['revision' => 2, 'fields' => ['delivery_format' => 'online']])->assertOk()
            ->assertJsonPath('data.fields.location', null);
    }
}
