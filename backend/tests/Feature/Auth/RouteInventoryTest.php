<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureRememberedLoginIsCurrent;
use App\Http\Middleware\PreventResponseCaching;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

/**
 * TR-012, FR-062, FR-079, SC-013: the only API and Sanctum routes are the five approved ones, and the
 * effective middleware order matches the plan (no-store outermost, remembered-login check before auth).
 */
class RouteInventoryTest extends TestCase
{
    public function test_only_the_approved_api_and_sanctum_routes_exist(): void
    {
        $routes = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route) => str_starts_with($route->uri(), 'api/') || str_starts_with($route->uri(), 'sanctum/'))
            ->map(fn (Route $route) => implode('|', array_diff($route->methods(), ['HEAD'])).' '.$route->uri())
            ->values()
            ->all();

        $this->assertEqualsCanonicalizing([
            'GET sanctum/csrf-cookie',
            'GET api/v1/auth/me',
            'POST api/v1/auth/login',
            'POST api/v1/auth/logout',
            'POST api/v1/auth/register',
            // Increment 3 (contracts/profile-api.md).
            'GET api/v1/profile',
            'PATCH api/v1/profile',
            // Feature 002 (specs/002-coach-onboarding/contracts/coach-api.md §10), grown with each Coach route.
            ...self::COACH_ROUTES,
            // Feature 003 (specs/003-email-verification/contracts/verification-api.md, sections 1 and 2).
            ...array_keys(self::VERIFICATION_ROUTES),
        ], $routes);
    }

    /** Feature 003: the two email-verification routes and their named per-user throttles (contracts section 5). */
    private const VERIFICATION_ROUTES = [
        'POST api/v1/auth/email-verification' => 'email-verification-send',
        'POST api/v1/auth/email-verification/confirm' => 'email-verification-confirm',
    ];

    /**
     * Feature 003 (contracts section 0): both verification routes run the Feature 001 profile chain (no-store
     * outermost, the remembered-login check before authentication, the active-account check) with their own named
     * throttle.
     */
    public function test_verification_routes_run_the_profile_chain_with_their_named_throttle(): void
    {
        $chain = fn (string $method, string $uri) => array_values(array_map(
            fn ($m) => is_string($m) ? $m : get_class($m),
            RouteFacade::gatherRouteMiddleware(RouteFacade::getRoutes()->match(request()->create('/'.$uri, $method))),
        ));
        $normalize = fn (array $middleware) => array_map(
            fn (string $m) => str_starts_with($m, 'Illuminate\Routing\Middleware\ThrottleRequests:') ? 'throttle' : $m,
            $middleware,
        );
        $profileChain = $chain('GET', 'api/v1/profile');

        foreach (self::VERIFICATION_ROUTES as $entry => $throttle) {
            [$method, $uri] = explode(' ', $entry, 2);
            $verificationChain = $chain($method, $uri);

            $this->assertContains('Illuminate\Routing\Middleware\ThrottleRequests:'.$throttle, $verificationChain, $entry);
            $this->assertSame($normalize($profileChain), $normalize($verificationChain), "{$entry}: chain");
            $this->assertSame(0, array_search(PreventResponseCaching::class, $verificationChain, true), "{$entry}: no-store outermost");
            $this->assertContains(EnsureAccountIsActive::class, $verificationChain, $entry);
            $this->assertContains('Illuminate\Auth\Middleware\Authenticate:sanctum', $verificationChain, $entry);
        }
    }

    /** Feature 002: the 16 Coach routes (contracts §10). Feature 004: the 8 service routes (services-api §1). */
    private const COACH_ROUTES = [
        'GET api/v1/coach',
        // Increment 2 (contracts §2, §3, §5).
        'GET api/v1/coach/onboarding-draft',
        'POST api/v1/coach/onboarding-draft',
        'PATCH api/v1/coach/onboarding-draft',
        'POST api/v1/coach/onboarding-draft/discard',
        'POST api/v1/coach/onboarding-draft/activate',
        'POST api/v1/coach/photos',
        'GET api/v1/coach/photos/{photo}',
        'POST api/v1/coach/photos/{photo}/discard',
        // Increment 3 (contracts §4, §6).
        'GET api/v1/coach/profile',
        'PATCH api/v1/coach/profile',
        'GET api/v1/coach/dashboard',
        // Increment 4 (contracts §7).
        'POST api/v1/coach/participation/pause',
        'POST api/v1/coach/participation/resume',
        'POST api/v1/coach/participation/deactivate',
        'POST api/v1/coach/participation/reactivate',
        // Feature 004.
        'GET api/v1/coach/service-locations',
        'GET api/v1/coach/services',
        'POST api/v1/coach/services',
        'GET api/v1/coach/services/{service}',
        'PATCH api/v1/coach/services/{service}',
        'POST api/v1/coach/services/{service}/publish',
        'POST api/v1/coach/services/{service}/unpublish',
        'POST api/v1/coach/services/{service}/archive',
    ];

    /**
     * Feature 002 (TR-028, TD-9): Laravel's local file serving is off, so no route of any kind starts with
     * "storage/" and no file is reachable through a framework route.
     */
    public function test_no_route_serves_storage_files(): void
    {
        $storageRoutes = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route) => str_starts_with(ltrim($route->uri(), '/'), 'storage'))
            ->map(fn (Route $route) => $route->uri())
            ->values()
            ->all();

        $this->assertSame([], $storageRoutes);
    }

    /**
     * Feature 002 (contracts §0.2): every Coach route runs exactly the effective middleware chain of the Feature 001
     * profile routes, with its own named per-user throttle: no-store outermost, the remembered-login check before
     * session authentication, and authentication before the throttle and the active-account check.
     *
     * The framework's middleware priority places ThrottleRequests before EnsureAccountIsActive on every route
     * (Feature 001 included), so a suspended account over its limit sees 429 before 403. Reported to the developer
     * against contracts §0.3; not changed here, because a priority change would alter Feature 001 behaviour.
     */
    public function test_coach_routes_run_the_feature_001_profile_chain_with_a_named_coach_throttle(): void
    {
        $chain = fn (string $method, string $uri) => array_values(array_map(
            fn ($m) => is_string($m) ? $m : get_class($m),
            RouteFacade::gatherRouteMiddleware(RouteFacade::getRoutes()->match(request()->create('/'.$uri, $method))),
        ));

        $profileChain = $chain('GET', 'api/v1/profile');

        foreach (self::COACH_ROUTES as $entry) {
            [$method, $uri] = explode(' ', $entry, 2);
            $coachChain = $chain($method, $uri);

            $throttles = array_values(array_filter($coachChain, fn (string $m) => str_starts_with($m, 'Illuminate\Routing\Middleware\ThrottleRequests:')));
            $this->assertCount(1, $throttles, "{$entry}: exactly one throttle");
            $this->assertMatchesRegularExpression('/^Illuminate\\\\Routing\\\\Middleware\\\\ThrottleRequests:coach-[a-z-]+$/', $throttles[0], $entry);

            $normalize = fn (array $middleware) => array_map(
                fn (string $m) => str_starts_with($m, 'Illuminate\Routing\Middleware\ThrottleRequests:') ? 'throttle' : $m,
                $middleware,
            );
            $this->assertSame($normalize($profileChain), $normalize($coachChain), "{$entry}: chain");

            $this->assertSame(0, array_search(PreventResponseCaching::class, $coachChain, true), "{$entry}: no-store outermost");
            $this->assertContains(EnsureAccountIsActive::class, $coachChain, $entry);
            $this->assertLessThan(
                array_search('Illuminate\Auth\Middleware\Authenticate:sanctum', $coachChain, true),
                array_search(EnsureRememberedLoginIsCurrent::class, $coachChain, true),
                "{$entry}: remember.current before authentication",
            );
        }
    }

    public function test_no_default_user_route_or_token_route_exists(): void
    {
        $this->getJson('/api/user')->assertNotFound();
        $this->postJson('/api/v1/auth/token')->assertNotFound();
    }

    public function test_protected_routes_run_the_remembered_login_check_before_authentication(): void
    {
        foreach ([
            ['api/v1/auth/me', 'GET'], ['api/v1/auth/logout', 'POST'], ['api/v1/auth/login', 'POST'],
            ['api/v1/auth/register', 'POST'], ['api/v1/profile', 'GET'], ['api/v1/profile', 'PATCH'],
        ] as [$uri, $method]) {
            $route = RouteFacade::getRoutes()->match(request()->create('/'.$uri, $method));
            $middleware = array_map(
                fn ($m) => is_string($m) ? $m : get_class($m),
                RouteFacade::gatherRouteMiddleware($route),
            );

            $noStore = array_search(PreventResponseCaching::class, $middleware, true);
            $remember = array_search(EnsureRememberedLoginIsCurrent::class, $middleware, true);
            $this->assertSame(0, $noStore, "{$uri}: no-store must be outermost");
            $this->assertNotFalse($remember, "{$uri}: remember.current missing");

            foreach ($middleware as $index => $name) {
                if (str_starts_with($name, 'Illuminate\Auth\Middleware\Authenticate')
                    || str_starts_with($name, 'Illuminate\Routing\Middleware\ThrottleRequests')
                    || str_starts_with($name, 'App\Http\Middleware\EnsureGuest')
                    || str_starts_with($name, 'App\Http\Middleware\EnsureAccountIsActive')) {
                    $this->assertGreaterThan($remember, $index, "{$uri}: {$name} must run after remember.current");
                }
            }
        }
    }

    /**
     * Ordinary protected access requires an active account; Sign Out requires only an authenticated session,
     * so a restricted account can always end its own authentication (FR-060, FR-061).
     */
    public function test_only_the_current_account_endpoint_requires_an_active_account(): void
    {
        $gather = fn (string $uri, string $method) => array_map(
            fn ($m) => is_string($m) ? $m : get_class($m),
            RouteFacade::gatherRouteMiddleware(RouteFacade::getRoutes()->match(request()->create('/'.$uri, $method))),
        );

        $this->assertContains(EnsureAccountIsActive::class, $gather('api/v1/auth/me', 'GET'));
        $this->assertNotContains(EnsureAccountIsActive::class, $gather('api/v1/auth/logout', 'POST'));
        $this->assertContains('Illuminate\Auth\Middleware\Authenticate:sanctum', $gather('api/v1/auth/logout', 'POST'));
    }

    /**
     * Increment 3 (FR-084): both profile routes need an authenticated session and an active account.
     */
    public function test_profile_routes_require_authentication_and_an_active_account(): void
    {
        foreach (['GET', 'PATCH'] as $method) {
            $middleware = array_map(
                fn ($m) => is_string($m) ? $m : get_class($m),
                RouteFacade::gatherRouteMiddleware(RouteFacade::getRoutes()->match(request()->create('/api/v1/profile', $method))),
            );

            $this->assertContains('Illuminate\Auth\Middleware\Authenticate:sanctum', $middleware, $method);
            $this->assertContains(EnsureAccountIsActive::class, $middleware, $method);
        }
    }
}
