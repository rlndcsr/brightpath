<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Support\CoachImageFixtures;
use Tests\TestCase;

/**
 * Every Coach response, errors included, is never cacheable: Cache-Control no-store, private and Pragma no-cache
 * (contracts §0.2; FR-066; TR-030). Grown by every later Coach endpoint.
 */
class CoachNoStoreTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    private function assertNoStore(TestResponse $response, string $label): void
    {
        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'), $label);
        $this->assertSame('no-cache', $response->headers->get('Pragma'), $label);
    }

    public function test_the_status_route_is_never_cacheable_in_any_state(): void
    {
        foreach (CoachState::cases() as $state) {
            $this->jar = [];
            $this->signedInCoach($state);

            $this->assertNoStore($this->api('GET', '/api/v1/coach')->assertOk(), $state->value);
        }
    }

    public function test_error_responses_are_never_cacheable(): void
    {
        $this->assertNoStore($this->api('GET', '/api/v1/coach')->assertUnauthorized(), '401');

        $user = $this->signedInCoach(CoachState::Active);
        DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);
        $this->assertNoStore($this->api('GET', '/api/v1/coach')->assertForbidden(), '403');

        DB::table('users')->where('id', $user->id)->update(['status' => 'active']);
        $this->jar = [];
        $this->signIn($user->email)->assertOk();
        for ($i = 0; $i < 120; $i++) {
            $this->api('GET', '/api/v1/coach');
        }
        $this->assertNoStore($this->api('GET', '/api/v1/coach')->assertTooManyRequests(), '429');
    }

    public function test_the_draft_routes_are_never_cacheable(): void
    {
        $uri = '/api/v1/coach/onboarding-draft';

        // Unauthenticated.
        foreach ([['GET', ''], ['POST', ''], ['PATCH', ''], ['POST', '/discard']] as [$method, $suffix]) {
            $this->assertNoStore($this->api($method, $uri.$suffix)->assertUnauthorized(), "401 {$method} {$suffix}");
        }

        // Success, 404, 409 and 422.
        $user = $this->signedInCoach(CoachState::None);
        $this->assertNoStore($this->api('GET', $uri)->assertNotFound(), 'GET 404');
        $this->assertNoStore($this->api('POST', $uri, ['x' => 1])->assertUnprocessable(), 'POST 422');
        $this->assertNoStore($this->api('POST', $uri, [])->assertCreated(), 'POST 201');
        $this->assertNoStore($this->api('POST', $uri, [])->assertConflict(), 'POST 409');
        $this->assertNoStore($this->api('GET', $uri)->assertOk(), 'GET 200');
        $this->assertNoStore($this->api('PATCH', $uri, $this->draftTokens($user, ['step' => 1]))->assertOk(), 'PATCH 200');
        $this->assertNoStore($this->api('PATCH', $uri, $this->draftTokens($user, ['step' => 9]))->assertUnprocessable(), 'PATCH 422');
        $this->assertNoStore($this->api('PATCH', $uri, $this->draftTokens($user, ['step' => 1, 'revision' => 99]))->assertConflict(), 'PATCH 409');
        $this->assertNoStore($this->api('POST', $uri.'/discard', $this->draftTokens($user))->assertOk(), 'discard 200');
        $this->assertNoStore($this->api('POST', $uri.'/discard', ['draft_id' => 'x', 'revision' => 1])->assertNotFound(), 'discard 404');

        // Account not active.
        DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);
        $this->assertNoStore($this->api('GET', $uri)->assertForbidden(), 'GET 403');
    }

    public function test_the_activation_route_is_never_cacheable(): void
    {
        $uri = '/api/v1/coach/onboarding-draft/activate';
        $this->assertNoStore($this->api('POST', $uri, [])->assertUnauthorized(), '401');

        $ineligible = $this->makeCompleteDraft(eligible: false);
        $ineligible->forceFill(['password' => static::PASSWORD])->save();
        $this->signIn($ineligible->email)->assertOk();
        $this->assertNoStore($this->api('POST', $uri, $this->draftTokens($ineligible))->assertForbidden(), '403');

        $this->jar = [];
        $user = $this->makeCompleteDraft();
        $user->forceFill(['password' => static::PASSWORD])->save();
        $this->signIn($user->email)->assertOk();
        $this->assertNoStore($this->api('POST', $uri, ['draft_id' => 'x'])->assertUnprocessable(), '422');
        $this->assertNoStore($this->api('POST', $uri, $this->draftTokens($user, ['revision' => 99]))->assertConflict(), '409 stale');
        $this->assertNoStore($this->api('POST', $uri, $this->draftTokens($user))->assertCreated(), '201');
        $this->assertNoStore($this->api('POST', $uri, ['draft_id' => 'x', 'revision' => 1])->assertConflict(), '409 profile');

        $this->jar = [];
        $this->signedInCoach(CoachState::None);
        $this->assertNoStore($this->api('POST', $uri, ['draft_id' => 'x', 'revision' => 1])->assertNotFound(), '404');
    }

    public function test_the_profile_and_dashboard_routes_are_never_cacheable(): void
    {
        $profile = '/api/v1/coach/profile';
        $dashboard = '/api/v1/coach/dashboard';

        $this->assertNoStore($this->api('GET', $profile)->assertUnauthorized(), 'profile 401');
        $this->assertNoStore($this->api('PATCH', $profile, [])->assertUnauthorized(), 'save 401');
        $this->assertNoStore($this->api('GET', $dashboard)->assertUnauthorized(), 'dashboard 401');

        $this->signedInCoach(CoachState::None);
        $this->assertNoStore($this->api('GET', $profile)->assertNotFound(), 'profile 404');
        $this->assertNoStore($this->api('PATCH', $profile, ['revision' => 1])->assertNotFound(), 'save 404');
        $this->assertNoStore($this->api('GET', $dashboard)->assertNotFound(), 'dashboard 404');

        foreach (CoachState::cases() as $state) {
            if (! $state->hasProfile()) {
                continue;
            }
            $this->jar = [];
            $this->signedInCoach($state);
            $this->assertNoStore($this->api('GET', $profile)->assertOk(), "profile 200 {$state->value}");
            $editable = in_array($state, [CoachState::Active, CoachState::Paused], true);
            $this->assertNoStore($this->api('GET', $dashboard)->assertStatus($editable ? 200 : 403), "dashboard {$state->value}");
            if ($editable) {
                $this->assertNoStore($this->api('PATCH', $profile, ['revision' => 1, 'fields' => ['headline' => 'Valid new headline']])->assertOk(), "save 200 {$state->value}");
                $this->assertNoStore($this->api('PATCH', $profile, ['revision' => 99])->assertConflict(), "save 409 {$state->value}");
                $this->assertNoStore($this->api('PATCH', $profile, ['revision' => 2, 'user_id' => 1])->assertUnprocessable(), "save 422 {$state->value}");
            } else {
                $this->assertNoStore($this->api('PATCH', $profile, ['revision' => 1])->assertForbidden(), "save 403 {$state->value}");
            }
        }
    }

    public function test_the_lifecycle_routes_are_never_cacheable(): void
    {
        $base = '/api/v1/coach/participation/';
        $actions = ['pause', 'resume', 'deactivate', 'reactivate'];

        foreach ($actions as $action) {
            $this->assertNoStore($this->api('POST', $base.$action, [])->assertUnauthorized(), "{$action} 401");
        }

        $user = $this->signedInCoach(CoachState::Active);
        $this->assertNoStore($this->api('POST', $base.'pause', [])->assertUnprocessable(), 'pause 422');
        $this->assertNoStore($this->api('POST', $base.'pause', ['status_revision' => 99])->assertConflict(), 'pause 409 stale');
        $this->assertNoStore($this->api('POST', $base.'resume', ['status_revision' => 1])->assertConflict(), 'resume 409');
        $this->assertNoStore($this->api('POST', $base.'pause', ['status_revision' => 1])->assertOk(), 'pause 200');
        $this->assertNoStore($this->api('POST', $base.'resume', ['status_revision' => 2])->assertOk(), 'resume 200');
        $this->assertNoStore($this->api('POST', $base.'deactivate', [])->assertOk(), 'deactivate 200');
        $this->assertNoStore($this->api('POST', $base.'reactivate', ['status_revision' => 4])->assertOk(), 'reactivate 200');

        $this->disableCoachActivationFlag();
        $this->api('POST', $base.'deactivate', [])->assertOk();
        $this->assertNoStore($this->api('POST', $base.'reactivate', ['status_revision' => 6])->assertForbidden(), 'reactivate 403');

        DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);
        $this->assertNoStore($this->api('POST', $base.'pause', ['status_revision' => 1])->assertForbidden(), 'account 403');
    }

    public function test_the_photo_routes_and_image_bytes_are_never_cacheable(): void
    {
        $unknown = '/api/v1/coach/photos/01JF8Y3K2M7Q9T4V6W8X0Z1A2B';

        $this->assertNoStore($this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertUnauthorized(), 'upload 401');
        $this->assertNoStore($this->api('GET', $unknown)->assertUnauthorized(), 'GET 401');
        $this->assertNoStore($this->api('POST', $unknown.'/discard', [])->assertUnauthorized(), 'discard 401');

        $this->signedInCoach(CoachState::Draft);
        $upload = $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertCreated();
        $this->assertNoStore($upload, 'upload 201');
        $id = $upload->json('data.photo.id');

        $this->assertNoStore($this->uploadPhoto(CoachImageFixtures::gif())->assertUnprocessable(), 'upload 422');
        $this->assertNoStore($this->api('GET', "/api/v1/coach/photos/{$id}")->assertOk(), 'image bytes 200');
        $this->assertNoStore($this->api('GET', $unknown)->assertNotFound(), 'GET 404');
        $this->assertNoStore($this->api('POST', $unknown.'/discard', [])->assertNotFound(), 'discard 404');
        $this->assertNoStore($this->api('POST', "/api/v1/coach/photos/{$id}/discard", [])->assertOk(), 'discard 200');

        $this->jar = [];
        $this->signedInCoach(CoachState::Deactivated);
        $this->assertNoStore($this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertForbidden(), 'upload 403');
    }
}
