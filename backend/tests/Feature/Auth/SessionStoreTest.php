<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\TestCase;

/**
 * US7 (TR-012; FR-059, FR-061): server-side sessions in the database store.
 */
class SessionStoreTest extends TestCase
{
    use InteractsWithAuthApi, RefreshDatabase;

    private function sessionIdFromJar(): string
    {
        // The session cookie value is the session ID.
        return $this->jar[$this->sessionCookieName()];
    }

    public function test_sign_in_regenerates_and_sign_out_destroys_the_server_session(): void
    {
        $this->assertSame('database', config('session.driver'));
        $user = $this->makeUser(['email' => 'ana.reyes@example.com']);

        $this->api('GET', '/sanctum/csrf-cookie')->assertNoContent();
        $guestSession = $this->sessionIdFromJar();
        $this->assertTrue(DB::table('sessions')->where('id', $guestSession)->exists());

        $this->signIn('ana.reyes@example.com')->assertOk();
        $authSession = $this->sessionIdFromJar();

        $this->assertNotSame($guestSession, $authSession);
        $this->assertFalse(DB::table('sessions')->where('id', $guestSession)->exists(), 'pre-login session removed');
        $this->assertSame($user->id, DB::table('sessions')->where('id', $authSession)->value('user_id'));

        $oldJar = $this->jar;
        $this->api('POST', '/api/v1/auth/logout')->assertOk();

        $this->assertFalse(DB::table('sessions')->where('id', $authSession)->exists(), 'signed-in session destroyed');

        // Replaying the old session cookie does not authenticate.
        $this->jar = $oldJar;
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_sessions_expire_after_the_idle_lifetime(): void
    {
        $this->assertSame(120, (int) config('session.lifetime'));
        $this->makeUser(['email' => 'ana.reyes@example.com']);
        $this->signIn('ana.reyes@example.com')->assertOk();

        $this->travel(119)->minutes();
        $this->api('GET', '/api/v1/auth/me')->assertOk();

        $this->travel(121)->minutes();
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }
}
