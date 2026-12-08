<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\TestCase;

/**
 * FR-068: CSRF protection stays enabled on every state-changing auth endpoint.
 *
 * The framework skips CSRF verification only while the environment is "testing", so these tests run
 * the requests as "local" to exercise the real middleware. Real browser cookies and the X-XSRF-TOKEN
 * header are verified separately by the browser harness (quickstart G7).
 */
class CsrfProtectionTest extends TestCase
{
    use InteractsWithAuthApi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'local';
    }

    public function test_state_changing_requests_without_a_token_are_refused_with_419(): void
    {
        $this->makeUser(['email' => 'ana.reyes@example.com']);

        foreach (['/api/v1/auth/login', '/api/v1/auth/register', '/api/v1/auth/logout'] as $uri) {
            $this->jar = [];
            $response = $this->api('POST', $uri, ['email' => 'ana.reyes@example.com', 'password' => self::PASSWORD], [], false);

            $response->assertStatus(419)->assertExactJson(['message' => 'Your session expired. Please try again.']);
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'), $uri);
        }

        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_a_wrong_token_is_refused(): void
    {
        $this->makeUser(['email' => 'ana.reyes@example.com']);
        $this->api('GET', '/sanctum/csrf-cookie')->assertNoContent();

        $this->api('POST', '/api/v1/auth/login', ['email' => 'ana.reyes@example.com', 'password' => self::PASSWORD], [
            'X-CSRF-TOKEN' => 'not-the-session-token',
        ])->assertStatus(419);
    }

    public function test_the_token_from_the_csrf_cookie_is_accepted_and_rotates_on_sign_out(): void
    {
        $this->makeUser(['email' => 'ana.reyes@example.com']);

        $this->signIn('ana.reyes@example.com')->assertOk();
        $tokenWhileSignedIn = $this->jar['XSRF-TOKEN'];

        $this->api('POST', '/api/v1/auth/logout')->assertOk();
        $this->assertNotSame($tokenWhileSignedIn, $this->jar['XSRF-TOKEN']);

        // The pre-sign-out token is no longer valid; the fresh one is.
        $this->signIn('ana.reyes@example.com', self::PASSWORD, false);
        $this->api('POST', '/api/v1/auth/logout', [], ['X-CSRF-TOKEN' => $tokenWhileSignedIn])->assertStatus(419);
        $this->api('POST', '/api/v1/auth/logout')->assertOk();
    }

    public function test_the_sixty_first_csrf_cookie_request_in_a_minute_is_limited_then_allowed_again(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->api('GET', '/sanctum/csrf-cookie')->assertNoContent();
        }

        $this->api('GET', '/sanctum/csrf-cookie')->assertTooManyRequests()->assertHeader('Retry-After');

        $this->travel(61)->seconds();
        $this->api('GET', '/sanctum/csrf-cookie')->assertNoContent();
    }

    public function test_the_csrf_cookie_is_readable_by_the_spa_and_the_session_cookie_is_not(): void
    {
        $response = $this->api('GET', '/sanctum/csrf-cookie');

        $response->assertNoContent();
        $xsrf = $response->getCookie('XSRF-TOKEN', false);
        $session = $response->getCookie($this->sessionCookieName(), false);

        $this->assertNotNull($xsrf);
        $this->assertFalse($xsrf->isHttpOnly());
        $this->assertNotNull($session);
        $this->assertTrue($session->isHttpOnly());
        $this->assertSame('lax', strtolower((string) $session->getSameSite()));
    }
}
