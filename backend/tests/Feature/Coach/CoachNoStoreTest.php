<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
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
}
