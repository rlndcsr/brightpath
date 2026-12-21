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

    /**
     * Increment 4 (CR-1, SC-016): every one of the 16 Coach routes, successes, denials and errors alike, answers a
     * Suspended Coach with a body that is identical for every underlying status and reveals neither the underlying
     * status, status_revision, restricted_at, a reason or category, actor details nor event data.
     */
    public function test_all_sixteen_routes_reveal_nothing_to_a_suspended_coach_on_success_denial_or_error(): void
    {
        $draft = ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 1];
        $photo = '01JF8Y3K2M7Q9T4V6W8X0Z1A2B';
        $requests = [
            ['GET', '/api/v1/coach', []],
            ['GET', '/api/v1/coach/onboarding-draft', []],
            ['POST', '/api/v1/coach/onboarding-draft', []],
            ['POST', '/api/v1/coach/onboarding-draft', ['user_id' => 1]],
            ['PATCH', '/api/v1/coach/onboarding-draft', $draft + ['step' => 1]],
            ['POST', '/api/v1/coach/onboarding-draft/discard', $draft],
            ['POST', '/api/v1/coach/onboarding-draft/activate', $draft],
            ['POST', '/api/v1/coach/photos', []],
            ['GET', "/api/v1/coach/photos/{$photo}", []],
            ['GET', '/api/v1/coach/photos/not-a-ulid', []],
            ['POST', "/api/v1/coach/photos/{$photo}/discard", []],
            ['GET', '/api/v1/coach/profile', []],
            ['PATCH', '/api/v1/coach/profile', ['revision' => 731, 'fields' => ['headline' => 'Not permitted here']]],
            ['PATCH', '/api/v1/coach/profile', ['revision' => 'x']],
            ['GET', '/api/v1/coach/dashboard', []],
            ['POST', '/api/v1/coach/participation/pause', ['status_revision' => 947]],
            ['POST', '/api/v1/coach/participation/pause', ['status_revision' => 1]],
            ['POST', '/api/v1/coach/participation/pause', []],
            ['POST', '/api/v1/coach/participation/resume', ['status_revision' => 947]],
            ['POST', '/api/v1/coach/participation/resume', ['status_revision' => 'abc']],
            ['POST', '/api/v1/coach/participation/deactivate', []],
            ['POST', '/api/v1/coach/participation/deactivate', ['status_revision' => 947]],
            ['POST', '/api/v1/coach/participation/reactivate', ['status_revision' => 947]],
            ['POST', '/api/v1/coach/participation/reactivate', ['status_revision' => 1]],
        ];
        // Every route is exercised (the status route is also covered by the first test).
        $this->assertCount(16, array_unique(array_map(fn (array $r) => $r[0].' '.preg_replace('#/(01JF\w+|not-a-ulid)#', '/{photo}', $r[1]), $requests)));

        // Lifecycle bodies are keyed by the high token, so any echo of it is detectable.
        $needles = ['947', '731', 'restricted_at', 'reason', 'category', 'safety', 'security', 'fraud', 'policy', 'actor',
            'administrator', 'event', 'participation_status', '"paused"', '"deactivated"', '"active"', 'restriction'];
        $seen = [];

        foreach (['active', 'paused', 'deactivated'] as $participation) {
            $this->suspendedCoachBody($participation);
            CoachProfile::query()->update(['revision' => 731]);

            foreach ($requests as $i => [$method, $uri, $data]) {
                $response = $uri === '/api/v1/coach/photos' && $method === 'POST'
                    ? $this->uploadPhoto(CoachImageFixtures::jpegBaseline())
                    : $this->api($method, $uri, $data);
                $content = $response->getContent();

                $this->assertSame('no-store, private', $response->headers->get('Cache-Control'), "{$method} {$uri}");
                foreach ($needles as $needle) {
                    // The generic explanation of the status route says "restricted" itself (contracts §1).
                    $this->assertStringNotContainsString($needle, $content, "{$participation}: {$method} {$uri}: {$needle}");
                }
                if ($response->getStatusCode() === 403) {
                    $this->assertSame(json_encode(['message' => "This isn't available for your Coach profile right now."]), $content, "{$method} {$uri}");
                }

                $seen[$i][$participation] = [$response->getStatusCode(), $content];
            }
        }

        foreach ($seen as $i => $byStatus) {
            $this->assertSame($byStatus['active'], $byStatus['paused'], "request {$i}");
            $this->assertSame($byStatus['active'], $byStatus['deactivated'], "request {$i}");
        }
    }

    public function test_a_suspended_coachs_lifecycle_denials_are_identical_to_a_coach_without_the_capability(): void
    {
        // A restriction is indistinguishable from any other lack of capability: a profile-less account (and an
        // ineligible Resume) get the same generic 403 body.
        $denied = [403, json_encode(['message' => "This isn't available for your Coach profile right now."])];

        $this->suspendedCoachBody('paused');
        $suspended = $this->api('POST', '/api/v1/coach/participation/resume', ['status_revision' => 947]);

        $this->jar = [];
        $this->signedInCoach(CoachState::None);
        $none = $this->api('POST', '/api/v1/coach/participation/resume', ['status_revision' => 1]);

        $this->assertSame($denied, [$suspended->getStatusCode(), $suspended->getContent()]);
        $this->assertSame($denied, [$none->getStatusCode(), $none->getContent()]);
    }
}
