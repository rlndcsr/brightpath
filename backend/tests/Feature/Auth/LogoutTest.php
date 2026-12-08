<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\TestCase;

/**
 * US7 (TR-012; FR-061, FR-067): Sign Out ends the session, rotates CSRF, and revokes Remember Me.
 */
class LogoutTest extends TestCase
{
    use InteractsWithAuthApi, RefreshDatabase;

    public function test_sign_out_ends_the_session_and_revokes_remember_me(): void
    {
        $user = $this->makeUser(['email' => 'ana.reyes@example.com']);
        $this->signIn('ana.reyes@example.com', self::PASSWORD, true)->assertOk();
        $before = $user->fresh();
        $xsrfBefore = $this->jar['XSRF-TOKEN'] ?? null;

        $response = $this->api('POST', '/api/v1/auth/logout');

        $response->assertOk()->assertExactJson(['message' => "You've been signed out."]);

        $recaller = $response->getCookie($this->recallerCookieName(), false);
        $this->assertNotNull($recaller, 'the recaller cookie is explicitly expired');
        $this->assertLessThan(now()->getTimestamp(), $recaller->getExpiresTime());

        $after = $user->fresh();
        $this->assertNotSame($before->remember_token, $after->remember_token);
        $this->assertNull($after->remember_expires_at);

        $this->assertNotNull($xsrfBefore);
        $this->assertArrayHasKey('XSRF-TOKEN', $this->jar);
        $this->assertNotSame($xsrfBefore, $this->jar['XSRF-TOKEN'], 'CSRF token regenerated');

        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_a_guest_gets_401(): void
    {
        $this->api('POST', '/api/v1/auth/logout')->assertUnauthorized();
    }

    public function test_the_eleventh_sign_out_in_a_minute_is_limited(): void
    {
        $this->makeUser(['email' => 'ana.reyes@example.com']);

        for ($i = 0; $i < 10; $i++) {
            $this->jar = [];
            $this->signIn('ana.reyes@example.com')->assertOk();
            $this->api('POST', '/api/v1/auth/logout')->assertOk();
        }

        $this->jar = [];
        $this->signIn('ana.reyes@example.com')->assertOk();
        $this->api('POST', '/api/v1/auth/logout')->assertTooManyRequests();
    }
}
