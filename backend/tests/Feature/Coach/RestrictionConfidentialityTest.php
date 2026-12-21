<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachState;
use App\Models\CoachProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Support\CoachImageFixtures;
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

    /**
     * Increment 3: the profile route answers every Suspended Coach with one body, and the save and dashboard routes
     * with the fixed generic 403, whatever the underlying status, revision or status_revision.
     */
    public function test_the_profile_and_dashboard_routes_reveal_nothing_to_a_suspended_coach(): void
    {
        $denied = [403, json_encode(['message' => "This isn't available for your Coach profile right now."])];
        $profileBodies = [];

        foreach (['active', 'paused', 'deactivated'] as $participation) {
            $this->suspendedCoachBody($participation);
            CoachProfile::query()->update(['revision' => 731]);

            $profile = $this->api('GET', '/api/v1/coach/profile')->assertOk();
            $profileBodies[] = $profile->getContent();
            foreach (['947', '731', 'status_revision', '"revision"', 'restricted_at', 'reason', 'category', 'participation_status', '"paused"', '"deactivated"', '"active"'] as $needle) {
                $this->assertStringNotContainsString($needle, $profile->getContent(), "{$participation}: {$needle}");
            }

            foreach ([
                ['PATCH', '/api/v1/coach/profile', ['revision' => 731, 'fields' => ['headline' => 'Not permitted here']]],
                ['PATCH', '/api/v1/coach/profile', ['revision' => 1]],
                ['GET', '/api/v1/coach/dashboard', []],
            ] as [$method, $uri, $data]) {
                $response = $this->api($method, $uri, $data);
                $this->assertSame($denied, [$response->getStatusCode(), $response->getContent()], "{$participation}: {$method} {$uri}");
            }
        }

        $this->assertSame($profileBodies[0], $profileBodies[1]);
        $this->assertSame($profileBodies[0], $profileBodies[2]);
    }

    /**
     * Increment 2 routes reachable by a Suspended Coach answer with fixed bodies that are identical for every
     * underlying status and name no cause.
     */
    public function test_the_draft_routes_answer_a_suspended_coach_with_fixed_bodies(): void
    {
        $requests = [
            ['GET', '/api/v1/coach/onboarding-draft', []],
            ['POST', '/api/v1/coach/onboarding-draft', []],
            ['PATCH', '/api/v1/coach/onboarding-draft', ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 1, 'step' => 1]],
            ['POST', '/api/v1/coach/onboarding-draft/discard', ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 1]],
            ['POST', '/api/v1/coach/onboarding-draft/activate', ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 1]],
        ];

        $denied = [403, json_encode(['message' => "This isn't available for your Coach profile right now."])];
        $bodies = [];
        foreach (['active', 'paused', 'deactivated'] as $participation) {
            $this->suspendedCoachBody($participation);

            foreach ($requests as $i => [$method, $uri, $data]) {
                $response = $this->api($method, $uri, $data);
                $bodies[$i][$participation] = [$response->getStatusCode(), $response->getContent()];
            }

            // Photo management is denied with the generic body, whatever the underlying status.
            $upload = $this->uploadPhoto(CoachImageFixtures::jpegBaseline());
            $this->assertSame($denied, [$upload->getStatusCode(), $upload->getContent()], "upload {$participation}");
            $discard = $this->api('POST', '/api/v1/coach/photos/01JF8Y3K2M7Q9T4V6W8X0Z1A2B/discard', []);
            $this->assertSame($denied, [$discard->getStatusCode(), $discard->getContent()], "discard {$participation}");
        }

        foreach ($bodies as $i => $byStatus) {
            $this->assertSame([409, json_encode(['message' => 'You already have a Coach profile.'])], $byStatus['active'], "request {$i}");
            $this->assertSame($byStatus['active'], $byStatus['paused'], "request {$i}");
            $this->assertSame($byStatus['active'], $byStatus['deactivated'], "request {$i}");
        }
    }
}
