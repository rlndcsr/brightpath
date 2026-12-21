<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * The Learner workspace is unaffected by any Coach state (FR-079 "Learner workspace" row; FR-086; TR-027), and
 * the account status always wins over the Coach state (data-model §7 step 1; Feature 001 OD-2).
 */
class LearnerCapabilityPreservationTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    /**
     * @return array<string, array{CoachState}>
     */
    public static function coachStates(): array
    {
        return array_combine(
            array_map(fn (CoachState $state) => $state->value, CoachState::cases()),
            array_map(fn (CoachState $state) => [$state], CoachState::cases()),
        );
    }

    #[DataProvider('coachStates')]
    public function test_the_learner_account_and_profile_work_in_every_coach_state(CoachState $state): void
    {
        $user = $this->signedInCoach($state);

        $this->api('GET', '/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
        $this->api('GET', '/api/v1/profile')->assertOk()->assertJsonPath('data.account.email', $user->email);
        $this->api('PATCH', '/api/v1/profile', ['bio' => 'Learning Filipino cooking on weekends.'])
            ->assertOk()
            ->assertJsonPath('data.profile.bio', 'Learning Filipino cooking on weekends.');
    }

    #[DataProvider('coachStates')]
    public function test_the_account_status_wins_over_every_coach_state(CoachState $state): void
    {
        $user = $this->signedInCoach($state);
        DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);

        $this->api('GET', '/api/v1/coach')
            ->assertForbidden()
            ->assertExactJson(['message' => "This account can't be used right now."]);

        // Feature 001: the session was ended.
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }
}
