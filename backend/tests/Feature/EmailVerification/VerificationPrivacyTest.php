<?php

namespace Tests\Feature\EmailVerification;

use App\EmailVerification\VerificationToken;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use ReflectionProperty;
use Symfony\Component\Finder\Finder;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithVerificationMail;
use Tests\Support\CapturingTransport;
use Tests\Support\ThrowingTransport;
use Tests\TestCase;

/**
 * Privacy and bypass (T019; TR-007, SC-006, SPR-004 to SPR-006, TC-3; FR-030, FR-031, TR-009).
 *
 * Across registration, send (success, refusal, transport failure) and confirmation (every outcome), no raw token,
 * link, token hash or recipient address appears in logs, exception reports, or any response other than the confirm
 * response's own account representation. Nothing but ConfirmEmailVerification sets users.email_verified_at, and no
 * verification restriction is added to any route.
 */
class VerificationPrivacyTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithVerificationMail, RefreshDatabase;

    private const EMAIL = 'privacy.check@example.test';

    /** @var list<string> */
    private array $responses = [];

    private function record(TestResponse $response): TestResponse
    {
        $this->responses[] = (string) $response->getContent();

        return $response;
    }

    /**
     * @param  list<string>  $secrets
     */
    private function assertNoLeak(array $secrets, string $where, string $haystack): void
    {
        foreach ($secrets as $i => $secret) {
            $this->assertFalse(str_contains($haystack, $secret), "{$where}: sensitive value #{$i} must not appear.");
        }
    }

    public function test_no_token_link_hash_or_recipient_leaks_across_every_flow(): void
    {
        $this->freezeSecond();
        Exceptions::fake();
        $this->captureLogs();
        $this->enableRegistration();
        $capture = $this->useInMemorySmtp(new CapturingTransport);

        // Registration (sends the first link).
        $this->record($this->api('POST', '/api/v1/auth/register', $this->validRegistration(['email' => self::EMAIL])))->assertCreated();
        $first = $this->tokenFrom($capture->messages[0]);

        // Send: refused by the cooldown, then a failed transport, then a success.
        $this->record($this->api('POST', '/api/v1/auth/email-verification'))->assertStatus(429);
        $this->travel(61)->seconds();
        $this->useInMemorySmtp(new ThrowingTransport);
        $this->record($this->api('POST', '/api/v1/auth/email-verification'))->assertStatus(503);
        $this->travel(61)->seconds();
        $capture = $this->useInMemorySmtp(new CapturingTransport);
        $this->record($this->api('POST', '/api/v1/auth/email-verification'))->assertOk();
        $second = $this->tokenFrom($capture->messages[0]);
        // A refused transport.
        $this->travel(61)->seconds();
        config(['mail.default' => 'log']);
        $this->record($this->api('POST', '/api/v1/auth/email-verification'))->assertStatus(503);

        // Confirm: malformed, superseded (the first link), then the current link, then a repeat.
        $this->record($this->api('POST', '/api/v1/auth/email-verification/confirm', ['token' => 'short']))->assertStatus(422);
        $this->record($this->api('POST', '/api/v1/auth/email-verification/confirm', ['token' => $first]))->assertStatus(422);
        $verified = $this->api('POST', '/api/v1/auth/email-verification/confirm', ['token' => $second])->assertOk();
        $this->record($this->api('POST', '/api/v1/auth/email-verification/confirm', ['token' => $second]))->assertOk();
        // A validation failure elsewhere (registration while signed in is refused; a profile update with bad input).
        $this->record($this->api('PATCH', '/api/v1/profile', ['first_name' => str_repeat('x', 500)]));

        $secrets = [$first, $second, VerificationToken::hash($first), VerificationToken::hash($second), 'verify-email#token'];

        $this->assertNoLeak([...$secrets, self::EMAIL], 'logs', $this->loggedText());
        foreach ($this->responses as $i => $body) {
            $this->assertNoLeak($secrets, "response {$i}", $body);
        }
        // The confirm response carries only the caller's own account representation, never the token or link.
        $this->assertNoLeak($secrets, 'confirm response', (string) $verified->getContent());
        Exceptions::assertNothingReported();
    }

    public function test_the_token_field_is_never_flashed(): void
    {
        $handler = $this->app->make(ExceptionHandler::class);
        $dontFlash = (new ReflectionProperty($handler, 'dontFlash'))->getValue($handler);

        $this->assertContains('token', $dontFlash);
    }

    public function test_a_database_failure_in_a_verification_path_is_reported_redacted(): void
    {
        $this->captureLogs();
        $user = $this->makeUser(['email' => self::EMAIL]);
        $this->signIn($user->email)->assertOk();
        Schema::drop('email_verifications');

        $this->api('POST', '/api/v1/auth/email-verification')
            ->assertStatus(500)->assertExactJson(['message' => 'Something went wrong. Please try again.']);

        $this->assertContains('Database query failed.', $this->loggedMessages());
        $this->assertNoLeak([self::EMAIL, VerificationToken::emailHash(self::EMAIL), 'email_verifications'], 'logs', $this->loggedText());
    }

    public function test_only_the_confirmation_action_writes_email_verified_at(): void
    {
        $writers = [];
        $finder = (new Finder)->files()->name('*.php')->in([app_path(), base_path('routes'), config_path(), database_path('seeders')]);
        foreach ($finder as $file) {
            $code = (string) file_get_contents($file->getRealPath());
            if (preg_match("/['\"]email_verified_at['\"]\s*=>|->email_verified_at\s*=(?!=)|markEmailAsVerified/", $code) === 1) {
                $writers[] = str_replace('\\', '/', substr($file->getRealPath(), strlen(base_path()) + 1));
            }
        }

        // Known read-only sites: the model's cast declaration and the two API serializations. Each is checked to contain
        // no write call at all, so a later write added there is still caught.
        $readOnly = ['app/Models/User.php', 'app/Http/Resources/UserResource.php', 'app/Http/Resources/ProfileResource.php'];
        foreach ($readOnly as $file) {
            $code = (string) file_get_contents(base_path($file));
            $this->assertSame(0, preg_match('/(forceFill|update|fill|create)\([^)]*email_verified_at/s', $code), "{$file}: read only");
            $this->assertSame(0, preg_match('/->email_verified_at\s*=(?!=)/', $code), "{$file}: read only");
        }

        $this->assertSame(['app/EmailVerification/ConfirmEmailVerification.php'], array_values(array_diff($writers, $readOnly)));
    }

    public function test_no_console_command_verifies_an_account(): void
    {
        $commands = array_keys(Artisan::all());

        $this->assertSame([], array_values(array_filter($commands, fn (string $name) => str_contains($name, 'verif'))));
    }

    public function test_no_route_requires_a_verified_email(): void
    {
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            $middleware = RouteFacade::gatherRouteMiddleware($route);
            foreach ($middleware as $m) {
                $name = is_string($m) ? $m : get_class($m);
                $this->assertFalse(str_starts_with($name, EnsureEmailIsVerified::class), "{$route->uri()}: no verified-email middleware");
                $this->assertNotSame('verified', $name, $route->uri());
            }
        }
    }

    public function test_an_unverified_account_keeps_every_capability(): void
    {
        $user = $this->makeUser(['email' => self::EMAIL]);
        $this->assertNull($user->email_verified_at);
        $this->signIn($user->email)->assertOk();

        $this->api('GET', '/api/v1/auth/me')->assertOk();
        $this->api('GET', '/api/v1/profile')->assertOk();
        $this->api('PATCH', '/api/v1/profile', ['first_name' => 'Ana'])->assertOk();
        $this->api('GET', '/api/v1/coach')->assertOk();
        $this->api('POST', '/api/v1/coach/onboarding-draft')->assertCreated();
        $this->api('POST', '/api/v1/auth/logout')->assertSuccessful();
        $this->assertSame(0, DB::table('users')->whereNotNull('email_verified_at')->count());
    }
}
