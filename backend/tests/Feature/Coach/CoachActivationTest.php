<?php

namespace Tests\Feature\Coach;

use App\Enums\ActivationBasis;
use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Enums\CoachStatusEvent as CoachStatusEventType;
use App\Enums\ParticipationStatus;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\CoachStatusEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * POST /api/v1/coach/onboarding-draft/activate over HTTP (contracts §3; TR-004; FR-038 to FR-042; plan S1): the
 * check order and exact bodies, atomicity on an injected failure, the draft kept on every failure, the saved draft
 * (never request content) validated, exactly one Active profile, the repeat 409, and eligibility or account status
 * lost between Review and activation.
 */
class CoachActivationTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    private const URI = '/api/v1/coach/onboarding-draft/activate';

    private const ACTIVATION_UNAVAILABLE = ['message' => "Coach activation isn't available yet. Your draft is saved."];

    private const RELOAD = 'Reload the page and try again.';

    private function signedIn(User $user): User
    {
        $user->forceFill(['password' => static::PASSWORD])->save();
        $this->signIn($user->email)->assertOk();

        return $user;
    }

    private function activate(User $user, array $overrides = []): TestResponse
    {
        return $this->api('POST', self::URI, $this->draftTokens($user, $overrides));
    }

    private function profileCount(User $user): int
    {
        return CoachProfile::query()->where('user_id', $user->id)->count();
    }

    private function draftOf(User $user): ?CoachOnboardingDraft
    {
        return CoachOnboardingDraft::query()->where('user_id', $user->id)->first();
    }

    // ─── Success ─────────────────────────────────────────────────────────────

    public function test_activation_creates_exactly_one_active_profile_and_consumes_the_draft(): void
    {
        $user = $this->signedIn($this->makeCompleteDraft(data: [
            'experience' => 'Five years of fictional tutoring.',
            'portfolio_links' => ['https://example.com/portfolio'],
        ]));

        $response = $this->activate($user)->assertCreated();

        $status = $this->api('GET', '/api/v1/coach')->assertOk()->json('data');
        $response->assertExactJson(['message' => 'Your Coach profile is set up.', 'data' => $status]);
        $this->assertSame('active', $status['state']);
        $this->assertSame('dashboard', $status['entry']);
        $this->assertSame('active', $status['lifecycle_status']);
        $this->assertSame(1, $status['status_revision']);
        $this->assertNull($status['draft']);
        $this->assertNull($status['activation']);

        // The wording never implies verification, publication or bookings (FR-041), and the basis is never returned.
        // The capability key publish_services (Feature 004) is a flag, not wording.
        $body = str_replace('"publish_services"', '', strtolower((string) $response->getContent()));
        foreach (['verif', 'publish', 'book', 'basis', 'development'] as $word) {
            $this->assertStringNotContainsString($word, $body);
        }

        $this->assertSame(1, $this->profileCount($user));
        $profile = CoachProfile::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(ParticipationStatus::Active, $profile->participation_status);
        $this->assertSame(ActivationBasis::Development, $profile->activation_basis);
        $this->assertSame(1, $profile->revision);
        $this->assertSame(1, $profile->status_revision);
        $this->assertNull($profile->restricted_at);
        $this->assertSame('Laravel and web development coach', $profile->headline);
        $this->assertSame('Five years of fictional tutoring.', $profile->experience);
        $this->assertSame(['fil', 'en'], $profile->languages()->orderBy('position')->pluck('language')->all());
        $this->assertSame(['technology'], $profile->learningAreas()->orderBy('position')->pluck('learning_area')->all());
        $this->assertSame(['Laravel', 'Web design'], $profile->skills()->orderBy('position')->pluck('name')->all());

        $events = CoachStatusEvent::query()->get(); // one account in this test
        $this->assertCount(1, $events);
        $this->assertSame(CoachStatusEventType::Activated, $events->first()->event);

        $this->assertNull($this->draftOf($user));

        // Verification is untouched: activation is not identity or email verification.
        $this->assertNull(User::query()->findOrFail($user->id)->email_verified_at);
    }

    public function test_the_draft_photo_moves_to_the_profile_and_other_staged_photos_are_retired(): void
    {
        $user = $this->signedIn($this->makeCompleteDraft());
        $attached = $this->uploadStagedPhoto($user);
        $this->api('PATCH', '/api/v1/coach/onboarding-draft', $this->draftTokens($user, ['step' => 4, 'photo_id' => $attached->public_id]))->assertOk();
        $staged = $this->uploadStagedPhoto($user);

        $this->activate($user)->assertCreated();

        $profile = CoachProfile::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame($attached->id, $profile->photo_id);
        $this->assertPhotoState($attached, CoachPhotoState::Attached);
        $this->assertFileExists($this->photoFile($attached));
        $this->assertPhotoRetired($staged);
        $this->api('GET', "/api/v1/coach/photos/{$attached->public_id}")->assertOk();
        $this->api('GET', "/api/v1/coach/photos/{$staged->public_id}")->assertNotFound();
    }

    public function test_a_repeat_after_success_is_409_and_creates_nothing(): void
    {
        $user = $this->signedIn($this->makeCompleteDraft());
        $tokens = $this->draftTokens($user);

        $this->api('POST', self::URI, $tokens)->assertCreated();
        $this->api('POST', self::URI, $tokens)->assertConflict()->assertExactJson(['message' => 'You already have a Coach profile.']);
        $this->api('POST', self::URI, [])->assertConflict()->assertExactJson(['message' => 'You already have a Coach profile.']);

        $this->assertSame(1, $this->profileCount($user));
        $this->assertSame(1, CoachStatusEvent::query()->count());
    }

    // ─── Check order (contracts §3; M-14) ────────────────────────────────────

    public function test_without_a_draft_the_answer_is_404_before_validation(): void
    {
        $user = $this->signedInCoach(CoachState::None);

        $this->api('POST', self::URI, [])->assertNotFound()->assertExactJson(['message' => 'No onboarding draft found.']);
        $this->api('POST', self::URI, ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 1])->assertNotFound();
        $this->assertSame(0, $this->profileCount($user));
    }

    public function test_an_ineligible_draft_gets_the_activation_403_and_the_draft_is_kept(): void
    {
        $user = $this->signedIn($this->makeCompleteDraft(eligible: false));
        $before = $this->draftOf($user)->getAttributes();

        // Eligibility is checked before validation, and with valid tokens alike.
        $this->api('POST', self::URI, [])->assertForbidden()->assertExactJson(self::ACTIVATION_UNAVAILABLE);
        $this->activate($user)->assertForbidden()->assertExactJson(self::ACTIVATION_UNAVAILABLE);

        $this->assertSame($before, $this->draftOf($user)->getAttributes());
        $this->assertSame(0, $this->profileCount($user));
    }

    public function test_missing_or_malformed_tokens_are_422_and_create_nothing(): void
    {
        $user = $this->signedIn($this->makeCompleteDraft());

        $this->api('POST', self::URI, [])->assertUnprocessable()
            ->assertJsonPath('errors.draft_id.0', self::RELOAD)
            ->assertJsonPath('errors.revision.0', self::RELOAD);
        $this->api('POST', self::URI, ['draft_id' => ['x'], 'revision' => 'four'])->assertUnprocessable()
            ->assertJsonPath('errors.draft_id.0', self::RELOAD)
            ->assertJsonPath('errors.revision.0', self::RELOAD);

        $this->assertSame(0, $this->profileCount($user));
        $this->assertNotNull($this->draftOf($user));
    }

    public function test_request_content_cannot_supply_or_change_profile_information(): void
    {
        $user = $this->signedIn($this->makeCompleteDraft());

        foreach (['fields' => ['headline' => 'From the request'], 'headline' => 'From the request', 'user_id' => 1, 'activation_basis' => 'production', 'participation_status' => 'active'] as $key => $value) {
            $this->activate($user, [$key => $value])->assertUnprocessable()
                ->assertJsonPath("errors.{$key}.0", "This field can't be changed here.");
        }

        $this->assertSame(0, $this->profileCount($user));
    }

    public function test_stale_tokens_are_409_and_nothing_is_written(): void
    {
        $user = $this->signedIn($this->makeCompleteDraft());
        $before = $this->draftOf($user)->getAttributes();

        $this->activate($user, ['revision' => 99])->assertConflict()
            ->assertExactJson(['message' => 'This was changed somewhere else. Load the latest version and try again.']);
        $this->activate($user, ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA'])->assertConflict();

        $this->assertSame($before, $this->draftOf($user)->getAttributes());
        $this->assertSame(0, $this->profileCount($user));
    }

    public function test_an_old_tab_after_a_discard_gets_404(): void
    {
        $user = $this->signedIn($this->makeCompleteDraft());
        $tokens = $this->draftTokens($user);

        $this->api('POST', '/api/v1/coach/onboarding-draft/discard', $tokens)->assertOk();

        $this->api('POST', self::URI, $tokens)->assertNotFound()->assertExactJson(['message' => 'No onboarding draft found.']);
        $this->assertSame(0, $this->profileCount($user));
    }

    public function test_the_saved_draft_is_validated_with_the_strict_rules(): void
    {
        $user = $this->signedIn($this->makeCompleteDraft(data: ['introduction' => 'Too short.', 'skills' => []]));
        $before = $this->draftOf($user)->getAttributes();

        $this->activate($user)->assertUnprocessable()
            ->assertJsonPath('errors', [
                'fields.introduction' => ['Use 40 to 600 characters for your introduction.'],
                'fields.skills' => ['Add at least one skill.'],
            ]);

        $this->assertSame($before, $this->draftOf($user)->getAttributes());
        $this->assertSame(0, $this->profileCount($user));
    }

    // ─── Lost between Review and activation ──────────────────────────────────

    public function test_eligibility_lost_after_review_gives_the_activation_403_with_the_draft_preserved(): void
    {
        $user = $this->signedIn($this->makeCompleteDraft());
        $this->api('GET', '/api/v1/coach')->assertOk()->assertJsonPath('data.activation', ['available' => true]);

        $this->removeFromCoachAllowlist($user);

        $this->activate($user)->assertForbidden()->assertExactJson(self::ACTIVATION_UNAVAILABLE);
        $this->assertNotNull($this->draftOf($user));
        $this->assertSame(0, $this->profileCount($user));
        $this->api('GET', '/api/v1/coach')->assertOk()->assertJsonPath('data.activation', ['available' => false]);
    }

    public function test_an_account_suspended_after_review_is_refused_and_nothing_is_created(): void
    {
        $user = $this->signedIn($this->makeCompleteDraft());
        DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);

        $this->activate($user)->assertForbidden()->assertExactJson(['message' => "This account can't be used right now."]);
        $this->assertNotNull($this->draftOf($user));
        $this->assertSame(0, $this->profileCount($user));
    }

    // ─── Atomicity (plan S1) ─────────────────────────────────────────────────

    public function test_a_failure_inside_the_transaction_rolls_everything_back_and_keeps_the_draft(): void
    {
        $user = $this->signedIn($this->makeCompleteDraft());
        $photo = $this->uploadStagedPhoto($user);
        $this->api('PATCH', '/api/v1/coach/onboarding-draft', $this->draftTokens($user, ['step' => 4, 'photo_id' => $photo->public_id]))->assertOk();
        $other = $this->uploadStagedPhoto($user);
        $draftBefore = $this->draftOf($user)->getAttributes();

        // The event is the last write before the draft is deleted: failing there proves the earlier writes roll back.
        CoachStatusEvent::creating(fn () => throw new RuntimeException('Injected failure.'));

        $response = $this->activate($user)->assertStatus(500)
            ->assertExactJson(['message' => 'Something went wrong. Please try again.']);
        $this->assertStringNotContainsString('Injected', (string) $response->getContent());

        $this->assertSame(0, $this->profileCount($user));
        $this->assertSame(0, CoachStatusEvent::query()->count());
        $this->assertSame(0, DB::table('coach_profile_skills')->count());
        $this->assertSame($draftBefore, $this->draftOf($user)->getAttributes());
        $this->assertPhotoState($photo, CoachPhotoState::Attached);
        $this->assertPhotoState($other, CoachPhotoState::Staged);
        $this->assertSame(2, CoachPhoto::query()->where('user_id', $user->id)->count());
    }
}
