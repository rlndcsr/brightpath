<?php

namespace Tests\Feature\Coach;

use App\Coach\CoachRestrictionService;
use App\EmailVerification\VerificationToken;
use App\Enums\ActivationBasis;
use App\Enums\CoachActorType;
use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Enums\CoachStatusEvent as StatusEventType;
use App\Enums\RestrictionReasonCategory;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\CoachStatusEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Support\CoachImageFixtures;
use Tests\TestCase;

/**
 * The local standard activation pathway over HTTP (Feature 003 T044; research R14, PD-E; FR-033, FR-046, FR-048 to
 * FR-052, FR-061, SPR-010, SPR-011; TR-008, TR-015, TR-016; US6-1 to US6-13; SC-008, SC-012, SC-013).
 *
 * The pathway is enabled per test in memory (environment "local" and its setting), like the fictional-path tests; no
 * account here is allowlisted unless a test says so. The existing activation request, action and workspace are used:
 * there is no second activation path (FR-061).
 */
class LocalStandardActivationTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    private const ACTIVATE = '/api/v1/coach/onboarding-draft/activate';

    private const CONFIRM = '/api/v1/auth/email-verification/confirm';

    private const ACTIVATION_UNAVAILABLE = ['message' => "Coach activation isn't available yet. Your draft is saved."];

    private const DENIED = ['message' => "This isn't available for your Coach profile right now."];

    /** A signed-in account with a complete draft and, optionally, verification evidence. Never allowlisted. */
    private function draftAccount(bool $verified = true, string $email = 'standard.coach@example.com'): User
    {
        $user = $this->makeCoachAccount(['email' => $email, 'password' => static::PASSWORD]);
        CoachOnboardingDraft::factory()->for($user)->complete()->create();
        if ($verified) {
            $this->giveVerificationEvidence($user);
        }
        $this->signIn($user->email)->assertOk();

        return $user->fresh();
    }

    /** The draft, its photo and every Coach row, to prove a denial changed nothing. */
    private function coachSnapshot(User $user): array
    {
        return [
            CoachOnboardingDraft::query()->where('user_id', $user->id)->first()?->getAttributes(),
            CoachPhoto::query()->where('user_id', $user->id)->orderBy('id')->get()->map->getAttributes()->all(),
            CoachProfile::query()->where('user_id', $user->id)->count(),
            CoachStatusEvent::query()->count(),
        ];
    }

    private function attachDraftPhoto(User $user): CoachPhoto
    {
        $photo = $this->makePhoto($user, CoachPhotoState::Attached);
        CoachOnboardingDraft::query()->where('user_id', $user->id)->update(['photo_id' => $photo->id]);

        return $photo;
    }

    private function assertActivationDenied(User $user): void
    {
        $before = $this->coachSnapshot($user);

        $this->api('GET', '/api/v1/coach')->assertOk()
            ->assertJsonPath('data.activation', ['available' => false])
            ->assertJsonPath('data.capabilities.activate', false);
        $this->api('POST', self::ACTIVATE, $this->draftTokens($user))
            ->assertForbidden()->assertExactJson(self::ACTIVATION_UNAVAILABLE);

        $this->assertSame($before, $this->coachSnapshot($user), 'The draft and draft photo are unchanged.');
        $this->assertNotNull($before[0], 'The draft is kept.');
        $this->assertSame(0, CoachProfile::query()->where('user_id', $user->id)->count());
    }

    /** The draft can still be saved, resumed and discarded after a denial (US6-7). */
    private function assertDraftStillUsable(User $user): void
    {
        $this->api('GET', '/api/v1/coach/onboarding-draft')->assertOk();
        $this->api('PATCH', '/api/v1/coach/onboarding-draft', $this->draftTokens($user, ['step' => 1,
            'fields' => ['headline' => 'Still editing my draft']]))->assertOk();
        $this->api('POST', '/api/v1/coach/onboarding-draft/discard', $this->draftTokens($user))->assertOk();
    }

    private function basisRow(User $user): array
    {
        $profile = CoachProfile::query()->where('user_id', $user->id)->sole();

        return [
            DB::table('coach_profiles')->where('id', $profile->id)->value('activation_basis'),
            DB::table('coach_status_events')->where('coach_profile_id', $profile->id)->pluck('activation_basis', 'event')->all(),
        ];
    }

    // ─── Permitted (US6-1, US6-6, TR-015, TR-016) ──────────────────────────────

    public function test_an_account_verified_through_the_confirmation_journey_activates_once_with_basis_local_standard(): void
    {
        $user = $this->draftAccount(verified: false);
        $this->enableLocalStandardActivation();
        $token = str_pad('StandardActivationFixtureToken', 43, 'x');
        DB::table('email_verifications')->insert([
            'user_id' => $user->id, 'email_hash' => VerificationToken::emailHash($user->email),
            'token_hash' => VerificationToken::hash($token), 'status' => 'sent', 'requested_at' => now(),
            'expires_at' => now()->addMinutes(60), 'sent_at' => now(), 'consumed_at' => null,
        ]);

        $this->api('GET', '/api/v1/coach')->assertOk()->assertJsonPath('data.activation', ['available' => false]);
        $this->api('POST', self::CONFIRM, ['token' => $token])->assertOk()->assertJsonPath('data.status', 'verified');

        // Verification alone creates nothing (US6-6, FR-033).
        $this->assertSame(0, CoachProfile::query()->count());
        $this->assertSame(0, CoachStatusEvent::query()->count());
        $this->assertNotNull(CoachOnboardingDraft::query()->where('user_id', $user->id)->first());
        $this->api('GET', '/api/v1/coach')->assertOk()
            ->assertJsonPath('data.state', 'draft')
            ->assertJsonPath('data.activation', ['available' => true])
            ->assertJsonPath('data.capabilities.activate', true);

        $response = $this->api('POST', self::ACTIVATE, $this->draftTokens($user))->assertCreated();

        $this->assertStringNotContainsString('activation_basis', $response->getContent());
        $this->assertStringNotContainsString('local_standard', $response->getContent());
        $this->assertSame(1, CoachProfile::query()->count());
        $profile = CoachProfile::query()->sole();
        $this->assertSame(ActivationBasis::LocalStandard, $profile->activation_basis);
        $this->assertSame(['local_standard', ['activated' => 'local_standard']], $this->basisRow($user));
        $this->assertSame(1, CoachStatusEvent::query()->where('event', StatusEventType::Activated->value)->count());
        $this->assertNull(CoachOnboardingDraft::query()->where('user_id', $user->id)->first(), 'The draft is consumed.');

        $status = $this->api('GET', '/api/v1/coach')->assertOk()->assertJsonPath('data.state', 'active');
        $this->assertStringNotContainsString('local_standard', $status->getContent());
        $this->api('GET', '/api/v1/coach/dashboard')->assertOk();

        // Duplicate-safe: a repeated activation creates nothing more.
        $this->api('POST', self::ACTIVATE, ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 1])->assertStatus(409);
        $this->assertSame(1, CoachProfile::query()->count());
        $this->assertSame(1, CoachStatusEvent::query()->count());
    }

    public function test_activation_never_changes_the_verification_data(): void
    {
        $user = $this->draftAccount();
        $this->enableLocalStandardActivation();
        $before = [DB::table('users')->where('id', $user->id)->value('email_verified_at'), DB::table('email_verifications')->get()];

        $this->api('POST', self::ACTIVATE, $this->draftTokens($user))->assertCreated();

        $this->assertEquals($before, [DB::table('users')->where('id', $user->id)->value('email_verified_at'), DB::table('email_verifications')->get()]);
    }

    public function test_the_fictional_path_takes_precedence_and_records_development_when_both_admit(): void
    {
        $user = $this->draftAccount(email: 'both.paths@example.com');
        $this->enableLocalStandardActivation();
        $this->enableCoachActivation($user);

        $this->api('POST', self::ACTIVATE, $this->draftTokens($user))->assertCreated();

        $this->assertSame(['development', ['activated' => 'development']], $this->basisRow($user));
    }

    public function test_a_designated_fictional_account_activates_unchanged_whether_verified_or_not(): void
    {
        foreach ([false, true] as $verified) {
            $user = $this->draftAccount($verified, $verified ? 'designated.verified@example.com' : 'designated.unverified@example.com');
            $this->enableCoachActivation($user);

            $this->api('POST', self::ACTIVATE, $this->draftTokens($user))->assertCreated();
            $this->assertSame(['development', ['activated' => 'development']], $this->basisRow($user));
            $this->api('POST', '/api/v1/auth/logout')->assertOk();
        }
    }

    // ─── Denied (US6-2 to US6-5, US6-7, US6-13, TR-015) ────────────────────────

    public function test_the_setting_off_denies_and_keeps_the_draft_and_its_photo(): void
    {
        $user = $this->draftAccount();
        $this->attachDraftPhoto($user);
        $this->setEnvironment('local');

        $this->assertActivationDenied($user);
        $this->assertDraftStillUsable($user);
    }

    public function test_an_unverified_account_is_denied_and_keeps_the_draft_and_its_photo(): void
    {
        $user = $this->draftAccount(verified: false);
        $this->attachDraftPhoto($user);
        $this->enableLocalStandardActivation();

        $this->assertActivationDenied($user);
        $this->assertDraftStillUsable($user);
    }

    public function test_a_manual_verified_timestamp_without_evidence_is_denied(): void
    {
        $user = $this->draftAccount(verified: false);
        User::query()->whereKey($user->id)->update(['email_verified_at' => now()]);
        $this->enableLocalStandardActivation();

        $this->assertActivationDenied($user);
    }

    public function test_evidence_of_a_former_address_is_denied(): void
    {
        $user = $this->draftAccount(email: 'former.address@example.com');
        // Feature 003 has no email change path; the test changes the stored fixture directly.
        DB::table('users')->where('id', $user->id)->update(['email' => 'current.address@example.com']);
        $this->enableLocalStandardActivation();

        $this->assertActivationDenied($user);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonLocalEnvironments(): array
    {
        return ['testing' => ['testing'], 'staging' => ['staging'], 'production' => ['production']];
    }

    #[DataProvider('nonLocalEnvironments')]
    public function test_a_non_local_environment_denies_with_both_settings_on(string $environment): void
    {
        $standard = $this->draftAccount(email: 'standard.nonlocal@example.com');
        $this->enableLocalStandardActivation();
        config(['brightpath.dev_coach_activation' => true]);
        $this->setEnvironment($environment);

        $this->assertActivationDenied($standard);
        $this->api('POST', '/api/v1/auth/logout')->assertOk();

        // A designated, verified account is denied too, and no production basis is ever recorded.
        $designated = $this->draftAccount(email: 'designated.nonlocal@example.com');
        $this->allowlistForCoachActivation($designated->email);
        $this->assertActivationDenied($designated);
        $this->assertSame(0, DB::table('coach_profiles')->where('activation_basis', 'production')->count());
    }

    public function test_a_non_active_account_is_refused_by_the_account_status_rule(): void
    {
        $user = $this->draftAccount();
        $this->enableLocalStandardActivation();
        User::query()->whereKey($user->id)->update(['status' => 'suspended']);

        $this->api('POST', self::ACTIVATE, $this->draftTokens($user))
            ->assertForbidden()->assertExactJson(['message' => "This account can't be used right now."]);
        $this->assertSame(0, CoachProfile::query()->count());
        $this->assertNotNull(CoachOnboardingDraft::query()->where('user_id', $user->id)->first());
    }

    public function test_an_unauthenticated_request_is_refused(): void
    {
        $this->enableLocalStandardActivation();

        $this->api('POST', self::ACTIVATE, ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 1])
            ->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        $this->assertSame(0, CoachProfile::query()->count());
    }

    public function test_invalid_draft_information_is_refused_with_the_specific_requirement(): void
    {
        $user = $this->draftAccount();
        $this->enableLocalStandardActivation();
        CoachOnboardingDraft::query()->where('user_id', $user->id)->update(['data' => json_encode(array_merge(
            $this->completeDraftData(), ['headline' => null],
        ))]);
        $before = $this->coachSnapshot($user);

        $errors = $this->api('POST', self::ACTIVATE, $this->draftTokens($user))->assertUnprocessable()->json('errors');

        $this->assertSame(['fields.headline' => ['Enter a professional headline.']], $errors);
        $this->assertSame($before, $this->coachSnapshot($user));
    }

    public function test_an_existing_coach_profile_is_refused(): void
    {
        $user = $this->makeStandardCoach(CoachState::Active, ['password' => static::PASSWORD]);
        $this->signIn($user->email)->assertOk();

        $this->api('POST', self::ACTIVATE, ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 1])
            ->assertStatus(409)->assertExactJson(['message' => 'You already have a Coach profile.']);
        $this->assertSame(1, CoachProfile::query()->count());
        $this->assertSame(0, CoachStatusEvent::query()->count());
    }

    // ─── Continuing eligibility (US6-9 to US6-11, FR-052, TR-015) ──────────────

    public function test_the_workspace_and_lifecycle_work_while_the_conditions_hold(): void
    {
        $user = $this->makeStandardCoach(CoachState::Active, ['password' => static::PASSWORD]);
        $this->signIn($user->email)->assertOk();

        $this->api('GET', '/api/v1/coach')->assertOk()->assertJsonPath('data.state', 'active');
        $this->api('GET', '/api/v1/coach/dashboard')->assertOk();
        $this->api('PATCH', '/api/v1/coach/profile', ['revision' => 1, 'fields' => ['headline' => 'Standard coach headline']])
            ->assertOk()->assertJsonPath('data.profile.headline', 'Standard coach headline');

        // Photo upload, attach, replacement and removal.
        $first = $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertCreated()->json('data.photo.id');
        $this->api('PATCH', '/api/v1/coach/profile', ['revision' => 2, 'photo_id' => $first])->assertOk()
            ->assertJsonPath('data.profile.photo.id', $first);
        $second = $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertCreated()->json('data.photo.id');
        $this->api('PATCH', '/api/v1/coach/profile', ['revision' => 3, 'photo_id' => $second])->assertOk()
            ->assertJsonPath('data.profile.photo.id', $second);
        $this->api('PATCH', '/api/v1/coach/profile', ['revision' => 4, 'photo_id' => null])->assertOk()
            ->assertJsonPath('data.profile.photo', null);

        // Pause, resume, deactivate, reactivate.
        $this->api('POST', '/api/v1/coach/participation/pause', ['status_revision' => 1])->assertOk()
            ->assertJsonPath('data.lifecycle_status', 'paused');
        $this->api('POST', '/api/v1/coach/participation/resume', ['status_revision' => 2])->assertOk()
            ->assertJsonPath('data.lifecycle_status', 'active');
        $this->api('POST', '/api/v1/coach/participation/deactivate', [])->assertOk()
            ->assertJsonPath('data.lifecycle_status', 'deactivated');
        $this->api('POST', '/api/v1/coach/participation/reactivate', ['status_revision' => 4])->assertOk()
            ->assertJsonPath('data.lifecycle_status', 'active');

        $this->assertSame('local_standard', DB::table('coach_profiles')->where('user_id', $user->id)->value('activation_basis'));
    }

    /**
     * @return array<string, array{string, CoachState}>
     */
    public static function lossesAndStates(): array
    {
        $cells = [];
        foreach (['setting disabled', 'testing environment', 'staging environment', 'production environment'] as $cause) {
            foreach ([CoachState::Active, CoachState::Paused, CoachState::Deactivated] as $state) {
                $cells["{$cause}, {$state->value}"] = [$cause, $state];
            }
        }

        return $cells;
    }

    private function lose(string $cause): void
    {
        match ($cause) {
            'setting disabled' => $this->disableLocalStandardActivation(),
            'testing environment' => $this->setEnvironment('testing'),
            'staging environment' => $this->setEnvironment('staging'),
            'production environment' => $this->setEnvironment('production'),
        };
    }

    #[DataProvider('lossesAndStates')]
    public function test_losing_the_pathway_withholds_capabilities_without_changing_status_and_restoring_resumes_nothing(string $cause, CoachState $state): void
    {
        $user = $this->makeStandardCoach($state, ['password' => static::PASSWORD]);
        $this->signIn($user->email)->assertOk();
        $profileBefore = CoachProfile::query()->where('user_id', $user->id)->sole()->getAttributes();
        $revision = $profileBefore['status_revision'];

        $this->lose($cause);

        $status = $this->api('GET', '/api/v1/coach')->assertOk()
            ->assertJsonPath('data.lifecycle_status', $state->value)
            ->assertJsonPath('data.state', $state === CoachState::Deactivated ? 'deactivated' : 'ineligible');
        $flags = $status->json('data.capabilities');
        foreach (['view_dashboard', 'edit_profile', 'manage_photo', 'resume', 'reactivate'] as $dependent) {
            $this->assertFalse($flags[$dependent], $dependent);
        }
        $this->api('GET', '/api/v1/coach/dashboard')->assertForbidden()->assertExactJson(self::DENIED);
        $this->api('PATCH', '/api/v1/coach/profile', ['revision' => 1, 'fields' => ['headline' => 'Not permitted now']])
            ->assertForbidden()->assertExactJson(self::DENIED);
        $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertForbidden()->assertExactJson(self::DENIED);
        foreach (['resume', 'reactivate'] as $action) {
            $this->api('POST', "/api/v1/coach/participation/{$action}", ['status_revision' => $revision])
                ->assertForbidden()->assertExactJson(self::DENIED);
        }
        $this->api('GET', '/api/v1/coach/profile')->assertOk();
        $this->api('GET', '/api/v1/auth/me')->assertOk();
        $this->assertSame($profileBefore, CoachProfile::query()->where('user_id', $user->id)->sole()->getAttributes());

        // Restoring changes nothing by itself: no resume, no reactivation, no event.
        $this->enableLocalStandardActivation();
        $this->api('GET', '/api/v1/coach')->assertOk()
            ->assertJsonPath('data.state', $state->value)
            ->assertJsonPath('data.lifecycle_status', $state->value)
            ->assertJsonPath('data.status_revision', $revision);
        $this->assertSame($profileBefore, CoachProfile::query()->where('user_id', $user->id)->sole()->getAttributes());
        $this->assertSame(0, CoachStatusEvent::query()->count());
    }

    public function test_losing_the_verification_evidence_withholds_capabilities_without_changing_status(): void
    {
        $user = $this->makeStandardCoach(CoachState::Active, ['password' => static::PASSWORD]);
        $this->signIn($user->email)->assertOk();
        DB::table('email_verifications')->where('user_id', $user->id)->delete();

        $this->api('GET', '/api/v1/coach')->assertOk()
            ->assertJsonPath('data.state', 'ineligible')->assertJsonPath('data.lifecycle_status', 'active');
        $this->api('GET', '/api/v1/coach/dashboard')->assertForbidden()->assertExactJson(self::DENIED);
        $this->api('POST', '/api/v1/coach/participation/pause', ['status_revision' => 1])->assertOk()
            ->assertJsonPath('data.lifecycle_status', 'paused');
    }

    public function test_an_administrative_restriction_governs_whatever_the_pathway_conditions(): void
    {
        $user = $this->makeStandardCoach(CoachState::Active, ['password' => static::PASSWORD]);
        $this->app->make(CoachRestrictionService::class)->apply(
            CoachProfile::query()->where('user_id', $user->id)->sole(),
            RestrictionReasonCategory::Policy, CoachActorType::Administrator);
        $this->signIn($user->email)->assertOk();

        foreach (['on' => fn () => $this->enableLocalStandardActivation(), 'off' => fn () => $this->disableLocalStandardActivation()] as $case => $set) {
            $set();
            $flags = $this->api('GET', '/api/v1/coach')->assertOk()->assertJsonPath('data.state', 'suspended')->json('data.capabilities');
            foreach (['view_dashboard', 'edit_profile', 'manage_photo', 'pause', 'resume', 'reactivate'] as $capability) {
                $this->assertFalse($flags[$capability], "{$case}: {$capability}");
            }
            $this->api('GET', '/api/v1/coach/dashboard')->assertForbidden();
        }
    }

    public function test_resume_and_reactivation_follow_the_profile_basis_only(): void
    {
        // A local_standard Coach is not kept eligible by the fictional pathway.
        $standard = $this->makeStandardCoach(CoachState::Paused, ['password' => static::PASSWORD, 'email' => 'paused.standard@example.com']);
        $this->disableLocalStandardActivation();
        $this->enableCoachActivation($standard);
        $this->signIn($standard->email)->assertOk();
        $this->api('POST', '/api/v1/coach/participation/resume', ['status_revision' => 1])->assertForbidden()->assertExactJson(self::DENIED);
        $this->enableLocalStandardActivation();
        $this->api('POST', '/api/v1/coach/participation/resume', ['status_revision' => 1])->assertOk()
            ->assertJsonPath('data.lifecycle_status', 'active');
        $this->api('POST', '/api/v1/auth/logout')->assertOk();

        // A development Coach is not kept eligible by the local standard pathway, even when verified.
        $fictional = $this->giveVerificationEvidence($this->makeCoach(CoachState::Deactivated, [
            'password' => static::PASSWORD, 'email' => 'deactivated.fictional@example.com']));
        $this->disableCoachActivationFlag();
        $this->enableLocalStandardActivation();
        $this->signIn($fictional->email)->assertOk();
        $this->api('POST', '/api/v1/coach/participation/reactivate', ['status_revision' => 1])->assertForbidden()->assertExactJson(self::DENIED);
        $this->assertSame('development', DB::table('coach_profiles')->where('user_id', $fictional->id)->value('activation_basis'));
        $this->assertSame('deactivated', DB::table('coach_profiles')->where('user_id', $fictional->id)->value('participation_status'));
    }
}
