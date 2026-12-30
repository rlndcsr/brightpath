<?php

namespace App\Providers;

use App\Auth\RememberAwareUserProvider;
use App\Coach\Photos\CoachPhotoDirectory;
use App\CoachServices\Locations\LocationReference;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(CoachPhotoDirectory::class, fn () => CoachPhotoDirectory::forEnvironment());
        $this->app->singleton(LocationReference::class, fn () => LocationReference::forEnvironment());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Eloquent provider that refuses expired Remember Me credentials (OD-1, research R19).
        Auth::provider('remember-aware', fn (Application $app, array $config) => new RememberAwareUserProvider(
            $app['hash'],
            $config['model'],
        ));

        $this->configureRateLimiting();
    }

    /**
     * Rate limits for the authentication endpoints (FR-067, research R21). The per-(email, IP) failure
     * limit for Sign In lives in LoginController, because it needs the validated, normalized email.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('csrf', fn (Request $request) => Limit::perMinute(60)->by('csrf|'.$request->ip()));

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(30)
            ->by('login|'.$request->ip())
            ->response(fn (Request $request, array $headers) => response()->json(
                ['message' => 'Too many sign-in attempts. Try again in '.$headers['Retry-After'].' seconds.'],
                429,
                $headers,
            )));

        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5)->by('register|'.$request->ip()));

        RateLimiter::for('auth-me', fn (Request $request) => Limit::perMinute(120)
            ->by('auth-me|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('logout', fn (Request $request) => Limit::perMinute(10)
            ->by('logout|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Personal profile (Increment 3, FR-084): per signed-in user.
        RateLimiter::for('profile-read', fn (Request $request) => Limit::perMinute(120)
            ->by('profile-read|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('profile-update', fn (Request $request) => Limit::perMinute(20)
            ->by('profile-update|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Coach workspace (Feature 002; contracts §0.5, TD-6): per signed-in user, so the limit holds across sessions
        // and devices. Every Coach route authenticates before throttling; the IP fallback is never the normal path.
        $perUser = fn (string $name, Request $request) => $name.'|'.($request->user()?->getAuthIdentifier() ?? $request->ip());

        foreach (['coach-read' => 120, 'coach-photo-read' => 120, 'coach-write' => 30, 'coach-activate' => 10, 'coach-lifecycle' => 10,
            'coach-service-read' => 120, 'coach-service-write' => 30] as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)->by($perUser($name, $request)));
        }

        RateLimiter::for('coach-photo-upload', fn (Request $request) => [
            Limit::perMinute(10)->by($perUser('coach-photo-upload', $request)),
            Limit::perDay(50)->by($perUser('coach-photo-upload-day', $request)),
        ]);

        // Email verification (Feature 003; contracts §5, research R8, FR-017): per signed-in user only, so no other
        // account can consume an account's allowance. The authoritative delivery cooldown and hourly limit are
        // database-backed under the account lock (App\EmailVerification\VerificationLimits); these are outer shields.
        RateLimiter::for('email-verification-send', fn (Request $request) => Limit::perMinute(10)
            ->by($perUser('email-verification-send', $request)));

        RateLimiter::for('email-verification-confirm', fn (Request $request) => Limit::perMinute(30)
            ->by($perUser('email-verification-confirm', $request))
            ->response(fn (Request $request, array $headers) => self::tooManyVerificationAttempts((int) $headers['Retry-After'], $headers)));

        // Failed confirmations (every generic "invalid" and every "expired"): 10 per 15 minutes per user. Not a route
        // throttle: ConfirmEmailVerificationController checks and counts it, because only failed outcomes count.
        RateLimiter::for(self::VERIFICATION_CONFIRM_FAILURES, fn (Request $request) => Limit::perMinutes(15, 10)
            ->by($perUser(self::VERIFICATION_CONFIRM_FAILURES, $request)));
    }

    /** Named limiter of failed verification confirmations (contracts §5). */
    public const VERIFICATION_CONFIRM_FAILURES = 'email-verification-confirm-failed';

    /**
     * The confirmation 429 body (contracts §2), shared by the route throttle and the failed-attempt limiter.
     *
     * @param  array<string, mixed>  $headers
     */
    public static function tooManyVerificationAttempts(int $retryAfter, array $headers = []): JsonResponse
    {
        $retryAfter = max(1, $retryAfter);

        return response()->json([
            'message' => 'Too many verification attempts. Try again in '.$retryAfter.' seconds.',
            'code' => 'too_many_attempts',
            'retry_after' => $retryAfter,
        ], 429, array_merge($headers, ['Retry-After' => (string) $retryAfter]));
    }
}
