<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachState;
use App\Models\CoachProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * A restriction is confidential (FR-090, CR-1, TD-14; TR-012). A Suspended Coach sees only the generic
 * explanation: never the underlying participation status, status_revision, restricted_at, a reason or reason
 * category, actor details or event data. Every Suspended Coach receives the same body. Grown by every later Coach
 * endpoint that a Suspended Coach can reach.
 */
class RestrictionConfidentialityTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    /**
     * Suspend a signed-in Coach whose underlying participation status is the given one, with a high status_revision
     * so that any leak of it is detectable.
     */
    private function suspendedCoachBody(string $participation): string
    {
        $this->jar = [];
        $user = $this->signedInCoach(CoachState::Suspended);
        CoachProfile::query()->where('user_id', $user->id)->update([
            'participation_status' => $participation,
            'status_revision' => 947,
        ]);

        return $this->api('GET', '/api/v1/coach')->assertOk()->getContent();
    }

    public function test_every_suspended_coach_receives_the_same_body(): void
    {
        $bodies = array_map(fn (string $participation) => $this->suspendedCoachBody($participation), ['active', 'paused', 'deactivated']);

        $this->assertSame($bodies[0], $bodies[1]);
        $this->assertSame($bodies[0], $bodies[2]);
    }

    public function test_the_suspended_body_reveals_nothing_about_the_restriction_or_the_underlying_status(): void
    {
        foreach (['active', 'paused', 'deactivated'] as $participation) {
            $body = $this->suspendedCoachBody($participation);
            $data = json_decode($body, true)['data'];

            $this->assertSame('suspended', $data['lifecycle_status']);
            $this->assertArrayNotHasKey('status_revision', $data);

            // "restricted" itself is part of the fixed generic explanation (contracts §1).
            foreach (['947', 'status_revision', 'restricted_at', 'reason', 'category', 'safety', 'security', 'fraud', 'policy', 'actor', 'administrator', 'event', '"paused"', '"deactivated"', '"active"', 'participation_status'] as $needle) {
                $this->assertStringNotContainsString($needle, $body, "{$participation}: {$needle}");
            }
        }
    }
}
