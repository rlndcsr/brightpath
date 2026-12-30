<?php

namespace Tests\Feature\CoachServices;

use App\Enums\AccountStatus;
use App\Enums\CoachState;
use App\Enums\ServiceStatus;
use App\Models\CoachService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Concerns\InteractsWithServices;
use Tests\TestCase;

/** TR-002: every cell of the FR-006 matrix by direct request, and the account, session and CSRF rules (US6, SPR-003, SPR-004). */
class ServiceCapabilityMatrixTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, InteractsWithServices, RefreshDatabase;

    private const NO_PROFILE = [404, 'No Coach profile found.'];

    private const DENIED = [403, "This isn't available for your Coach profile right now."];

    private const PAUSED = [403, 'Your Coach participation is paused. Resume it to publish services.'];

    private const OK = [200, null];

    /** @return array<string, array{CoachState, array{int, ?string}, array{int, ?string}, array{int, ?string}}> read, manage, publish */
    public static function matrix(): array
    {
        return [
            'none' => [CoachState::None, self::NO_PROFILE, self::NO_PROFILE, self::NO_PROFILE],
            'draft' => [CoachState::Draft, self::NO_PROFILE, self::NO_PROFILE, self::NO_PROFILE],
            'active' => [CoachState::Active, self::OK, self::OK, self::OK],
            'paused' => [CoachState::Paused, self::OK, self::OK, self::PAUSED],
            'deactivated' => [CoachState::Deactivated, self::OK, self::DENIED, self::DENIED],
            'suspended' => [CoachState::Suspended, self::OK, self::DENIED, self::DENIED],
            'ineligible' => [CoachState::Ineligible, self::OK, self::DENIED, self::DENIED],
        ];
    }

    /**
     * Every operation on services prepared for it: [capability, method, URI, body].
     *
     * @return array<string, array{string, string, string, array<string, mixed>}>
     */
    private function operations(User $user, CoachState $state): array
    {
        $uri = fn (ServiceStatus $status, string $action = '') => $state->hasProfile()
            ? $this->serviceUri($this->makeService($user, $status), $action)
            : self::SERVICES.'/01JF8Y3K2M7Q9T4V6W8X0Z1A2C'.($action === '' ? '' : "/{$action}");

        return [
            'list' => ['read', 'GET', self::SERVICES, []],
            'locations' => ['read', 'GET', '/api/v1/coach/service-locations', []],
            'view' => ['read', 'GET', $uri(ServiceStatus::Published), []],
            'create' => ['manage', 'POST', self::SERVICES, $this->creation($this->serviceFields())],
            'edit' => ['manage', 'PATCH', $uri(ServiceStatus::Draft), ['revision' => 1, 'fields' => ['title' => 'A new title']]],
            'unpublish' => ['manage', 'POST', $uri(ServiceStatus::Published, 'unpublish'), ['revision' => 1]],
            'archive' => ['manage', 'POST', $uri(ServiceStatus::Unpublished, 'archive'), ['revision' => 1]],
            'publish new' => ['publish', 'POST', self::SERVICES, $this->creation($this->serviceFields(), 'publish')],
            'publish' => ['publish', 'POST', $uri(ServiceStatus::Draft, 'publish'), ['revision' => 1]],
            'republish' => ['publish', 'POST', $uri(ServiceStatus::Unpublished, 'publish'), ['revision' => 1]],
        ];
    }

    private function rows(): array
    {
        return CoachService::query()->orderBy('id')->get()->map->getAttributes()->all();
    }

    #[DataProvider('matrix')]
    public function test_every_cell_by_direct_request(CoachState $state, array $read, array $manage, array $publish): void
    {
        $user = $this->signedInCoach($state);
        $expected = compact('read', 'manage', 'publish');

        foreach ($this->operations($user, $state) as $label => [$capability, $method, $uri, $body]) {
            [$status, $message] = $expected[$capability];
            $before = $this->rows();
            $response = $this->api($method, $uri, $body);

            if ($message === null) {
                $this->assertContains($response->getStatusCode(), [200, 201], $label);
            } else {
                $response->assertStatus($status)->assertExactJson(['message' => $message]);
                $this->assertSame($before, $this->rows(), $label);
            }
        }
    }

    public function test_an_ineligible_paused_coach_is_read_only(): void
    {
        $user = $this->signedInCoach(CoachState::Paused);
        $service = $this->makeService($user, ServiceStatus::Published);
        $this->removeFromCoachAllowlist($user);

        $this->api('GET', $this->serviceUri($service))->assertOk()->assertJsonPath('data.actions', ['edit' => false, 'publish' => false, 'unpublish' => false, 'archive' => false]);
        $this->api('POST', $this->serviceUri($service, 'unpublish'), ['revision' => 1])->assertForbidden();
    }

    public function test_guests_and_inactive_accounts_are_refused(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $operations = $this->operations($user, CoachState::Active);
        $before = $this->rows();

        $user->forceFill(['status' => AccountStatus::Suspended->value])->save();
        // The first request is refused as inactive and ends the session, so the rest are refused as signed out.
        foreach (array_values($operations) as $i => [, $method, $uri, $body]) {
            $this->assertSame($i === 0 ? 403 : 401, $this->api($method, $uri, $body)->assertJsonMissingPath('data')->getStatusCode(), $uri);
        }

        $this->jar = [];
        foreach ($operations as $label => [, $method, $uri, $body]) {
            $this->assertSame(401, $this->api($method, $uri, $body)->assertJsonMissingPath('data')->getStatusCode(), $label);
        }
        $this->assertSame($before, $this->rows());
    }

    public function test_changes_need_a_csrf_token_and_responses_are_never_stored(): void
    {
        $this->setEnvironment('local');
        $user = $this->signedInCoach(CoachState::Active);
        $operations = $this->operations($user, CoachState::Active);
        $before = $this->rows();

        foreach ($operations as $label => [, $method, $uri, $body]) {
            if ($method !== 'GET') {
                $this->assertSame(419, $this->api($method, $uri, $body, [], false)->getStatusCode(), $label);
            }
        }
        $this->assertSame($before, $this->rows());

        foreach ($operations as [, $method, $uri, $body]) {
            $this->assertStringContainsString('no-store', (string) $this->api($method, $uri, $body)->headers->get('Cache-Control'));
        }
    }

    public function test_a_state_change_after_the_editor_opened_decides_the_save(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $service = $this->makeService($user);
        $this->api('GET', $this->serviceUri($service))->assertJsonPath('data.actions.edit', true);
        $before = $this->serviceRow($service);

        $this->coachProfile($user)->forceFill(['restricted_at' => now()])->save();

        $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['title' => 'A new title']])->assertForbidden();
        $this->assertSame($before, $this->serviceRow($service));
    }

    public function test_the_thirty_first_change_in_a_minute_is_limited_and_reads_are_not(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $service = $this->makeService($user);

        for ($i = 0; $i < 30; $i++) {
            $this->api('PATCH', $this->serviceUri($service), [])->assertUnprocessable();
        }
        $this->api('PATCH', $this->serviceUri($service), [])->assertTooManyRequests();
        $this->api('GET', $this->serviceUri($service))->assertOk();
    }
}
