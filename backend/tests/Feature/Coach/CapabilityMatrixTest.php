<?php

namespace Tests\Feature\Coach;

use App\Coach\CoachAccess;
use App\Enums\CoachState;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Support\CoachImageFixtures;
use Tests\TestCase;

/**
 * The capability matrix by direct request (TR-027; data-model §7; FR-079). Increment 1 pins the state level
 * through GET /api/v1/coach; each later endpoint task adds its own cells here (403, 404 or 409 per contracts §0.4).
 */
class CapabilityMatrixTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    /**
     * Expected granted flags per effective state (every other flag false).
     *
     * @return array<string, array{CoachState, bool, list<string>}>
     */
    public static function states(): array
    {
        return [
            'none' => [CoachState::None, false, ['start_onboarding']],
            'draft, not eligible' => [CoachState::Draft, false, ['edit_draft', 'manage_photo']],
            'draft, eligible' => [CoachState::Draft, true, ['edit_draft', 'activate', 'manage_photo']],
            'active' => [CoachState::Active, true, ['view_dashboard', 'view_profile', 'edit_profile', 'manage_photo', 'pause', 'deactivate', 'view_services', 'manage_services', 'publish_services']],
            'paused' => [CoachState::Paused, true, ['view_dashboard', 'view_profile', 'edit_profile', 'manage_photo', 'resume', 'deactivate', 'view_services', 'manage_services']],
            'deactivated' => [CoachState::Deactivated, true, ['view_profile', 'reactivate', 'view_services']],
            'suspended' => [CoachState::Suspended, true, ['view_profile', 'view_services']],
            'ineligible' => [CoachState::Ineligible, false, ['view_profile', 'pause', 'deactivate', 'view_services']],
        ];
    }

    #[DataProvider('states')]
    public function test_the_status_route_reports_the_capability_flags_of_each_state(CoachState $state, bool $eligible, array $granted): void
    {
        $user = $this->signedInCoach($state);
        if ($eligible) {
            $this->enableCoachActivation($user);
        }

        $flags = $this->api('GET', '/api/v1/coach')->assertOk()
            ->assertJsonPath('data.state', $state->value)
            ->json('data.capabilities');

        $this->assertSame([
            'start_onboarding', 'edit_draft', 'activate', 'view_dashboard', 'view_profile', 'edit_profile',
            'manage_photo', 'pause', 'resume', 'deactivate', 'reactivate',
            'view_services', 'manage_services', 'publish_services',
        ], array_keys($flags));
        $this->assertSame($granted, array_keys(array_filter($flags)));

        // The flags shown are exactly what the backend enforces.
        $this->assertSame($flags, app(CoachAccess::class)->capabilities(app(CoachAccess::class)->state(User::find($user->id))));
    }

    private const NO_DRAFT = ['message' => 'No onboarding draft found.'];

    private const HAS_PROFILE = ['message' => 'You already have a Coach profile.'];

    private const HAS_DRAFT = ['message' => 'You already have an onboarding draft.'];

    /**
     * The draft-route cells (data-model §7: ViewDraft, SaveDraft, DiscardDraft, StartOnboarding) by direct request:
     * [GET, POST, PATCH, POST discard], each [status, exact body or null for a success].
     *
     * @return array<string, array{CoachState, list<array{int, ?array<string, string>}>}>
     */
    public static function draftRouteCells(): array
    {
        $profile = [[409, self::HAS_PROFILE], [409, self::HAS_PROFILE], [409, self::HAS_PROFILE], [409, self::HAS_PROFILE]];

        return [
            'none' => [CoachState::None, [[404, self::NO_DRAFT], [201, null], [404, self::NO_DRAFT], [404, self::NO_DRAFT]]],
            'draft' => [CoachState::Draft, [[200, null], [409, self::HAS_DRAFT], [200, null], [200, null]]],
            'active' => [CoachState::Active, $profile],
            'paused' => [CoachState::Paused, $profile],
            'deactivated' => [CoachState::Deactivated, $profile],
            'suspended' => [CoachState::Suspended, $profile],
            'ineligible' => [CoachState::Ineligible, $profile],
        ];
    }

    #[DataProvider('draftRouteCells')]
    public function test_the_draft_routes_enforce_their_matrix_cells(CoachState $state, array $cells): void
    {
        $user = $this->signedInCoach($state);
        $uri = '/api/v1/coach/onboarding-draft';
        $tokens = fn () => $state === CoachState::Draft
            ? $this->draftTokens($user)
            : ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 1];

        $requests = [
            fn () => $this->api('GET', $uri),
            fn () => $this->api('POST', $uri, []),
            fn () => $this->api('PATCH', $uri, $tokens() + ['step' => 1]),
            fn () => $this->api('POST', $uri.'/discard', $tokens()),
        ];

        foreach ($requests as $i => $request) {
            // The POST cell of "none" creates a draft: remove it so the later cells see the "none" state again.
            if ($i >= 2 && $state === CoachState::None) {
                CoachOnboardingDraft::query()->where('user_id', $user->id)->first()?->delete();
            }

            [$status, $body] = $cells[$i];
            $response = $request()->assertStatus($status);

            if ($body !== null) {
                $response->assertExactJson($body);
            }
        }
    }

    /**
     * The activation cell (data-model §7: Activate) by direct request, in the contract's check order (§3, M-14):
     * a profile → 409, no draft → 404, a draft without eligibility → the activation 403. A granted cell is 201.
     *
     * @return array<string, array{CoachState, bool, int, array<string, string>|null}>
     */
    public static function activationCells(): array
    {
        return [
            'none' => [CoachState::None, true, 404, self::NO_DRAFT],
            'draft, eligible' => [CoachState::Draft, true, 201, null],
            'draft, not eligible' => [CoachState::Draft, false, 403, ['message' => "Coach activation isn't available yet. Your draft is saved."]],
            'active' => [CoachState::Active, true, 409, self::HAS_PROFILE],
            'paused' => [CoachState::Paused, true, 409, self::HAS_PROFILE],
            'deactivated' => [CoachState::Deactivated, true, 409, self::HAS_PROFILE],
            'suspended' => [CoachState::Suspended, true, 409, self::HAS_PROFILE],
            'ineligible' => [CoachState::Ineligible, true, 409, self::HAS_PROFILE],
        ];
    }

    #[DataProvider('activationCells')]
    public function test_the_activation_route_enforces_its_matrix_cell(CoachState $state, bool $eligible, int $status, ?array $body): void
    {
        $user = $state === CoachState::Draft
            ? $this->makeCompleteDraft($eligible)
            : $this->makeCoach($state);
        $user->forceFill(['password' => static::PASSWORD])->save();
        $this->signIn($user->email)->assertOk();

        $tokens = $state === CoachState::Draft
            ? $this->draftTokens($user)
            : ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 1];

        $response = $this->api('POST', '/api/v1/coach/onboarding-draft/activate', $tokens)->assertStatus($status);
        if ($body !== null) {
            $response->assertExactJson($body);
        }
    }

    /**
     * The photo-route cells (ManageDraftPhoto or ManageProfilePhoto for upload and discard; ViewPhoto for retrieval):
     * [upload status, discard-unknown status, retrieve-own-staged status].
     *
     * @return array<string, array{CoachState, int, int, int}>
     */
    public static function photoRouteCells(): array
    {
        return [
            'none' => [CoachState::None, 403, 403, 404],
            'draft' => [CoachState::Draft, 201, 404, 200],
            'active' => [CoachState::Active, 201, 404, 200],
            'paused' => [CoachState::Paused, 201, 404, 200],
            'deactivated' => [CoachState::Deactivated, 403, 403, 200],
            'suspended' => [CoachState::Suspended, 403, 403, 200],
            'ineligible' => [CoachState::Ineligible, 403, 403, 200],
        ];
    }

    #[DataProvider('photoRouteCells')]
    public function test_the_photo_routes_enforce_their_matrix_cells(CoachState $state, int $upload, int $discard, int $retrieve): void
    {
        $user = $this->signedInCoach($state);

        $response = $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertStatus($upload);
        if ($upload === 403) {
            $response->assertExactJson(['message' => "This isn't available for your Coach profile right now."]);
        }

        $response = $this->api('POST', '/api/v1/coach/photos/01JF8Y3K2M7Q9T4V6W8X0Z1A2B/discard', [])->assertStatus($discard);
        $response->assertExactJson($discard === 403
            ? ['message' => "This isn't available for your Coach profile right now."]
            : ['message' => 'Photo not found.']);

        // A staged photo of the account with its file (written directly: the store refuses some of these states).
        $photo = $this->makePhotoWithFile($user);
        $this->api('GET', "/api/v1/coach/photos/{$photo->public_id}")->assertStatus($retrieve);
    }

    /**
     * The profile and dashboard cells (ViewProfile, EditProfile, ViewDashboard) by direct request:
     * [GET profile, PATCH profile, GET dashboard], each a status. A missing profile is 404 (checked first), a state
     * without the capability the generic 403.
     *
     * @return array<string, array{CoachState, int, int, int}>
     */
    public static function profileRouteCells(): array
    {
        return [
            'none' => [CoachState::None, 404, 404, 404],
            'draft' => [CoachState::Draft, 404, 404, 404],
            'active' => [CoachState::Active, 200, 200, 200],
            'paused' => [CoachState::Paused, 200, 200, 200],
            'deactivated' => [CoachState::Deactivated, 200, 403, 403],
            'suspended' => [CoachState::Suspended, 200, 403, 403],
            'ineligible' => [CoachState::Ineligible, 200, 403, 403],
        ];
    }

    #[DataProvider('profileRouteCells')]
    public function test_the_profile_and_dashboard_routes_enforce_their_matrix_cells(CoachState $state, int $read, int $save, int $dashboard): void
    {
        $this->signedInCoach($state);
        $uri = '/api/v1/coach/profile';
        $denied = ['message' => "This isn't available for your Coach profile right now."];
        $none = ['message' => 'No Coach profile found.'];
        $body = fn (int $status) => $status === 404 ? $none : ($status === 403 ? $denied : null);

        foreach ([
            [$this->api('GET', $uri), $read],
            [$this->api('PATCH', $uri, ['revision' => 1, 'fields' => ['headline' => 'Matrix test headline']]), $save],
            [$this->api('GET', '/api/v1/coach/dashboard'), $dashboard],
        ] as [$response, $status]) {
            $response->assertStatus($status);
            if ($body($status) !== null) {
                $response->assertExactJson($body($status));
            }
        }

        // The flags shown are exactly what the routes enforce.
        $flags = $this->api('GET', '/api/v1/coach')->json('data.capabilities');
        $this->assertSame($read === 200, $flags['view_profile']);
        $this->assertSame($save === 200, $flags['edit_profile']);
        $this->assertSame($dashboard === 200, $flags['view_dashboard']);
    }

    #[DataProvider('states')]
    public function test_no_state_grants_future_discovery(CoachState $state, bool $eligible, array $granted): void
    {
        $user = $this->makeCoach($state);
        if ($eligible) {
            $this->enableCoachActivation($user);
        }

        $access = app(CoachAccess::class);
        $this->assertFalse($access->eligibleForFutureDiscovery($access->state($user)));
    }

    /**
     * The lifecycle-route cells (data-model §7: Pause, Resume, Deactivate, Reactivate) by direct request with a
     * current token, in the contract's check order (§7): no profile or a restriction 403; eligibility for Resume and
     * Reactivate 403; a transition not permitted from the committed status 409. Each is [pause, resume, deactivate,
     * reactivate]. An account that is not active is the Feature 001 403 in every cell (see below).
     *
     * @return array<string, array{CoachState, bool, list<int>}>
     */
    public static function lifecycleRouteCells(): array
    {
        $denied = [403, 403, 403, 403];

        return [
            'none' => [CoachState::None, false, $denied],
            'none, eligible' => [CoachState::None, true, $denied],
            'draft' => [CoachState::Draft, false, $denied],
            'draft, eligible' => [CoachState::Draft, true, $denied],
            'active' => [CoachState::Active, true, [200, 409, 200, 409]],
            'paused' => [CoachState::Paused, true, [409, 200, 200, 409]],
            'deactivated' => [CoachState::Deactivated, true, [409, 409, 409, 200]],
            'suspended' => [CoachState::Suspended, true, $denied],
            'suspended, ineligible' => [CoachState::Suspended, false, $denied],
            'ineligible active' => [CoachState::Active, false, [200, 403, 200, 403]],
            'ineligible paused' => [CoachState::Paused, false, [409, 403, 200, 403]],
            'ineligible deactivated' => [CoachState::Deactivated, false, [409, 403, 409, 403]],
        ];
    }

    /** A fresh account in the state; "not eligible" removes the designation after the profile is made. */
    private function lifecycleSubject(CoachState $state, bool $eligible): User
    {
        $this->jar = [];
        $user = $this->makeCoach($state, ['password' => static::PASSWORD]);
        if ($eligible) {
            $this->enableCoachActivation($user);
        } else {
            $this->removeFromCoachAllowlist($user);
        }
        $this->signIn($user->email)->assertOk();

        return $user;
    }

    #[DataProvider('lifecycleRouteCells')]
    public function test_the_lifecycle_routes_enforce_their_matrix_cells(CoachState $state, bool $eligible, array $expected): void
    {
        $denied = ['message' => "This isn't available for your Coach profile right now."];
        $notPermitted = ['message' => "This change can't be made from your current status."];
        $bodies = [403 => $denied, 409 => $notPermitted];
        $flagNames = ['pause', 'resume', 'deactivate', 'reactivate'];

        foreach ($flagNames as $i => $action) {
            $user = $this->lifecycleSubject($state, $eligible);
            $flags = $this->api('GET', '/api/v1/coach')->assertOk()->json('data.capabilities');
            $profile = CoachProfile::query()->where('user_id', $user->id)->first();
            $body = $action === 'deactivate' ? [] : ['status_revision' => $profile?->status_revision ?? 1];

            $response = $this->api('POST', "/api/v1/coach/participation/{$action}", $body)->assertStatus($expected[$i]);

            if ($expected[$i] !== 200) {
                $response->assertExactJson($bodies[$expected[$i]]);
            }
            // The flag shown is exactly what the route enforces: granted only when the request commits.
            $this->assertSame($expected[$i] === 200, $flags[$action], "{$action} flag");
        }
    }

    #[DataProvider('lifecycleRouteCells')]
    public function test_an_account_that_is_not_active_is_the_feature_001_403_in_every_lifecycle_cell(CoachState $state, bool $eligible, array $cells): void
    {
        // $cells (the active-account outcomes) do not apply: account status is checked before any Coach logic.
        unset($cells);

        foreach (['pause', 'resume', 'deactivate', 'reactivate'] as $action) {
            $user = $this->lifecycleSubject($state, $eligible);
            DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);

            $this->api('POST', "/api/v1/coach/participation/{$action}", $action === 'deactivate' ? [] : ['status_revision' => 1])
                ->assertForbidden()->assertExactJson(['message' => "This account can't be used right now."]);
        }
    }
}
