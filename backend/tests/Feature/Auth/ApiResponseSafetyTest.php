<?php

namespace Tests\Feature\Auth;

use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\TestCase;
use Throwable;

/**
 * TR-012, FR-065, FR-066: API errors never leak internals, and auth responses are never cacheable.
 */
class ApiResponseSafetyTest extends TestCase
{
    use InteractsWithAuthApi, RefreshDatabase;

    public function test_unexpected_errors_return_a_generic_500_even_in_debug_mode(): void
    {
        config(['app.debug' => true]);
        Route::middleware('api')->get('/api/v1/auth/__test-boom', function () {
            throw new RuntimeException('SQLSTATE[HY000] secret detail in /var/www/app.php');
        });

        $response = $this->api('GET', '/api/v1/auth/__test-boom');

        $response->assertStatus(500)->assertExactJson(['message' => 'Something went wrong. Please try again.']);
        $body = $response->getContent();
        foreach (['exception', 'trace', 'file', 'line', 'SQLSTATE', 'RuntimeException', 'secret'] as $needle) {
            $this->assertStringNotContainsString($needle, $body);
        }
    }

    /**
     * Tests log to the "null" channel (phpunit.xml), so they never write to the development log file. Log events
     * still fire, which lets this test inspect everything a real channel would have received (SC-012, K2).
     */
    public function test_reported_failures_are_logged_without_password_fragments_and_never_reach_the_development_log(): void
    {
        $this->assertSame('null', config('logging.default'));

        $logFile = storage_path('logs/laravel.log');
        clearstatcache();
        $sizeBefore = is_file($logFile) ? filesize($logFile) : null;

        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
            $logged[] = $event;
        });

        $this->enableRegistration();
        UserProfile::creating(function () {
            throw new RuntimeException('simulated failure');
        });
        $password = 'Mk'.Str::random(30);

        $this->api('POST', '/api/v1/auth/register', $this->validRegistration([
            'password' => $password,
            'password_confirmation' => $password,
        ]))->assertStatus(500);

        $this->assertNotEmpty($logged, 'the failure is still reported');
        $everything = '';
        foreach ($logged as $event) {
            $everything .= $event->level.' '.$event->message;
            foreach ($event->context as $value) {
                $everything .= $value instanceof Throwable
                    ? ' '.$value->getMessage().' '.$value->getTraceAsString()
                    : ' '.json_encode($value);
            }
        }
        $this->assertStringContainsString('simulated failure', $everything);
        // getTraceAsString() shortens string arguments to 15 characters, so look for a 10-character prefix.
        $this->assertStringNotContainsString(substr($password, 0, 10), $everything);

        clearstatcache();
        $this->assertSame($sizeBefore, is_file($logFile) ? filesize($logFile) : null, 'the development log is untouched');
    }

    public function test_http_errors_hide_debug_details_in_debug_mode(): void
    {
        config(['app.debug' => true]);

        $response = $this->api('GET', '/api/v1/auth/does-not-exist');

        $response->assertNotFound();
        $this->assertSame(['message'], array_keys($response->json()));
    }

    public function test_auth_responses_are_not_cacheable(): void
    {
        $user = $this->makeUser();

        $responses = [
            'me (guest)' => $this->api('GET', '/api/v1/auth/me'),
            'logout (guest)' => $this->api('POST', '/api/v1/auth/logout'),
            'login (422)' => $this->api('POST', '/api/v1/auth/login', []),
            'login (401)' => $this->signIn($user->email, 'wrong-password-value'),
            'register (403)' => $this->api('POST', '/api/v1/auth/register', $this->validRegistration()),
            'login (200)' => $this->signIn($user->email),
            'me (200)' => $this->api('GET', '/api/v1/auth/me'),
            'login (409)' => $this->signIn($user->email),
            'logout (200)' => $this->api('POST', '/api/v1/auth/logout'),
        ];

        foreach ($responses as $label => $response) {
            $cacheControl = (string) $response->headers->get('Cache-Control');
            $this->assertStringContainsString('no-store', $cacheControl, $label);
            $this->assertStringContainsString('private', $cacheControl, $label);
        }
    }

    public function test_unauthenticated_me_returns_json_401_not_a_redirect(): void
    {
        $this->api('GET', '/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);

        // Without an Accept header the API still answers with JSON.
        $this->get('/api/v1/auth/me')->assertUnauthorized()->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_csrf_cookie_endpoint_returns_204(): void
    {
        $this->api('GET', '/sanctum/csrf-cookie')->assertNoContent();
    }
}
