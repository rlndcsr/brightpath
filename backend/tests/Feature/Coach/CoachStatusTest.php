<?php

namespace Tests\Feature\Coach;

use App\Coach\Support\CoachRules;
use App\Enums\CoachState;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * GET /api/v1/coach: backend-confirmed state, workspace entry and capabilities in every state (contracts §1;
 * FR-073, FR-075, FR-079, FR-087; TR-002, TR-027 state level). Shapes are asserted exactly, so no extra key
 * (an ID, timestamp, basis or restriction detail) can appear unnoticed.
 */
class CoachStatusTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    private const URI = '/api/v1/coach';

    private const SUSPENDED_EXPLANATION = 'Your Coach participation is restricted. Some Coach features are unavailable.';

    private const NO_CAPABILITIES = [
        'start_onboarding' => false, 'edit_draft' => false, 'activate' => false,
        'view_dashboard' => false, 'view_profile' => false, 'edit_profile' => false, 'manage_photo' => false,
        'pause' => false, 'resume' => false, 'deactivate' => false, 'reactivate' => false,
        'view_services' => false, 'manage_services' => false, 'publish_services' => false,
    ];

    private function capabilities(array $granted): array
    {
        return array_merge(self::NO_CAPABILITIES, array_fill_keys($granted, true));
    }

    public function test_none_returns_the_introduction_entry_without_a_lifecycle_status(): void
    {
        $this->signedInCoach(CoachState::None);

        $this->api('GET', self::URI)->assertOk()->assertExactJson(['data' => [
            'state' => 'none',
            'entry' => 'introduction',
            'lifecycle_status' => null,
            'draft' => null,
            'activation' => ['available' => false],
            'capabilities' => $this->capabilities(['start_onboarding']),
        ]]);
    }

    public function test_activation_availability_follows_eligibility_without_reasons(): void
    {
        $user = $this->signedInCoach(CoachState::None);
        $this->enableCoachActivation($user);

        $response = $this->api('GET', self::URI)->assertOk();

        $response->assertJsonPath('data.activation', ['available' => true]);
        $this->assertSame(['available'], array_keys($response->json('data.activation')));
    }

    public function test_draft_returns_the_onboarding_entry_and_resume_step(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);

        $this->api('GET', self::URI)->assertOk()->assertExactJson(['data' => [
            'state' => 'draft',
            'entry' => 'onboarding',
            'lifecycle_status' => null,
            'draft' => ['resume_step' => 1],
            'activation' => ['available' => false],
            'capabilities' => $this->capabilities(['edit_draft', 'manage_photo']),
        ]]);

        $this->assertSame(1, CoachRules::resumeStep(1, $user->coachOnboardingDraft->data));
    }

    public function test_a_complete_eligible_draft_resumes_at_review_and_can_activate(): void
    {
        $user = $this->signedInCoach(CoachState::None);
        CoachOnboardingDraft::factory()->for($user)->complete()->create();
        $this->enableCoachActivation($user);

        $this->api('GET', self::URI)->assertOk()
            ->assertJsonPath('data.draft', ['resume_step' => 4])
            ->assertJsonPath('data.activation', ['available' => true])
            ->assertJsonPath('data.capabilities', $this->capabilities(['edit_draft', 'activate', 'manage_photo']));
    }

    public function test_resume_step_is_the_first_failing_step_capped_by_the_saved_step(): void
    {
        $user = $this->signedInCoach(CoachState::None);
        CoachOnboardingDraft::factory()->for($user)->create([
            'current_step' => 3,
            'data' => array_merge($this->completeDraftData(), ['skills' => []]),
        ]);

        $this->api('GET', self::URI)->assertOk()->assertJsonPath('data.draft', ['resume_step' => 2]);
    }

    public function test_active_returns_the_dashboard_entry_and_the_status_revision(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        CoachProfile::query()->where('user_id', $user->id)->update(['status_revision' => 3]);

        $this->api('GET', self::URI)->assertOk()->assertExactJson(['data' => [
            'state' => 'active',
            'entry' => 'dashboard',
            'lifecycle_status' => 'active',
            'status_revision' => 3,
            'draft' => null,
            'activation' => null,
            'capabilities' => $this->capabilities(['view_dashboard', 'view_profile', 'edit_profile', 'manage_photo', 'pause', 'deactivate', 'view_services', 'manage_services', 'publish_services']),
        ]]);
    }

    public function test_paused(): void
    {
        $this->signedInCoach(CoachState::Paused);

        $this->api('GET', self::URI)->assertOk()->assertExactJson(['data' => [
            'state' => 'paused',
            'entry' => 'dashboard',
            'lifecycle_status' => 'paused',
            'status_revision' => 1,
            'draft' => null,
            'activation' => null,
            'capabilities' => $this->capabilities(['view_dashboard', 'view_profile', 'edit_profile', 'manage_photo', 'resume', 'deactivate', 'view_services', 'manage_services']),
        ]]);
    }

    public function test_deactivated(): void
    {
        $this->signedInCoach(CoachState::Deactivated);

        $this->api('GET', self::URI)->assertOk()->assertExactJson(['data' => [
            'state' => 'deactivated',
            'entry' => 'profile',
            'lifecycle_status' => 'deactivated',
            'status_revision' => 1,
            'draft' => null,
            'activation' => null,
            'capabilities' => $this->capabilities(['view_profile', 'reactivate', 'view_services']),
        ]]);
    }

    public function test_ineligible_keeps_the_persisted_lifecycle_status(): void
    {
        $user = $this->signedInCoach(CoachState::Ineligible);

        $this->api('GET', self::URI)->assertOk()->assertExactJson(['data' => [
            'state' => 'ineligible',
            'entry' => 'profile',
            'lifecycle_status' => 'active',
            'status_revision' => 1,
            'draft' => null,
            'activation' => null,
            'capabilities' => $this->capabilities(['view_profile', 'pause', 'deactivate', 'view_services']),
        ]]);

        CoachProfile::query()->where('user_id', $user->id)->update(['participation_status' => 'paused']);

        $this->api('GET', self::URI)->assertOk()
            ->assertJsonPath('data.state', 'ineligible')
            ->assertJsonPath('data.lifecycle_status', 'paused')
            ->assertJsonPath('data.capabilities', $this->capabilities(['view_profile', 'deactivate', 'view_services']));
    }

    public function test_losing_and_restoring_eligibility_changes_no_persisted_value(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $before = CoachProfile::query()->where('user_id', $user->id)->first()->getAttributes();

        $this->disableCoachActivationFlag();
        $this->api('GET', self::URI)->assertOk()->assertJsonPath('data.state', 'ineligible');

        config(['brightpath.dev_coach_activation' => true]);
        $this->api('GET', self::URI)->assertOk()->assertJsonPath('data.state', 'active');

        $this->assertSame($before, CoachProfile::query()->where('user_id', $user->id)->first()->getAttributes());
    }

    public function test_suspended_returns_only_the_generic_allowlist(): void
    {
        $this->signedInCoach(CoachState::Suspended);

        $this->api('GET', self::URI)->assertOk()->assertExactJson(['data' => [
            'state' => 'suspended',
            'entry' => 'profile',
            'lifecycle_status' => 'suspended',
            'status_explanation' => self::SUSPENDED_EXPLANATION,
            'draft' => null,
            'activation' => null,
            'capabilities' => $this->capabilities(['view_profile', 'view_services']),
        ]]);
    }

    public function test_the_activation_basis_and_internal_values_are_never_returned(): void
    {
        foreach (CoachState::cases() as $state) {
            $this->jar = [];
            $user = $this->signedInCoach($state);

            $body = $this->api('GET', self::URI)->assertOk()->getContent();

            foreach (['basis', 'development', 'production', 'user_id', '"id"', 'restricted_at', 'activated_at', 'created_at', 'updated_at', 'reason', 'allowlist', $user->email] as $needle) {
                $this->assertStringNotContainsString($needle, $body, "{$state->value}: {$needle}");
            }
        }
    }

    public function test_an_unauthenticated_request_is_refused(): void
    {
        $this->api('GET', self::URI)->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_an_unknown_participation_status_returns_the_generic_500(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        CoachProfile::query()->where('user_id', $user->id)->update(['participation_status' => 'legacy']);

        $this->api('GET', self::URI)->assertStatus(500)
            ->assertExactJson(['message' => 'Something went wrong. Please try again.']);
    }
}
