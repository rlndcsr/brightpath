<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachState;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Support\CoachImageFixtures;
use Tests\TestCase;

/**
 * Per-user Coach rate limits (contracts §0.5, TD-6; TR-030). A limit follows the account across sessions and
 * devices, and one account's use never limits another. Grown by every later Coach endpoint.
 */
class CoachRateLimitTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    /**
     * @return list<Limit>
     */
    private function limits(string $name, User $user): array
    {
        $request = Request::create('/api/v1/coach');
        $request->setUserResolver(fn () => $user);

        $limits = RateLimiter::limiter($name)($request);

        return is_array($limits) ? $limits : [$limits];
    }

    public function test_the_six_coach_limiters_are_defined_per_user(): void
    {
        $ana = $this->makeCoachAccount();
        $ben = $this->makeCoachAccount();

        $expected = [
            'coach-read' => [[120, 60]],
            'coach-photo-read' => [[120, 60]],
            'coach-write' => [[30, 60]],
            'coach-activate' => [[10, 60]],
            'coach-lifecycle' => [[10, 60]],
            'coach-photo-upload' => [[10, 60], [50, 86400]],
        ];

        foreach ($expected as $name => $shape) {
            $anaLimits = $this->limits($name, $ana);
            $benLimits = $this->limits($name, $ben);

            $this->assertSame($shape, array_map(fn (Limit $limit) => [$limit->maxAttempts, $limit->decaySeconds], $anaLimits), $name);

            $keys = array_map(fn (Limit $limit) => $limit->key, $anaLimits);
            $this->assertSame(count($keys), count(array_unique($keys)), "{$name}: each window has its own key.");

            foreach ($anaLimits as $i => $limit) {
                $this->assertStringContainsString((string) $ana->id, $limit->key, $name);
                $this->assertNotSame($limit->key, $benLimits[$i]->key, "{$name}: per user.");
            }
        }
    }

    public function test_the_121st_status_read_in_a_minute_is_limited_across_sessions(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $first = $this->jar;

        $this->jar = [];
        $this->signIn($user->email)->assertOk();
        $second = $this->jar;

        for ($i = 0; $i < 120; $i++) {
            $this->jar = $i % 2 === 0 ? $first : $second;
            $this->api('GET', '/api/v1/coach')->assertOk();
        }

        foreach ([$first, $second] as $jar) {
            $this->jar = $jar;
            $response = $this->api('GET', '/api/v1/coach')->assertTooManyRequests()->assertHeader('Retry-After');
            $this->assertMatchesRegularExpression('/^Too many requests\. Try again in \d+ seconds\.$/', $response->json('message'));
            $this->assertSame(['message'], array_keys($response->json()));
        }
    }

    /**
     * Each Coach route and its named per-user limiter (contracts §0.5), grown with every Coach route.
     */
    private const ROUTE_LIMITERS = [
        'GET api/v1/coach' => 'coach-read',
        'GET api/v1/coach/onboarding-draft' => 'coach-read',
        'POST api/v1/coach/onboarding-draft' => 'coach-write',
        'PATCH api/v1/coach/onboarding-draft' => 'coach-write',
        'POST api/v1/coach/onboarding-draft/discard' => 'coach-write',
        'POST api/v1/coach/onboarding-draft/activate' => 'coach-activate',
        'POST api/v1/coach/photos' => 'coach-photo-upload',
        'GET api/v1/coach/photos/01JF8Y3K2M7Q9T4V6W8X0Z1A2B' => 'coach-photo-read',
        'POST api/v1/coach/photos/01JF8Y3K2M7Q9T4V6W8X0Z1A2B/discard' => 'coach-write',
        'GET api/v1/coach/profile' => 'coach-read',
        'PATCH api/v1/coach/profile' => 'coach-write',
        'GET api/v1/coach/dashboard' => 'coach-read',
        'POST api/v1/coach/participation/pause' => 'coach-lifecycle',
        'POST api/v1/coach/participation/resume' => 'coach-lifecycle',
        'POST api/v1/coach/participation/deactivate' => 'coach-lifecycle',
        'POST api/v1/coach/participation/reactivate' => 'coach-lifecycle',
        'GET api/v1/coach/service-locations' => 'coach-service-read',
        'GET api/v1/coach/services' => 'coach-service-read',
        'POST api/v1/coach/services' => 'coach-service-write',
        'GET api/v1/coach/services/01JF8Y3K2M7Q9T4V6W8X0Z1A2B' => 'coach-service-read',
        'PATCH api/v1/coach/services/01JF8Y3K2M7Q9T4V6W8X0Z1A2B' => 'coach-service-write',
        'POST api/v1/coach/services/01JF8Y3K2M7Q9T4V6W8X0Z1A2B/publish' => 'coach-service-write',
        'POST api/v1/coach/services/01JF8Y3K2M7Q9T4V6W8X0Z1A2B/unpublish' => 'coach-service-write',
        'POST api/v1/coach/services/01JF8Y3K2M7Q9T4V6W8X0Z1A2B/archive' => 'coach-service-write',
    ];

    public function test_the_11th_upload_in_a_minute_and_the_51st_in_a_day_are_limited(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $gif = CoachImageFixtures::gif();

        // Every upload attempt counts, including rejected ones (cheap 422s here).
        for ($i = 0; $i < 10; $i++) {
            $this->uploadPhoto($gif)->assertUnprocessable();
        }
        $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertSame(0, CoachPhoto::query()->where('user_id', $user->id)->count());

        // Four more minutes of ten: 50 in the day.
        for ($minute = 1; $minute <= 4; $minute++) {
            $this->travel(61)->seconds();
            for ($i = 0; $i < 10; $i++) {
                $this->uploadPhoto($gif)->assertUnprocessable();
            }
        }

        $this->travel(61)->seconds();
        $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertTooManyRequests();

        // Other limits and other accounts are unaffected.
        $this->api('PATCH', '/api/v1/coach/onboarding-draft', $this->draftTokens($user, ['step' => 1]))->assertOk();
        $this->jar = [];
        $this->signedInCoach(CoachState::Draft);
        $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertCreated();
    }

    public function test_each_coach_route_uses_its_named_limiter(): void
    {
        foreach (self::ROUTE_LIMITERS as $entry => $limiter) {
            [$method, $uri] = explode(' ', $entry, 2);
            $route = RouteFacade::getRoutes()->match(Request::create('/'.$uri, $method));

            $throttles = array_values(array_filter(
                RouteFacade::gatherRouteMiddleware($route),
                fn ($m) => is_string($m) && str_starts_with($m, 'Illuminate\Routing\Middleware\ThrottleRequests'),
            ));

            $this->assertSame(['Illuminate\Routing\Middleware\ThrottleRequests:'.$limiter], $throttles, $entry);
        }
    }

    public function test_the_11th_lifecycle_request_in_a_minute_is_limited_across_the_four_routes(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $base = '/api/v1/coach/participation/';

        // Every attempt counts, refused ones included: one commit, then refused requests across the routes.
        $this->api('POST', $base.'pause', ['status_revision' => 1])->assertOk();
        for ($i = 1; $i < 10; $i++) {
            match ($i % 3) {
                0 => $this->api('POST', $base.'pause', ['status_revision' => 1])->assertConflict(),
                1 => $this->api('POST', $base.'reactivate', ['status_revision' => 2])->assertConflict(),
                2 => $this->api('POST', $base.'deactivate', ['user_id' => 1])->assertUnprocessable(),
            };
        }

        $before = CoachProfile::query()->where('user_id', $user->id)->first()->getAttributes();
        $this->api('POST', $base.'reactivate', ['status_revision' => 2])->assertTooManyRequests()->assertHeader('Retry-After');
        $this->api('POST', $base.'resume', ['status_revision' => 2])->assertTooManyRequests();
        $this->assertSame($before, CoachProfile::query()->where('user_id', $user->id)->first()->getAttributes());

        // Reads and writes have their own budgets; another account is unaffected.
        $this->api('GET', '/api/v1/coach')->assertOk();
        $this->jar = [];
        $other = $this->signedInCoach(CoachState::Active);
        $this->api('POST', $base.'pause', ['status_revision' => 1])->assertOk();
        $this->assertNotSame($user->id, $other->id);
    }

    public function test_the_31st_draft_write_in_a_minute_is_limited_across_write_routes(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);

        // Writes share one budget: PATCH saves and refused POSTs alike count.
        for ($i = 0; $i < 30; $i++) {
            $i % 2 === 0
                ? $this->api('PATCH', '/api/v1/coach/onboarding-draft', $this->draftTokens($user, ['step' => 1]))->assertOk()
                : $this->api('POST', '/api/v1/coach/onboarding-draft', [])->assertConflict();
        }

        $before = CoachOnboardingDraft::query()->where('user_id', $user->id)->first()->getAttributes();
        $this->api('PATCH', '/api/v1/coach/onboarding-draft', $this->draftTokens($user, ['step' => 1, 'fields' => ['headline' => 'Limited']]))
            ->assertTooManyRequests()->assertHeader('Retry-After');
        $this->api('POST', '/api/v1/coach/onboarding-draft/discard', $this->draftTokens($user))->assertTooManyRequests();
        $this->assertSame($before, CoachOnboardingDraft::query()->where('user_id', $user->id)->first()->getAttributes());

        // Reads have their own budget.
        $this->api('GET', '/api/v1/coach/onboarding-draft')->assertOk();

        // Another account is unaffected.
        $this->jar = [];
        $this->signedInCoach(CoachState::None);
        $this->api('POST', '/api/v1/coach/onboarding-draft', [])->assertCreated();
    }

    public function test_the_31st_profile_write_in_a_minute_is_limited_and_reads_have_their_own_budget(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        for ($i = 1; $i <= 30; $i++) {
            $this->api('PATCH', '/api/v1/coach/profile', ['revision' => $i, 'fields' => ['headline' => "Headline number {$i}"]])->assertOk();
        }

        $before = CoachProfile::query()->where('user_id', $user->id)->first()->getAttributes();
        $this->api('PATCH', '/api/v1/coach/profile', ['revision' => 31, 'fields' => ['headline' => 'Limited headline']])
            ->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertSame($before, CoachProfile::query()->where('user_id', $user->id)->first()->getAttributes());

        // Profile and dashboard reads share the read budget, not the write budget.
        $this->api('GET', '/api/v1/coach/profile')->assertOk();
        $this->api('GET', '/api/v1/coach/dashboard')->assertOk();
    }

    public function test_the_121st_dashboard_or_profile_read_in_a_minute_is_limited(): void
    {
        $this->signedInCoach(CoachState::Active);

        for ($i = 0; $i < 120; $i++) {
            $this->api('GET', $i % 2 === 0 ? '/api/v1/coach/dashboard' : '/api/v1/coach/profile')->assertOk();
        }

        $this->api('GET', '/api/v1/coach/dashboard')->assertTooManyRequests()->assertHeader('Retry-After');
        $this->api('GET', '/api/v1/coach/profile')->assertTooManyRequests();
    }

    public function test_one_accounts_limit_never_limits_another(): void
    {
        $this->signedInCoach(CoachState::Active);
        for ($i = 0; $i < 121; $i++) {
            $this->api('GET', '/api/v1/coach');
        }
        $this->api('GET', '/api/v1/coach')->assertTooManyRequests();

        $this->jar = [];
        $this->signedInCoach(CoachState::None);
        $this->api('GET', '/api/v1/coach')->assertOk();
    }
}
