<?php

namespace Tests\Feature\Coach;

use App\Coach\CoachRestrictionService;
use App\Enums\CoachActorType;
use App\Enums\CoachState;
use App\Enums\RestrictionReasonCategory;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\CoachStatusEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route as RouteFacade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Support\CoachImageFixtures;
use Tests\TestCase;

/**
 * Administrative restriction at HTTP level (TR-012; FR-079, FR-085 to FR-092, FR-106, FR-107; OD-1, OD-2).
 *
 * A restriction is applied and lifted only through App\Coach\CoachRestrictionService (no route, command or role
 * reaches it, FR-106). It is an overlay: participation_status is preserved underneath, every voluntary action and
 * edit is denied with the same generic 403 (no cause), and lifting restores the underlying status without
 * reactivating anything. Unit coverage of the service lives in CoachRestrictionServiceTest.
 */
class CoachRestrictionTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    private const DENIED = ['message' => "This isn't available for your Coach profile right now."];

    private const HAS_PROFILE = ['message' => 'You already have a Coach profile.'];

    private const PHOTO_ID = '01JF8Y3K2M7Q9T4V6W8X0Z1A2B';

    private const SERVICE_ID = '01JF8Y3K2M7Q9T4V6W8X0Z1A2C';

    private const UNDERLYING = [
        'active' => CoachState::Active,
        'paused' => CoachState::Paused,
        'deactivated' => CoachState::Deactivated,
    ];

    /**
     * @return array<string, array{CoachState}>
     */
    public static function underlying(): array
    {
        return array_map(fn (CoachState $state) => [$state], self::UNDERLYING);
    }

    private function service(): CoachRestrictionService
    {
        return $this->app->make(CoachRestrictionService::class);
    }

    private function profileOf(User $user): CoachProfile
    {
        return CoachProfile::query()->where('user_id', $user->id)->firstOrFail();
    }

    private function restrict(User $user, RestrictionReasonCategory $reason = RestrictionReasonCategory::Policy): CoachProfile
    {
        return $this->service()->apply($this->profileOf($user), $reason, CoachActorType::Administrator);
    }

    private function lift(User $user): CoachProfile
    {
        return $this->service()->lift($this->profileOf($user), CoachActorType::Administrator);
    }

    /** A signed-in Coach with the given underlying status, then restricted through the service. */
    private function suspendedCoach(CoachState $underlying): User
    {
        $user = $this->signedInCoach($underlying);
        $this->restrict($user);

        return $user;
    }

    /**
     * Every Coach route (contracts §10), as [method, uri, body] for a Suspended Coach.
     *
     * @return array<string, array{string, string, array<string, mixed>, int, array<string, string>|null}>
     */
    private function suspendedMatrix(User $user): array
    {
        $token = $this->profileOf($user)->status_revision;
        $draft = ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 1];
        $base = '/api/v1/coach';

        return [
            'GET coach' => ['GET', $base, [], 200, null],
            'GET draft' => ['GET', "{$base}/onboarding-draft", [], 409, self::HAS_PROFILE],
            'POST draft' => ['POST', "{$base}/onboarding-draft", [], 409, self::HAS_PROFILE],
            'PATCH draft' => ['PATCH', "{$base}/onboarding-draft", $draft + ['step' => 1], 409, self::HAS_PROFILE],
            'POST discard' => ['POST', "{$base}/onboarding-draft/discard", $draft, 409, self::HAS_PROFILE],
            'POST activate' => ['POST', "{$base}/onboarding-draft/activate", $draft, 409, self::HAS_PROFILE],
            'POST photos' => ['POST', "{$base}/photos", [], 403, self::DENIED],
            'GET photo' => ['GET', "{$base}/photos/".self::PHOTO_ID, [], 404, ['message' => 'Photo not found.']],
            'POST photo discard' => ['POST', "{$base}/photos/".self::PHOTO_ID.'/discard', [], 403, self::DENIED],
            'GET profile' => ['GET', "{$base}/profile", [], 200, null],
            'PATCH profile' => ['PATCH', "{$base}/profile", ['revision' => 1, 'fields' => ['headline' => 'Not permitted here']], 403, self::DENIED],
            'GET dashboard' => ['GET', "{$base}/dashboard", [], 403, self::DENIED],
            'POST pause' => ['POST', "{$base}/participation/pause", ['status_revision' => $token], 403, self::DENIED],
            'POST resume' => ['POST', "{$base}/participation/resume", ['status_revision' => $token], 403, self::DENIED],
            'POST deactivate' => ['POST', "{$base}/participation/deactivate", [], 403, self::DENIED],
            'POST reactivate' => ['POST', "{$base}/participation/reactivate", ['status_revision' => $token], 403, self::DENIED],
            // Feature 004 FR-006: services stay readable, and every change is refused.
            'GET services' => ['GET', "{$base}/services", [], 200, null],
            'GET service locations' => ['GET', "{$base}/service-locations", [], 200, null],
            'POST services' => ['POST', "{$base}/services", [], 403, self::DENIED],
            'GET service' => ['GET', "{$base}/services/".self::SERVICE_ID, [], 404, ['message' => 'Service not found.']],
            'PATCH service' => ['PATCH', "{$base}/services/".self::SERVICE_ID, [], 403, self::DENIED],
            'POST publish' => ['POST', "{$base}/services/".self::SERVICE_ID.'/publish', [], 403, self::DENIED],
            'POST unpublish' => ['POST', "{$base}/services/".self::SERVICE_ID.'/unpublish', [], 403, self::DENIED],
            'POST archive' => ['POST', "{$base}/services/".self::SERVICE_ID.'/archive', [], 403, self::DENIED],
        ];
    }

    private function send(string $method, string $uri, array $body)
    {
        return $uri === '/api/v1/coach/photos' && $method === 'POST'
            ? $this->uploadPhoto(CoachImageFixtures::jpegBaseline())
            : $this->api($method, $uri, $body);
    }

    #[DataProvider('underlying')]
    public function test_the_suspended_matrix_by_direct_request_on_all_24_routes(CoachState $underlying): void
    {
        $user = $this->suspendedCoach($underlying);
        $matrix = $this->suspendedMatrix($user);
        $this->assertCount(24, $matrix);
        $before = [$this->profileOf($user)->getAttributes(), CoachStatusEvent::query()->count(), CoachPhoto::query()->count()];

        foreach ($matrix as $label => [$method, $uri, $body, $status, $exact]) {
            $response = $this->send($method, $uri, $body)->assertStatus($status);
            if ($exact !== null) {
                $response->assertExactJson($exact);
            }
        }

        $this->api('GET', '/api/v1/coach')->assertOk()
            ->assertJsonPath('data.state', 'suspended')
            ->assertJsonPath('data.lifecycle_status', 'suspended');
        $this->assertSame($before, [$this->profileOf($user)->getAttributes(), CoachStatusEvent::query()->count(), CoachPhoto::query()->count()]);
    }

    public function test_the_matrix_covers_exactly_the_registered_coach_routes(): void
    {
        $user = $this->makeCoach(CoachState::Suspended);
        $covered = array_map(fn (array $cell) => $cell[0].' '.preg_replace(['#/'.self::PHOTO_ID.'#', '#/'.self::SERVICE_ID.'#'], ['/{photo}', '/{service}'], ltrim($cell[1], '/')), $this->suspendedMatrix($user));
        $covered = array_values($covered);
        $registered = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/coach'))
            ->map(fn ($route) => $route->methods()[0].' '.$route->uri())
            ->values()
            ->all();

        $this->assertCount(24, $registered);
        $this->assertEqualsCanonicalizing($registered, $covered);
    }

    #[DataProvider('underlying')]
    public function test_a_suspended_coach_keeps_the_read_only_profile_and_photo(CoachState $underlying): void
    {
        $user = $this->suspendedCoach($underlying);
        $photo = $this->makePhotoWithFile($user);

        $this->api('GET', '/api/v1/coach/profile')->assertOk();
        $this->api('GET', "/api/v1/coach/photos/{$photo->public_id}")->assertOk();
        $this->api('GET', '/api/v1/auth/me')->assertOk();
    }

    /**
     * @return array<string, array{string, CoachState}>
     */
    public static function voluntaryActions(): array
    {
        $cells = [];
        foreach (['pause', 'resume', 'deactivate', 'reactivate'] as $action) {
            foreach (self::UNDERLYING as $name => $state) {
                $cells["{$action} over {$name}"] = [$action, $state];
            }
        }

        return $cells;
    }

    #[DataProvider('voluntaryActions')]
    public function test_a_restriction_takes_precedence_over_every_voluntary_action(string $action, CoachState $underlying): void
    {
        $user = $this->suspendedCoach($underlying);
        $before = [$this->profileOf($user)->getAttributes(), CoachStatusEvent::query()->count()];
        $token = $this->profileOf($user)->status_revision;
        $uri = "/api/v1/coach/participation/{$action}";
        $bodies = $action === 'deactivate' ? [[]] : [['status_revision' => $token], ['status_revision' => $token - 1], ['status_revision' => 999]];

        // The correct token, a stale token and a never-issued token all give the same generic 403.
        foreach ($bodies as $body) {
            $this->api('POST', $uri, $body)->assertForbidden()->assertExactJson(self::DENIED);
        }

        // Without eligibility the answer is unchanged: a restriction is not distinguishable from any other denial.
        $this->disableCoachActivationFlag();
        foreach ($bodies as $body) {
            $this->api('POST', $uri, $body)->assertForbidden()->assertExactJson(self::DENIED);
        }

        $this->assertSame($before, [$this->profileOf($user)->getAttributes(), CoachStatusEvent::query()->count()]);
    }

    #[DataProvider('underlying')]
    public function test_voluntary_actions_never_change_a_suspended_coachs_status(CoachState $underlying): void
    {
        $user = $this->suspendedCoach($underlying);
        $status = $this->profileOf($user)->participation_status;
        $revision = $this->profileOf($user)->status_revision;

        foreach (['pause', 'resume', 'deactivate', 'reactivate'] as $action) {
            $this->api('POST', "/api/v1/coach/participation/{$action}", $action === 'deactivate' ? [] : ['status_revision' => $revision])
                ->assertForbidden();
        }

        $profile = $this->profileOf($user);
        $this->assertSame($status, $profile->participation_status);
        $this->assertSame($revision, $profile->status_revision);
        $this->assertTrue($profile->isRestricted());
        $this->assertSame(1, CoachStatusEvent::query()->count(), 'Only the restriction event exists.');
    }

    public function test_a_restriction_applied_after_the_page_loaded_wins_over_the_stale_token(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $token = $this->api('GET', '/api/v1/coach')->json('data.status_revision');

        // The restriction increments status_revision, so the token is also stale: the restriction answers first (403).
        $this->restrict($user);

        $this->api('POST', '/api/v1/coach/participation/pause', ['status_revision' => $token])
            ->assertForbidden()->assertExactJson(self::DENIED);
        $this->assertSame('active', $this->profileOf($user)->participation_status->value);
    }

    public function test_a_restriction_reaches_the_account_even_with_an_ineligible_underlying_state(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $this->removeFromCoachAllowlist($user);
        $this->restrict($user);

        $this->api('GET', '/api/v1/coach')->assertOk()->assertJsonPath('data.state', 'suspended');
        $this->api('POST', '/api/v1/coach/participation/deactivate', [])->assertForbidden()->assertExactJson(self::DENIED);
    }

    // ─── Lifting ────────────────────────────────────────────────────────────

    #[DataProvider('underlying')]
    public function test_lifting_restores_the_underlying_status_and_never_reactivates(CoachState $underlying): void
    {
        $user = $this->suspendedCoach($underlying);
        $status = $this->profileOf($user)->participation_status;

        $this->lift($user);

        $this->assertSame($status, $this->profileOf($user)->participation_status);
        $this->api('GET', '/api/v1/coach')->assertOk()
            ->assertJsonPath('data.state', $underlying->value)
            ->assertJsonPath('data.lifecycle_status', $underlying->value);
    }

    public function test_after_a_lift_old_tokens_are_stale_and_the_new_token_works(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $old = $this->profileOf($user)->status_revision;
        $this->restrict($user);
        $this->lift($user);

        $this->assertSame($old + 2, $this->profileOf($user)->status_revision);
        $this->api('POST', '/api/v1/coach/participation/pause', ['status_revision' => $old])
            ->assertConflict()->assertExactJson(['message' => 'This was changed somewhere else. Load the latest version and try again.']);
        $this->api('POST', '/api/v1/coach/participation/pause', ['status_revision' => $old + 2])
            ->assertOk()->assertJsonPath('data.lifecycle_status', 'paused');
    }

    public function test_a_lift_while_ineligible_leaves_the_coach_ineligible(): void
    {
        $user = $this->signedInCoach(CoachState::Paused);
        $this->restrict($user);
        $this->removeFromCoachAllowlist($user);

        $this->lift($user);

        $this->api('GET', '/api/v1/coach')->assertOk()
            ->assertJsonPath('data.state', 'ineligible')->assertJsonPath('data.lifecycle_status', 'paused');
        $this->api('POST', '/api/v1/coach/participation/resume', ['status_revision' => $this->profileOf($user)->status_revision])
            ->assertForbidden()->assertExactJson(self::DENIED);
        $this->assertSame('paused', $this->profileOf($user)->participation_status->value);
    }

    public function test_a_coach_can_be_restricted_again_after_a_lift(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        $this->restrict($user);
        $this->lift($user);
        $this->restrict($user, RestrictionReasonCategory::Security);

        $this->api('GET', '/api/v1/coach')->assertOk()->assertJsonPath('data.state', 'suspended');
        $this->assertSame(['restricted', 'restriction_lifted', 'restricted'],
            CoachStatusEvent::query()->orderBy('id')->get()->map(fn ($event) => $event->event->value)->all());
    }

    public function test_a_restriction_affects_only_the_restricted_account(): void
    {
        $other = $this->makeCoach(CoachState::Active);
        $user = $this->signedInCoach(CoachState::Active);
        $this->restrict($user);

        $this->assertFalse($this->profileOf($other)->isRestricted());
        $this->jar = [];
        $other->forceFill(['password' => static::PASSWORD])->save();
        $this->signIn($other->email)->assertOk();
        $this->api('POST', '/api/v1/coach/participation/pause', ['status_revision' => 1])->assertOk();
    }

    // ─── Records ────────────────────────────────────────────────────────────

    public function test_restriction_and_lift_are_recorded_privately_with_actor_and_reason(): void
    {
        $user = $this->signedInCoach(CoachState::Paused);

        $this->restrict($user, RestrictionReasonCategory::Fraud);
        $this->lift($user);

        [$restricted, $lifted] = CoachStatusEvent::query()->orderBy('id')->get()->all();
        $this->assertSame('restricted', $restricted->event->value);
        $this->assertSame('paused', $restricted->from_status->value);
        $this->assertSame('suspended', $restricted->to_status->value);
        $this->assertSame('paused', $restricted->participation_status->value);
        $this->assertSame('administrator', $restricted->actor_type->value);
        $this->assertSame('fraud', $restricted->reason_category->value);

        $this->assertSame('restriction_lifted', $lifted->event->value);
        $this->assertSame('suspended', $lifted->from_status->value);
        $this->assertSame('paused', $lifted->to_status->value);
        $this->assertSame('administrator', $lifted->actor_type->value);
    }

    public function test_the_owner_is_never_the_actor_of_a_restriction(): void
    {
        $user = $this->makeCoach(CoachState::Active);

        $this->expectException(\LogicException::class);
        $this->service()->apply($this->profileOf($user), RestrictionReasonCategory::Policy, CoachActorType::Owner);
    }

    // ─── No restriction, lift, admin or audit route (FR-106, TR-028) ────────

    public function test_no_route_can_restrict_lift_or_read_a_restriction(): void
    {
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            $this->assertDoesNotMatchRegularExpression('#restrict|suspend|lift|admin|audit|event#i', $route->uri());
        }

        $user = $this->signedInCoach(CoachState::Active);
        foreach (['restrict', 'restriction', 'suspend', 'lift', 'admin', 'events', 'audit'] as $path) {
            $this->api('POST', "/api/v1/coach/{$path}", ['user_id' => $user->id])->assertNotFound();
            $this->api('GET', "/api/v1/coach/{$path}")->assertNotFound();
            $this->api('POST', "/api/v1/coach/participation/{$path}", ['status_revision' => 1])->assertNotFound();
        }

        foreach (['restricted_at', 'restriction', 'suspended'] as $key) {
            $this->api('POST', '/api/v1/coach/participation/pause', ['status_revision' => 1, $key => true])
                ->assertUnprocessable()->assertJsonPath("errors.{$key}", ["This field can't be changed here."]);
            $this->api('PATCH', '/api/v1/coach/profile', ['revision' => 1, $key => true])
                ->assertUnprocessable()->assertJsonPath("errors.{$key}", ["This field can't be changed here."]);
        }
        $this->assertFalse($this->profileOf($user)->isRestricted());
    }
}
