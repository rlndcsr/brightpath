<?php

namespace Tests\Feature\CoachServices;

use App\Enums\CoachState;
use App\Enums\ServiceStatus;
use App\Models\CoachService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Concerns\InteractsWithServices;
use Tests\TestCase;

/** US2 and TR-004: publication, its single failing conditions and its atomicity (FR-029 to FR-033). */
class ServicePublicationTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, InteractsWithServices, RefreshDatabase;

    public function test_a_new_service_can_be_published_directly(): void
    {
        $this->signedInCoach(CoachState::Active);

        $this->api('POST', self::SERVICES, $this->creation($this->serviceFields(), 'publish'))->assertCreated()
            ->assertJsonPath('message', 'Service published.')
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.issues', [])
            ->assertJsonPath('data.availability', ['ready' => true, 'reasons' => []])
            ->assertJsonPath('data.actions', ['edit' => true, 'publish' => false, 'unpublish' => true, 'archive' => false]);
        $this->assertSame(ServiceStatus::Published, CoachService::query()->sole()->status);
    }

    public function test_a_refused_direct_publication_creates_nothing(): void
    {
        $this->signedInCoach(CoachState::Active);

        $this->api('POST', self::SERVICES, $this->creation(['title' => 'Only a title'], 'publish'))->assertUnprocessable()
            ->assertJsonCount(8, 'errors');
        $this->assertSame(0, CoachService::query()->count());
    }

    public function test_drafts_and_unpublished_services_are_published_with_or_without_changes(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        foreach ([ServiceStatus::Draft, ServiceStatus::Unpublished] as $status) {
            $plain = $this->makeService($user, $status);
            $this->api('POST', $this->serviceUri($plain, 'publish'), ['revision' => 1])->assertOk()
                ->assertJsonPath('data.status', 'published')->assertJsonPath('data.revision', 2);

            $changed = $this->makeService($user, $status, ['description' => null]);
            $this->api('POST', $this->serviceUri($changed, 'publish'), ['revision' => 1, 'fields' => $this->serviceFields(['price' => '100000'])])->assertOk()
                ->assertJsonPath('data.status', 'published')->assertJsonPath('data.fields.price', '100000.00');
        }
    }

    public function test_each_missing_requirement_alone_refuses_publication_and_changes_nothing(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        foreach ([
            'learning_area' => ['learning_area' => null], 'description' => ['description' => 'Too short'], 'skills' => ['skills' => []],
            'experience_level' => ['experience_level' => null], 'outcomes' => ['outcomes' => []], 'delivery_format' => ['delivery_format' => null],
            'location' => ['delivery_format' => 'both'], 'duration_minutes' => ['duration_minutes' => null], 'price' => ['price_centavos' => null],
        ] as $field => $attributes) {
            foreach ([ServiceStatus::Draft, ServiceStatus::Unpublished] as $status) {
                $service = $this->makeService($user, $status, $attributes);
                $before = $this->serviceRow($service);

                $errors = $this->api('POST', $this->serviceUri($service, 'publish'), ['revision' => 1])->assertUnprocessable()->json('errors');

                $this->assertSame(["fields.{$field}"], array_keys($errors));
                $this->assertSame($before, $this->serviceRow($service));
            }
        }
    }

    public function test_a_refused_publication_with_changes_keeps_the_previous_information_and_status(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $service = $this->makeService($user, ServiceStatus::Unpublished);
        $before = $this->serviceRow($service);

        $this->api('POST', $this->serviceUri($service, 'publish'), ['revision' => 1, 'fields' => ['title' => 'A new title', 'price' => '0.50']])
            ->assertUnprocessable()->assertJsonValidationErrors(['fields.price']);
        $this->api('POST', $this->serviceUri($service, 'publish'), ['revision' => 2, 'fields' => ['title' => 'A new title']])->assertConflict();

        $this->assertSame($before, $this->serviceRow($service));
    }

    public function test_a_paused_coach_cannot_publish_but_can_save(): void
    {
        $user = $this->signedInCoach(CoachState::Paused);
        $service = $this->makeService($user);
        $paused = ['message' => 'Your Coach participation is paused. Resume it to publish services.'];

        $this->api('POST', $this->serviceUri($service, 'publish'), ['revision' => 1])->assertForbidden()->assertExactJson($paused);
        $this->api('POST', self::SERVICES, $this->creation($this->serviceFields(), 'publish'))->assertForbidden()->assertExactJson($paused);
        $this->assertSame(1, CoachService::query()->count());

        $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['title' => 'Saved while paused']])->assertOk();
    }

    public function test_a_restricted_service_cannot_be_published(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        foreach ([ServiceStatus::Draft, ServiceStatus::Unpublished] as $status) {
            $service = $this->restrictService($this->makeService($user, $status));
            $before = $this->serviceRow($service);
            $this->api('POST', $this->serviceUri($service, 'publish'), ['revision' => 1, 'fields' => $this->serviceFields()])
                ->assertForbidden()->assertExactJson(['message' => "This service is restricted, so it can't be published."]);
            $this->assertSame($before, $this->serviceRow($service));
        }
    }

    public function test_publishing_changes_no_activation_or_verification_data(): void
    {
        foreach (['fictional', 'standard'] as $pathway) {
            $this->jar = [];
            $user = $pathway === 'fictional'
                ? $this->signedInCoach(CoachState::Active)
                : tap($this->makeStandardCoach(CoachState::Active, ['password' => self::PASSWORD]), fn ($user) => $this->signIn($user->email)->assertOk());
            $before = [$this->coachProfile($user)->getAttributes(), $user->fresh()->getAttributes()];

            $this->api('POST', self::SERVICES, $this->creation($this->serviceFields(), 'publish'))->assertCreated();

            $this->assertSame($before, [$this->coachProfile($user)->getAttributes(), $user->fresh()->getAttributes()]);
        }
    }
}
