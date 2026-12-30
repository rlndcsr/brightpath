<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachState;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * GET /api/v1/coach/dashboard (contracts §6; TR-010, TR-021 backend part, TR-027; FR-064 to FR-070, FR-077, FR-095,
 * FR-096). ViewDashboard per state, completeness and suggestions from saved data only, the readiness checklist, the
 * private verification rows and no metric values. Shapes are asserted exactly.
 */
class CoachDashboardTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    private const URI = '/api/v1/coach/dashboard';

    private const DENIED = ['message' => "This isn't available for your Coach profile right now."];

    private const NO_PROFILE = ['message' => 'No Coach profile found.'];

    private const PROFILE = '/api/v1/coach/profile';

    private function profileOf(User $user): CoachProfile
    {
        return CoachProfile::query()->where('user_id', $user->id)->firstOrFail();
    }

    // ─── ViewDashboard per state ─────────────────────────────────────────────

    /**
     * @return array<string, array{CoachState, int, ?array<string, string>}>
     */
    public static function stateCells(): array
    {
        return [
            'none' => [CoachState::None, 404, self::NO_PROFILE],
            'draft' => [CoachState::Draft, 404, self::NO_PROFILE],
            'active' => [CoachState::Active, 200, null],
            'paused' => [CoachState::Paused, 200, null],
            'deactivated' => [CoachState::Deactivated, 403, self::DENIED],
            'suspended' => [CoachState::Suspended, 403, self::DENIED],
            'ineligible' => [CoachState::Ineligible, 403, self::DENIED],
        ];
    }

    #[DataProvider('stateCells')]
    public function test_the_dashboard_enforces_view_dashboard_per_state(CoachState $state, int $status, ?array $body): void
    {
        $this->signedInCoach($state);

        $response = $this->api('GET', self::URI)->assertStatus($status);
        if ($body !== null) {
            $response->assertExactJson($body);
        }
    }

    public function test_a_suspended_coach_is_refused_the_same_body_whatever_the_underlying_status(): void
    {
        $bodies = [];
        foreach (['active', 'paused', 'deactivated'] as $participation) {
            $this->jar = [];
            $user = $this->signedInCoach(CoachState::Suspended);
            CoachProfile::query()->where('user_id', $user->id)->update(['participation_status' => $participation, 'status_revision' => 947]);
            $response = $this->api('GET', self::URI)->assertForbidden();
            $bodies[] = $response->getContent();
            $this->assertStringNotContainsString('947', $response->getContent());
        }

        $this->assertSame($bodies[0], $bodies[1]);
        $this->assertSame($bodies[0], $bodies[2]);
    }

    // ─── Shape ───────────────────────────────────────────────────────────────

    public function test_an_active_coach_reads_the_exact_dashboard(): void
    {
        $this->signedInCoach(CoachState::Active);

        // Required items only (70) with the factory profile: no photo, experience, education, certifications or links.
        $this->api('GET', self::URI)->assertOk()->assertExactJson(['data' => [
            'lifecycle_status' => 'active',
            'status_revision' => 1,
            'summary' => [
                'account_name' => ['first_name' => 'María José', 'last_name' => 'Dela Cruz'],
                'headline' => 'Laravel and web development coach',
                'skills' => ['Laravel'],
                'photo' => null,
            ],
            'completeness' => [
                'percent' => 70,
                'components' => [
                    ['key' => 'headline', 'weight' => 15, 'complete' => true],
                    ['key' => 'introduction', 'weight' => 20, 'complete' => true],
                    ['key' => 'languages', 'weight' => 10, 'complete' => true],
                    ['key' => 'learning_areas', 'weight' => 10, 'complete' => true],
                    ['key' => 'skills', 'weight' => 15, 'complete' => true],
                    ['key' => 'photo', 'weight' => 10, 'complete' => false],
                    ['key' => 'experience', 'weight' => 10, 'complete' => false],
                    ['key' => 'education', 'weight' => 3, 'complete' => false],
                    ['key' => 'certifications', 'weight' => 2, 'complete' => false],
                    ['key' => 'portfolio_links', 'weight' => 5, 'complete' => false],
                ],
                'suggestions' => ['photo', 'experience', 'portfolio_links', 'education', 'certifications'],
            ],
            'checklist' => [
                ['key' => 'profile_setup', 'state' => 'complete'],
                ['key' => 'identity_verification', 'state' => 'coming_soon'],
                ['key' => 'first_service', 'state' => 'incomplete'],
                ['key' => 'availability', 'state' => 'coming_soon'],
            ],
            'services' => ['published_count' => 0],
            'verification' => [
                ['type' => 'identity', 'status' => 'not_verified', 'available' => false],
                ['type' => 'credential', 'status' => 'not_verified', 'available' => false],
                ['type' => 'mobile', 'status' => 'not_verified', 'available' => false],
                ['type' => 'financial', 'status' => 'not_verified', 'available' => false],
            ],
        ]]);
    }

    public function test_a_paused_coach_sees_the_paused_status_and_its_status_revision(): void
    {
        $user = $this->signedInCoach(CoachState::Paused);
        CoachProfile::query()->where('user_id', $user->id)->update(['status_revision' => 4]);

        $this->api('GET', self::URI)->assertOk()
            ->assertJsonPath('data.lifecycle_status', 'paused')
            ->assertJsonPath('data.status_revision', 4);
    }

    public function test_the_dashboard_returns_only_the_published_count_and_no_ids_or_restriction_data(): void
    {
        $this->signedInCoach(CoachState::Active);

        $response = $this->api('GET', self::URI)->assertOk();
        $data = $response->json('data');

        $this->assertSame(['lifecycle_status', 'status_revision', 'summary', 'completeness', 'checklist', 'services', 'verification'], array_keys($data));
        $this->assertSame(['account_name', 'headline', 'skills', 'photo'], array_keys($data['summary']));
        // Feature 004 FR-056 supersedes OD-4c for this one figure.
        $this->assertSame(['published_count' => 0], $data['services']);
        foreach (['earnings', 'sessions', 'bookings', 'booking', 'revenue', '₱', 'user_id', 'restricted', '"revision"', 'participation', 'basis', 'badge', '"verified"'] as $needle) {
            $this->assertStringNotContainsString($needle, $response->getContent(), $needle);
        }
    }

    // ─── Completeness, suggestions and checklist from saved data ─────────────

    public function test_completeness_and_suggestions_follow_the_saved_data_after_a_save(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $photo = $this->uploadStagedPhoto($user);

        $this->api('PATCH', self::PROFILE, ['revision' => 1, 'photo_id' => $photo->public_id, 'fields' => [
            'experience' => 'Ten years of fictional experience.',
            'portfolio_links' => ['https://example.com/portfolio'],
        ]])->assertOk();

        $this->api('GET', self::URI)->assertOk()
            ->assertJsonPath('data.completeness.percent', 95)
            ->assertJsonPath('data.completeness.suggestions', ['education', 'certifications'])
            ->assertJsonPath('data.summary.photo.id', $photo->public_id);

        // Everything complete: 100 and no suggestion.
        $this->api('PATCH', self::PROFILE, ['revision' => 2, 'fields' => ['education' => 'BS Computer Science', 'certifications' => 'Fictional certificate']])->assertOk();
        $this->api('GET', self::URI)->assertOk()
            ->assertJsonPath('data.completeness.percent', 100)
            ->assertJsonPath('data.completeness.suggestions', []);

        // Removals lower it again (US6 independent test).
        $this->api('PATCH', self::PROFILE, ['revision' => 3, 'photo_id' => null, 'fields' => ['experience' => null, 'portfolio_links' => []]])->assertOk();
        $response = $this->api('GET', self::URI)->assertOk();
        $this->assertSame(75, $response->json('data.completeness.percent'));
        $this->assertSame(
            collect($response->json('data.completeness.components'))->where('complete', true)->sum('weight'),
            $response->json('data.completeness.percent'),
        );
    }

    public function test_an_unsaved_or_rejected_change_never_changes_completeness(): void
    {
        $this->signedInCoach(CoachState::Active);

        $this->api('PATCH', self::PROFILE, ['revision' => 1, 'fields' => ['experience' => 'Saved only if valid', 'headline' => 'Abcd']])->assertUnprocessable();

        $this->api('GET', self::URI)->assertOk()->assertJsonPath('data.completeness.percent', 70);
    }

    public function test_a_headline_edit_shows_in_the_summary_after_reload(): void
    {
        $this->signedInCoach(CoachState::Active);

        $this->api('PATCH', self::PROFILE, ['revision' => 1, 'fields' => ['headline' => 'Senior Laravel coach', 'skills' => ['Laravel', 'Web design']]])->assertOk();

        $this->api('GET', self::URI)->assertOk()
            ->assertJsonPath('data.summary.headline', 'Senior Laravel coach')
            ->assertJsonPath('data.summary.skills', ['Laravel', 'Web design']);
    }

    public function test_checklist_items_two_and_four_are_always_coming_soon(): void
    {
        foreach ([CoachState::Active, CoachState::Paused] as $state) {
            $this->jar = [];
            $this->signedInCoach($state);
            $this->api('GET', self::URI)->assertOk()->assertJsonPath('data.checklist', [
                ['key' => 'profile_setup', 'state' => 'complete'],
                ['key' => 'identity_verification', 'state' => 'coming_soon'],
                ['key' => 'first_service', 'state' => 'incomplete'],
                ['key' => 'availability', 'state' => 'coming_soon'],
            ]);
        }
    }

    public function test_item_one_is_complete_only_after_activation(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $this->api('GET', self::URI)->assertNotFound();

        // Activate the draft through the API, then the item is complete.
        $user = $this->makeCompleteDraft();
        $user->forceFill(['password' => static::PASSWORD])->save();
        $this->jar = [];
        $this->signIn($user->email)->assertOk();
        $this->api('GET', self::URI)->assertNotFound();
        $this->api('POST', '/api/v1/coach/onboarding-draft/activate', $this->draftTokens($user))->assertCreated();

        $this->api('GET', self::URI)->assertOk()
            ->assertJsonPath('data.checklist.0', ['key' => 'profile_setup', 'state' => 'complete'])
            ->assertJsonPath('data.status_revision', 1);
    }

    // ─── Ownership and eligibility ───────────────────────────────────────────

    public function test_the_dashboard_is_the_session_owners_only(): void
    {
        $ana = $this->signedInCoach(CoachState::Active);
        $this->api('PATCH', self::PROFILE, ['revision' => 1, 'fields' => ['headline' => 'Ana fictional headline']])->assertOk();

        $this->jar = [];
        $this->signedInCoach(CoachState::Active);

        $body = $this->api('GET', self::URI."?user_id={$ana->id}")->assertOk()->getContent();
        $this->assertStringNotContainsString('Ana fictional headline', $body);
    }

    public function test_an_eligibility_loss_denies_the_dashboard_but_not_the_profile(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $this->api('GET', self::URI)->assertOk();

        $this->removeFromCoachAllowlist($user);

        $this->api('GET', self::URI)->assertForbidden()->assertExactJson(self::DENIED);
        $this->api('GET', self::PROFILE)->assertOk()->assertJsonPath('data.read_only', true);
    }

    public function test_a_restriction_denies_the_dashboard_without_naming_a_cause(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        CoachProfile::query()->where('user_id', $user->id)->update(['restricted_at' => now()]);

        $this->api('GET', self::URI)->assertForbidden()->assertExactJson(self::DENIED);
    }
}
