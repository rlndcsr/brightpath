<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachState;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Support\CoachImageFixtures;
use Tests\TestCase;

/**
 * CSRF protection on every Coach write (contracts §0.1, §0.3 step 2; TR-030; FR-066). Runs as "local" (like
 * ProfileCsrfTest), because the framework skips CSRF verification while the environment is "testing". The
 * environment is switched through setEnvironment(), which pins the testing photo directory first. A refused request
 * writes nothing. Grown by every later Coach write route.
 */
class CoachCsrfTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    private const EXPIRED = ['message' => 'Your session expired. Please try again.'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setEnvironment('local');
    }

    /**
     * A snapshot of every Coach row of the account.
     *
     * @return array<string, mixed>
     */
    private function coachRows(User $user): array
    {
        return [
            'draft' => CoachOnboardingDraft::query()->where('user_id', $user->id)->first()?->getAttributes(),
            'profile' => CoachProfile::query()->where('user_id', $user->id)->first()?->getAttributes(),
            'photos' => CoachPhoto::query()->where('user_id', $user->id)->orderBy('id')->get()->map->getAttributes()->all(),
        ];
    }

    public function test_draft_writes_without_a_token_are_refused_and_write_nothing(): void
    {
        $none = $this->signedInCoach(CoachState::None);
        $this->api('POST', '/api/v1/coach/onboarding-draft', [], [], false)
            ->assertStatus(419)->assertExactJson(self::EXPIRED);
        $this->assertSame(['draft' => null, 'profile' => null, 'photos' => []], $this->coachRows($none));

        $this->jar = [];
        $user = $this->signedInCoach(CoachState::Draft);
        $before = $this->coachRows($user);

        $this->api('PATCH', '/api/v1/coach/onboarding-draft', $this->draftTokens($user, ['step' => 1, 'fields' => ['headline' => 'Forged']]), [], false)
            ->assertStatus(419)->assertExactJson(self::EXPIRED);
        $this->api('POST', '/api/v1/coach/onboarding-draft/discard', $this->draftTokens($user), [], false)
            ->assertStatus(419)->assertExactJson(self::EXPIRED);

        $this->assertSame($before, $this->coachRows($user));
    }

    public function test_photo_writes_without_a_token_are_refused_and_write_nothing(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $staged = $this->uploadStagedPhoto($user);
        $before = $this->coachRows($user);

        $this->uploadPhoto(CoachImageFixtures::jpegBaseline(), withCsrf: false)
            ->assertStatus(419)->assertExactJson(self::EXPIRED);
        $this->uploadPhoto(CoachImageFixtures::jpegBaseline(), headers: ['X-CSRF-TOKEN' => 'not-the-session-token'])
            ->assertStatus(419)->assertExactJson(self::EXPIRED);
        $this->api('POST', "/api/v1/coach/photos/{$staged->public_id}/discard", [], [], false)
            ->assertStatus(419)->assertExactJson(self::EXPIRED);

        $this->assertSame($before, $this->coachRows($user));

        // With the token from the CSRF cookie both succeed.
        $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertCreated();
    }

    public function test_activation_without_a_token_is_refused_and_writes_nothing(): void
    {
        $user = $this->makeCompleteDraft();
        $user->forceFill(['password' => static::PASSWORD])->save();
        $this->signIn($user->email)->assertOk();
        $before = $this->coachRows($user);

        $this->api('POST', '/api/v1/coach/onboarding-draft/activate', $this->draftTokens($user), [], false)
            ->assertStatus(419)->assertExactJson(self::EXPIRED);
        $this->api('POST', '/api/v1/coach/onboarding-draft/activate', $this->draftTokens($user), ['X-CSRF-TOKEN' => 'not-the-session-token'])
            ->assertStatus(419)->assertExactJson(self::EXPIRED);

        $this->assertSame($before, $this->coachRows($user));

        // With the token from the CSRF cookie it succeeds.
        $this->api('POST', '/api/v1/coach/onboarding-draft/activate', $this->draftTokens($user))->assertCreated();
    }

    public function test_a_profile_save_without_a_token_is_refused_and_writes_nothing(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $before = $this->coachRows($user);
        $body = ['revision' => 1, 'fields' => ['headline' => 'Forged headline']];

        $this->api('PATCH', '/api/v1/coach/profile', $body, [], false)->assertStatus(419)->assertExactJson(self::EXPIRED);
        $this->api('PATCH', '/api/v1/coach/profile', $body, ['X-CSRF-TOKEN' => 'not-the-session-token'])->assertStatus(419)->assertExactJson(self::EXPIRED);

        $this->assertSame($before, $this->coachRows($user));

        // With the token from the CSRF cookie it succeeds.
        $this->api('PATCH', '/api/v1/coach/profile', $body)->assertOk();
    }

    public function test_lifecycle_actions_without_a_token_are_refused_and_write_nothing(): void
    {
        foreach (['pause' => CoachState::Active, 'resume' => CoachState::Paused, 'deactivate' => CoachState::Active, 'reactivate' => CoachState::Deactivated] as $action => $state) {
            $this->jar = [];
            $user = $this->signedInCoach($state);
            $before = $this->coachRows($user);
            $body = $action === 'deactivate' ? [] : ['status_revision' => 1];
            $uri = "/api/v1/coach/participation/{$action}";

            $this->api('POST', $uri, $body, [], false)->assertStatus(419)->assertExactJson(self::EXPIRED);
            $this->api('POST', $uri, $body, ['X-CSRF-TOKEN' => 'not-the-session-token'])->assertStatus(419)->assertExactJson(self::EXPIRED);
            $this->assertSame($before, $this->coachRows($user), $action);

            // With the token from the CSRF cookie it succeeds.
            $this->api('POST', $uri, $body)->assertOk();
        }
    }

    public function test_a_wrong_token_is_refused(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $before = $this->coachRows($user);

        $this->api('PATCH', '/api/v1/coach/onboarding-draft', $this->draftTokens($user, ['step' => 1]), ['X-CSRF-TOKEN' => 'not-the-session-token'])
            ->assertStatus(419)->assertExactJson(self::EXPIRED);

        $this->assertSame($before, $this->coachRows($user));
    }

    public function test_csrf_is_checked_before_authentication(): void
    {
        $this->api('POST', '/api/v1/coach/onboarding-draft', [], [], false)
            ->assertStatus(419)->assertExactJson(self::EXPIRED);
    }

    public function test_the_token_from_the_csrf_cookie_is_accepted(): void
    {
        $user = $this->signedInCoach(CoachState::None);

        $this->api('POST', '/api/v1/coach/onboarding-draft', [])->assertCreated();
        $this->api('PATCH', '/api/v1/coach/onboarding-draft', $this->draftTokens($user, ['step' => 1]))->assertOk();
        $this->api('POST', '/api/v1/coach/onboarding-draft/discard', $this->draftTokens($user))->assertOk();
    }
}
