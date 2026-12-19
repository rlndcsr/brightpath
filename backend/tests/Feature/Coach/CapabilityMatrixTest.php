<?php

namespace Tests\Feature\Coach;

use App\Coach\CoachAccess;
use App\Enums\CoachState;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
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
            'active' => [CoachState::Active, true, ['view_dashboard', 'view_profile', 'edit_profile', 'manage_photo', 'pause', 'deactivate']],
            'paused' => [CoachState::Paused, true, ['view_dashboard', 'view_profile', 'edit_profile', 'manage_photo', 'resume', 'deactivate']],
            'deactivated' => [CoachState::Deactivated, true, ['view_profile', 'reactivate']],
            'suspended' => [CoachState::Suspended, true, ['view_profile']],
            'ineligible' => [CoachState::Ineligible, false, ['view_profile', 'pause', 'deactivate']],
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
        ], array_keys($flags));
        $this->assertSame($granted, array_keys(array_filter($flags)));

        // The flags shown are exactly what the backend enforces.
        $this->assertSame($flags, app(CoachAccess::class)->capabilities(app(CoachAccess::class)->state(User::find($user->id))));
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
}
