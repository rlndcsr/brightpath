<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachState;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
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
