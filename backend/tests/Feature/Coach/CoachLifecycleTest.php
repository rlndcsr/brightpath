<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachState;
use App\Models\CoachProfile;
use App\Models\CoachStatusEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * The four voluntary lifecycle routes at HTTP level (contracts §7; TR-011, TR-027, TR-030; FR-080 to FR-086).
 *
 * Check order inside the locked transaction: restriction or no profile (403), stale status_revision (409),
 * eligibility for Resume and Reactivate (403), then the transition permitted from the committed status including
 * repeats (409). Exactly one event per committed transition; a rejected request writes nothing. These run
 * sequentially on SQLite; the concurrent races belong to the MySQL worker harness (T044).
 */
class CoachLifecycleTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    private const BASE = '/api/v1/coach/participation/';

    private const STALE = ['message' => 'This was changed somewhere else. Load the latest version and try again.'];

    private const NOT_PERMITTED = ['message' => "This change can't be made from your current status."];

    private const DENIED = ['message' => "This isn't available for your Coach profile right now."];

    private function profileOf(User $user): CoachProfile
    {
        return CoachProfile::query()->where('user_id', $user->id)->firstOrFail();
    }

    /** The action's request body: the current token, except for Deactivate (no token). */
    private function body(User $user, string $action, array $extra = []): array
    {
        return ($action === 'deactivate' ? [] : ['status_revision' => $this->profileOf($user)->status_revision]) + $extra;
    }

    private function act(User $user, string $action, ?array $body = null)
    {
        return $this->api('POST', self::BASE.$action, $body ?? $this->body($user, $action));
    }

    /** @return array<string, mixed> */
    private function rows(User $user): array
    {
        return [$this->profileOf($user)->getAttributes(), CoachStatusEvent::query()->count()];
    }

    /**
     * @return array<string, array{CoachState, string, string, string, string, string}>
     */
    public static function permittedTransitions(): array
    {
        return [
            'pause' => [CoachState::Active, 'pause', 'Coach participation paused.', 'paused', 'active', 'paused'],
            'resume' => [CoachState::Paused, 'resume', 'Coach participation resumed.', 'active', 'paused', 'active'],
            'deactivate from active' => [CoachState::Active, 'deactivate', 'Coach profile deactivated.', 'deactivated', 'active', 'deactivated'],
            'deactivate from paused' => [CoachState::Paused, 'deactivate', 'Coach profile deactivated.', 'deactivated', 'paused', 'deactivated'],
            'reactivate' => [CoachState::Deactivated, 'reactivate', 'Coach profile reactivated.', 'active', 'deactivated', 'active'],
        ];
    }

    #[DataProvider('permittedTransitions')]
    public function test_a_permitted_transition_commits_once_and_returns_the_new_status(CoachState $state, string $action, string $message, string $to, string $from, string $eventTo): void
    {
        $user = $this->signedInCoach($state);
        $revision = $this->profileOf($user)->status_revision;

        $response = $this->act($user, $action)->assertOk();

        $response->assertJsonPath('message', $message)
            ->assertJsonPath('data.state', $to === 'deactivated' ? 'deactivated' : $to)
            ->assertJsonPath('data.lifecycle_status', $to)
            ->assertJsonPath('data.status_revision', $revision + 1)
            ->assertJsonPath('data.draft', null)
            ->assertJsonPath('data.activation', null);
        $this->assertSame(['message', 'data'], array_keys($response->json()));

        $profile = $this->profileOf($user);
        $this->assertSame($to, $profile->participation_status->value);
        $this->assertSame($revision + 1, $profile->status_revision);

        $event = CoachStatusEvent::query()->sole();
        $this->assertSame($profile->id, $event->coach_profile_id);
        $this->assertSame($from, $event->from_status->value);
        $this->assertSame($eventTo, $event->to_status->value);
        $this->assertSame('owner', $event->actor_type->value);
        $this->assertSame(['paused', 'resumed', 'deactivated', 'reactivated'][array_search($action, ['pause', 'resume', 'deactivate', 'reactivate'], true)], $event->event->value);
    }

    public function test_the_response_carries_the_capabilities_of_the_new_state(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        $capabilities = $this->act($user, 'pause')->assertOk()->json('data.capabilities');
        $this->assertSame(['view_dashboard', 'view_profile', 'edit_profile', 'manage_photo', 'resume', 'deactivate', 'view_services', 'manage_services'], array_keys(array_filter($capabilities)));

        $capabilities = $this->act($user, 'deactivate')->assertOk()->json('data.capabilities');
        $this->assertSame(['view_profile', 'reactivate', 'view_services'], array_keys(array_filter($capabilities)));
    }

    /**
     * @return array<string, array{CoachState, string}>
     */
    public static function forbiddenTransitions(): array
    {
        return [
            'pause while paused' => [CoachState::Paused, 'pause'],
            'pause while deactivated' => [CoachState::Deactivated, 'pause'],
            'resume while active' => [CoachState::Active, 'resume'],
            'resume while deactivated' => [CoachState::Deactivated, 'resume'],
            'deactivate while deactivated' => [CoachState::Deactivated, 'deactivate'],
            'reactivate while active' => [CoachState::Active, 'reactivate'],
            'reactivate while paused' => [CoachState::Paused, 'reactivate'],
        ];
    }

    #[DataProvider('forbiddenTransitions')]
    public function test_a_transition_not_permitted_from_the_committed_status_is_409_and_writes_nothing(CoachState $state, string $action): void
    {
        $user = $this->signedInCoach($state);
        $before = $this->rows($user);

        $this->act($user, $action)->assertConflict()->assertExactJson(self::NOT_PERMITTED);

        $this->assertSame($before, $this->rows($user));
    }

    public function test_a_repeat_after_success_is_409_not_a_second_transition(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $token = ['status_revision' => 1];

        $this->act($user, 'pause', $token)->assertOk();
        $this->act($user, 'pause', $token)->assertConflict()->assertExactJson(self::STALE);
        $this->act($user, 'pause')->assertConflict()->assertExactJson(self::NOT_PERMITTED);
        $this->act($user, 'deactivate')->assertOk();
        $this->act($user, 'deactivate')->assertConflict()->assertExactJson(self::NOT_PERMITTED);

        $this->assertSame(2, CoachStatusEvent::query()->count());
        $this->assertSame(3, $this->profileOf($user)->status_revision);
    }

    public function test_a_full_cycle_reuses_the_same_profile(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $before = $this->profileOf($user);

        foreach (['pause', 'resume', 'deactivate', 'reactivate'] as $action) {
            $this->act($user, $action)->assertOk();
        }

        $after = $this->profileOf($user);
        $this->assertSame($before->id, $after->id);
        $this->assertSame($before->public_id ?? null, $after->public_id ?? null);
        $this->assertSame(1, CoachProfile::query()->where('user_id', $user->id)->count());
        foreach (['headline', 'introduction', 'revision', 'activated_at', 'activation_basis', 'photo_id'] as $attribute) {
            $this->assertEquals($before->{$attribute}, $after->{$attribute}, $attribute);
        }
        $this->assertSame(5, $after->status_revision);
        $this->assertSame(['paused', 'resumed', 'deactivated', 'reactivated'],
            CoachStatusEvent::query()->orderBy('id')->get()->map(fn ($e) => $e->event->value)->all());
        $this->assertSame(1, DB::table('coach_profile_languages')->where('coach_profile_id', $after->id)->count());
    }

    // ─── status_revision ────────────────────────────────────────────────────

    /**
     * @return array<string, array{string}>
     */
    public static function tokenActions(): array
    {
        return ['pause' => ['pause'], 'resume' => ['resume'], 'reactivate' => ['reactivate']];
    }

    private function stateFor(string $action): CoachState
    {
        return ['pause' => CoachState::Active, 'resume' => CoachState::Paused, 'reactivate' => CoachState::Deactivated][$action];
    }

    #[DataProvider('tokenActions')]
    public function test_a_missing_or_malformed_status_revision_is_422_and_writes_nothing(string $action): void
    {
        $user = $this->signedInCoach($this->stateFor($action));
        $before = $this->rows($user);

        foreach ([[], ['status_revision' => null], ['status_revision' => 'abc'], ['status_revision' => 0], ['status_revision' => -1],
            ['status_revision' => 1.5], ['status_revision' => [1]], ['status_revision' => '']] as $body) {
            $this->act($user, $action, $body)->assertUnprocessable()
                ->assertJsonPath('errors.status_revision', ['Reload the page and try again.']);
        }

        $this->assertSame($before, $this->rows($user));
    }

    #[DataProvider('tokenActions')]
    public function test_a_stale_status_revision_is_409_and_writes_nothing(string $action): void
    {
        $user = $this->signedInCoach($this->stateFor($action));
        $before = $this->rows($user);

        foreach ([99, 2] as $stale) {
            $this->act($user, $action, ['status_revision' => $stale])->assertConflict()->assertExactJson(self::STALE);
        }

        $this->assertSame($before, $this->rows($user));
    }

    public function test_a_stale_pause_from_an_old_tab_is_409_even_when_the_committed_status_would_permit_it(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        // Another tab pauses and resumes: Active again, but status_revision moved from 1 to 3.
        $this->act($user, 'pause', ['status_revision' => 1])->assertOk();
        $this->act($user, 'resume', ['status_revision' => 2])->assertOk();
        $before = $this->rows($user);

        $this->act($user, 'pause', ['status_revision' => 1])->assertConflict()->assertExactJson(self::STALE);
        $this->assertSame($before, $this->rows($user));
        $this->act($user, 'pause', ['status_revision' => 3])->assertOk();
    }

    public function test_deactivate_carries_no_token_and_commits_against_the_committed_status(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        // A Deactivate prepared while Active still commits after a concurrent Pause (US7 scenario 9).
        $this->act($user, 'pause', ['status_revision' => 1])->assertOk();
        $this->act($user, 'deactivate', [])->assertOk()->assertJsonPath('data.lifecycle_status', 'deactivated');

        // A token is not part of Deactivate.
        $other = $this->signedInCoachAgain(CoachState::Active);
        $this->act($other, 'deactivate', ['status_revision' => 1])->assertUnprocessable()
            ->assertJsonPath('errors.status_revision', ["This field can't be changed here."]);
        $this->assertSame('active', $this->profileOf($other)->participation_status->value);
    }

    private function signedInCoachAgain(CoachState $state): User
    {
        $this->jar = [];

        return $this->signedInCoach($state);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function unknownKeys(): array
    {
        $cells = [];
        foreach (['pause', 'resume', 'deactivate', 'reactivate'] as $action) {
            foreach (['user_id', 'id', 'participation_status', 'status', 'restricted_at', 'reason', 'actor'] as $key) {
                $cells["{$action} {$key}"] = [$action, $key];
            }
        }

        return $cells;
    }

    #[DataProvider('unknownKeys')]
    public function test_any_other_key_is_rejected_and_never_applied(string $action, string $key): void
    {
        $state = $action === 'deactivate' ? CoachState::Active : $this->stateFor($action);
        $user = $this->signedInCoach($state);
        $before = $this->rows($user);

        $this->act($user, $action, $this->body($user, $action, [$key => 'deactivated']))->assertUnprocessable()
            ->assertJsonPath("errors.{$key}", ["This field can't be changed here."]);

        $this->assertSame($before, $this->rows($user));
    }

    // ─── eligibility ────────────────────────────────────────────────────────

    /**
     * @return array<string, array{string}>
     */
    public static function eligibilityDependent(): array
    {
        return ['resume' => ['resume'], 'reactivate' => ['reactivate']];
    }

    #[DataProvider('eligibilityDependent')]
    public function test_resume_and_reactivate_without_eligibility_are_403_and_write_nothing(string $action): void
    {
        $user = $this->signedInCoach($this->stateFor($action));
        $before = $this->rows($user);

        foreach (['flag' => fn () => $this->disableCoachActivationFlag(), 'allowlist' => fn () => $this->removeFromCoachAllowlist($user),
            'environment' => fn () => $this->setEnvironment('production')] as $cause => $lose) {
            $lose();
            $this->act($user, $action)->assertForbidden()->assertExactJson(self::DENIED);
            $this->assertSame($before, $this->rows($user), $cause);
            $this->enableCoachActivation($user);
        }

        // Restoring eligibility changes nothing by itself; the same request now commits.
        $this->act($user, $action)->assertOk();
    }

    #[DataProvider('eligibilityDependent')]
    public function test_a_stale_token_is_409_before_the_eligibility_403(string $action): void
    {
        $user = $this->signedInCoach($this->stateFor($action));
        $this->removeFromCoachAllowlist($user);

        $this->act($user, $action, ['status_revision' => 99])->assertConflict()->assertExactJson(self::STALE);
    }

    public function test_eligibility_is_checked_before_the_transition_for_resume_and_reactivate(): void
    {
        // An ineligible Active Coach: Resume and Reactivate are 403 (eligibility), not 409 (not permitted).
        $user = $this->signedInCoach(CoachState::Active);
        $this->removeFromCoachAllowlist($user);

        $this->act($user, 'resume')->assertForbidden()->assertExactJson(self::DENIED);
        $this->act($user, 'reactivate')->assertForbidden()->assertExactJson(self::DENIED);
    }

    public function test_reducing_actions_work_without_eligibility(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $this->disableCoachActivationFlag();

        $this->act($user, 'pause')->assertOk()
            ->assertJsonPath('data.state', 'ineligible')->assertJsonPath('data.lifecycle_status', 'paused');
        $this->act($user, 'deactivate')->assertOk()
            ->assertJsonPath('data.state', 'deactivated')->assertJsonPath('data.lifecycle_status', 'deactivated');
        $this->assertSame(2, CoachStatusEvent::query()->count());
    }

    // ─── no profile, account, authentication ────────────────────────────────

    #[DataProvider('tokenActionsAndDeactivate')]
    public function test_an_account_without_a_profile_is_403_on_every_lifecycle_route(string $action): void
    {
        foreach ([CoachState::None, CoachState::Draft] as $state) {
            $this->jar = [];
            $user = $this->signedInCoach($state);

            $this->act($user, $action, $action === 'deactivate' ? [] : ['status_revision' => 1])
                ->assertForbidden()->assertExactJson(self::DENIED);
            $this->assertNull(CoachProfile::query()->where('user_id', $user->id)->first());
        }
        $this->assertSame(0, CoachStatusEvent::query()->count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function tokenActionsAndDeactivate(): array
    {
        return ['pause' => ['pause'], 'resume' => ['resume'], 'deactivate' => ['deactivate'], 'reactivate' => ['reactivate']];
    }

    #[DataProvider('tokenActionsAndDeactivate')]
    public function test_an_unauthenticated_request_is_401(string $action): void
    {
        $this->api('POST', self::BASE.$action, [])->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    }

    #[DataProvider('tokenActionsAndDeactivate')]
    public function test_an_account_that_is_not_active_gets_the_feature_001_403_and_nothing_changes(string $action): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $before = $this->rows($user);
        DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);

        $this->act($user, $action)->assertForbidden()->assertExactJson(['message' => "This account can't be used right now."]);

        $this->assertSame($before, $this->rows($user));
    }

    public function test_only_post_is_accepted(): void
    {
        $this->signedInCoach(CoachState::Active);

        foreach (['GET', 'PATCH', 'PUT', 'DELETE'] as $method) {
            $this->api($method, self::BASE.'pause', ['status_revision' => 1])->assertStatus(405);
        }
    }

    public function test_the_lifecycle_actions_never_touch_the_saved_profile_information(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $profile = $this->profileOf($user);
        $content = $profile->only(['headline', 'introduction', 'experience', 'education', 'certifications', 'portfolio_links', 'photo_id', 'revision']);

        foreach (['pause', 'resume', 'deactivate', 'reactivate'] as $action) {
            $this->act($user, $action)->assertOk();
            $this->assertEquals($content, $this->profileOf($user)->only(array_keys($content)));
        }
    }
}
