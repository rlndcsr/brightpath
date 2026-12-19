<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * Session owner only (contracts §0.2; FR-049, SPR-002; TR-006). No route or query parameter selects another
 * account, and bearer tokens never authenticate. Grown by every later Coach endpoint.
 */
class CoachOwnershipTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    public function test_each_session_sees_only_its_own_coach_state(): void
    {
        $active = $this->signedInCoach(CoachState::Active);
        $activeJar = $this->jar;

        $this->jar = [];
        $none = $this->signedInCoach(CoachState::None);
        $noneJar = $this->jar;

        $this->jar = $activeJar;
        $this->api('GET', '/api/v1/coach')->assertOk()->assertJsonPath('data.state', 'active');

        $this->jar = $noneJar;
        $this->api('GET', '/api/v1/coach')->assertOk()->assertJsonPath('data.state', 'none');

        foreach (['user_id', 'id', 'account', 'coach', 'profile_id'] as $parameter) {
            $this->api('GET', "/api/v1/coach?{$parameter}={$active->id}")->assertOk()->assertJsonPath('data.state', 'none');
        }

        $this->assertNotSame($active->id, $none->id);
    }

    public function test_bearer_tokens_never_authenticate(): void
    {
        $this->makeCoach(CoachState::Active);

        $this->api('GET', '/api/v1/coach', [], ['Authorization' => 'Bearer 1|fictional-token-value'])
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_the_route_takes_no_identifier_segment(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        $this->api('GET', '/api/v1/coach/'.$user->id)->assertNotFound();
    }
}
