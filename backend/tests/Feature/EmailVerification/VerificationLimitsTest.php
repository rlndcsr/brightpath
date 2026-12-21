<?php

namespace Tests\Feature\EmailVerification;

use App\EmailVerification\VerificationLimits;
use App\EmailVerification\VerificationOutcome;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/**
 * Delivery limits (T007; research R8; FR-015, FR-016, FR-018, FR-025; TR-005 non-concurrent part): a 60 s cooldown and
 * at most 5 counted requests per rolling 3600 s per account, every status counted, cooldown checked first.
 */
class VerificationLimitsTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->now = CarbonImmutable::parse('2026-12-22 10:00:00.000000');
    }

    public function test_no_rows_is_allowed(): void
    {
        $this->assertNull(VerificationLimits::evaluate([], $this->now));
    }

    public function test_cooldown_refused_at_59_seconds_and_accepted_at_60(): void
    {
        $refusal = VerificationLimits::evaluate([$this->now->subSeconds(59)], $this->now);
        $this->assertInstanceOf(VerificationOutcome::class, $refusal);
        $this->assertSame(VerificationOutcome::RATE_LIMITED, $refusal->status);
        $this->assertSame(VerificationOutcome::COOLDOWN, $refusal->reason);
        $this->assertSame(1, $refusal->retryAfter);

        $this->assertNull(VerificationLimits::evaluate([$this->now->subSeconds(60)], $this->now));
    }

    public function test_cooldown_retry_after_is_rounded_up_and_at_least_one(): void
    {
        $this->assertSame(30, VerificationLimits::evaluate([$this->now->subMilliseconds(30_400)], $this->now)->retryAfter);
        $this->assertSame(1, VerificationLimits::evaluate([$this->now->subMilliseconds(59_999)], $this->now)->retryAfter);
        $this->assertSame(60, VerificationLimits::evaluate([$this->now], $this->now)->retryAfter);
    }

    public function test_the_sixth_request_in_a_rolling_hour_is_refused(): void
    {
        $times = [
            $this->now->subSeconds(3000), $this->now->subSeconds(2000), $this->now->subSeconds(1500),
            $this->now->subSeconds(1000), $this->now->subSeconds(500),
        ];

        $refusal = VerificationLimits::evaluate($times, $this->now);

        $this->assertSame(VerificationOutcome::HOURLY_LIMIT, $refusal->reason);
        // The oldest in the window (3000 s ago) leaves it in 600 s.
        $this->assertSame(600, $refusal->retryAfter);
    }

    public function test_four_requests_in_the_hour_allow_a_fifth(): void
    {
        $times = [$this->now->subSeconds(3000), $this->now->subSeconds(2000), $this->now->subSeconds(1000), $this->now->subSeconds(500)];

        $this->assertNull(VerificationLimits::evaluate($times, $this->now));
    }

    public function test_a_request_exactly_one_hour_old_is_outside_the_window(): void
    {
        $times = [
            $this->now->subSeconds(3600), $this->now->subSeconds(2000), $this->now->subSeconds(1500),
            $this->now->subSeconds(1000), $this->now->subSeconds(500),
        ];

        $this->assertNull(VerificationLimits::evaluate($times, $this->now));
    }

    public function test_cooldown_is_checked_before_the_hourly_limit(): void
    {
        $times = [
            $this->now->subSeconds(3000), $this->now->subSeconds(2000), $this->now->subSeconds(1500),
            $this->now->subSeconds(1000), $this->now->subSeconds(10),
        ];

        $refusal = VerificationLimits::evaluate($times, $this->now);

        $this->assertSame(VerificationOutcome::COOLDOWN, $refusal->reason);
        $this->assertSame(50, $refusal->retryAfter);
    }

    public function test_the_hourly_retry_after_follows_the_oldest_request_in_the_window(): void
    {
        $times = array_map(fn (int $s) => $this->now->subSeconds($s), [3599, 3000, 2000, 1000, 100]);

        $this->assertSame(1, VerificationLimits::evaluate($times, $this->now)->retryAfter);
    }

    public function test_every_status_counts_toward_the_account_limits(): void
    {
        $this->travelTo($this->now);
        $user = User::factory()->create();
        $other = User::factory()->create();
        foreach ([['pending', 3000], ['sent', 2500], ['failed', 2000], ['sent', 1500]] as [$status, $ago]) {
            $this->insertRow($user, $status, $this->now->subSeconds($ago), $status === 'sent' && $ago === 2500);
        }
        $this->insertRow($user, 'failed', $this->now->subSeconds(1000));
        // Another account's rows never count.
        $this->insertRow($other, 'pending', $this->now->subSeconds(5));

        $refusal = DB::transaction(fn () => VerificationLimits::forAccount($user->id, now()->toImmutable()));
        $this->assertSame(VerificationOutcome::HOURLY_LIMIT, $refusal?->reason);

        $this->assertNull(DB::transaction(fn () => VerificationLimits::forAccount(
            User::factory()->create()->id, now()->toImmutable())));
    }

    public function test_another_accounts_recent_request_never_triggers_a_cooldown(): void
    {
        $this->travelTo($this->now);
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->insertRow($other, 'sent', $this->now->subSeconds(1));

        $this->assertNull(DB::transaction(fn () => VerificationLimits::forAccount($user->id, now()->toImmutable())));
    }

    public function test_reading_the_account_limits_outside_a_transaction_is_refused(): void
    {
        // RefreshDatabase wraps the test in a transaction; leave it to prove the guard.
        $level = DB::transactionLevel();
        for ($i = 0; $i < $level; $i++) {
            DB::rollBack();
        }

        try {
            $this->expectException(LogicException::class);
            VerificationLimits::forAccount(1, now()->toImmutable());
        } finally {
            for ($i = 0; $i < $level; $i++) {
                DB::beginTransaction();
            }
        }
    }

    private function insertRow(User $user, string $status, CarbonImmutable $requestedAt, bool $consumed = false): void
    {
        DB::table('email_verifications')->insert([
            'user_id' => $user->id, 'email_hash' => str_repeat('e', 64), 'token_hash' => null, 'status' => $status,
            'requested_at' => $requestedAt, 'expires_at' => $requestedAt->addHour(),
            'consumed_at' => $consumed ? $requestedAt->addMinute() : null,
        ]);
    }
}
