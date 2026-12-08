<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;

/**
 * Browser-like helpers for the authentication API tests.
 *
 * Every call behaves like a separate browser request: auth guards and the session driver are reset,
 * cookies are carried in a jar (honouring expiry and "forget" cookies), and the request comes from the
 * allowlisted SPA origin so Sanctum treats it as stateful. Sessions use the database driver so session
 * state lives only in storage, never in a reused in-memory object.
 *
 * CSRF verification is skipped by the framework while running unit tests; 419 behaviour is verified
 * over real HTTP instead (quickstart G7, browser harness).
 */
trait InteractsWithAuthApi
{
    public const FRONTEND_ORIGIN = 'http://localhost:3000';

    public const PASSWORD = 'Fictional-Pass-2026!';

    /** @var array<string, string> */
    protected array $jar = [];

    protected function setUpInteractsWithAuthApi(): void
    {
        config(['session.driver' => 'database']);
    }

    protected function api(string $method, string $uri, array $data = [], array $headers = [], bool $withCsrf = true): TestResponse
    {
        // Like the SPA: obtain the CSRF cookie before the first state-changing request. (The framework only
        // skips CSRF verification while the environment is "testing"; registration tests run as "local".)
        if ($withCsrf && $method !== 'GET' && ! isset($this->jar['XSRF-TOKEN'])) {
            $this->api('GET', '/sanctum/csrf-cookie');
        }

        $this->freshRequestState();

        $this->defaultCookies = $this->jar;
        $this->defaultHeaders = [];

        $csrf = $withCsrf && $method !== 'GET' && isset($this->jar['XSRF-TOKEN'])
            ? ['X-CSRF-TOKEN' => $this->jar['XSRF-TOKEN']]
            : [];

        $response = $this->withCredentials()
            ->withHeaders(array_merge([
                'Origin' => self::FRONTEND_ORIGIN,
                'Referer' => self::FRONTEND_ORIGIN.'/',
                'Accept' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
            ], $csrf, $headers))
            ->json($method, $uri, $data);

        $this->absorbCookies($response);

        return $response;
    }

    /**
     * Forget per-request singletons so nothing survives between requests except storage and cookies.
     */
    protected function freshRequestState(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app['cookie']->flushQueuedCookies();
        // Authenticate::shouldUse('sanctum') changes the default guard for the rest of a process; reset it.
        config(['auth.defaults.guard' => 'web']);
        $this->app['auth']->resolveUsersUsing(fn ($guard = null) => $this->app['auth']->guard($guard)->user());
    }

    protected function absorbCookies(TestResponse $response): void
    {
        foreach ($response->headers->getCookies() as $cookie) {
            $name = $cookie->getName();
            $expires = $cookie->getExpiresTime();

            if ($cookie->getValue() === null || ($expires !== 0 && $expires < Carbon::now()->getTimestamp())) {
                unset($this->jar[$name]);

                continue;
            }

            try {
                $this->jar[$name] = $response->getCookie($name, true, false)->getValue();
            } catch (DecryptException) {
                $this->jar[$name] = $cookie->getValue();
            }
        }
    }

    protected function sessionCookieName(): string
    {
        return config('session.cookie');
    }

    protected function recallerCookieName(): string
    {
        return Auth::guard('web')->getRecallerName();
    }

    protected function dropCookie(string $name): void
    {
        unset($this->jar[$name]);
    }

    protected function makeUser(array $attributes = [], string $password = self::PASSWORD): User
    {
        $user = User::factory()->create(array_merge(['password' => $password], $attributes));
        UserProfile::factory()->for($user)->create();

        return $user->fresh();
    }

    protected function signIn(string $email, string $password = self::PASSWORD, bool $remember = false): TestResponse
    {
        return $this->api('POST', '/api/v1/auth/login', [
            'email' => $email,
            'password' => $password,
            'remember' => $remember,
        ]);
    }

    protected function enableRegistration(): void
    {
        $this->app['env'] = 'local';
        config(['brightpath.dev_registration' => true]);
    }

    protected function validRegistration(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'María José',
            'last_name' => 'Dela Cruz',
            'email' => 'maria.santos+demo@example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ], $overrides);
    }

    /** Keys of the public account representation (contracts/auth-api.md, data-model.md AccountRepresentation). */
    protected function accountKeys(): array
    {
        return ['id', 'email', 'email_verified_at', 'status', 'profile'];
    }
}
