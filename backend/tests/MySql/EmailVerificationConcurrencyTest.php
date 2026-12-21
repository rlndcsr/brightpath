<?php

namespace Tests\MySql;

use App\EmailVerification\ConfirmEmailVerification;
use App\EmailVerification\IssueEmailVerification;
use App\EmailVerification\PendingVerification;
use App\EmailVerification\VerificationOutcome;
use App\EmailVerification\VerificationToken;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\MySql\Support\ConcurrencyAssertions;
use Tests\MySql\Support\WorkerHarness;

/**
 * Email verification worker scenarios (Feature 003 T020; quickstart V7, V10, V19, V21, V22; research R5, R6;
 * data-model §2 invariants; FR-022, FR-044, FR-045, TC-2, TC-5, TR-002, TR-005).
 *
 * Quickstart V22 also covers an email change during delivery (test-only change-email worker action).
 *
 * Every scenario runs independent worker processes (verification-worker.php) behind a holder that keeps the account
 * lock until MySQL reports every contender waiting on it (ConcurrencyAssertions::contend()). Fixtures are fictional
 * accounts on a reserved domain; verification rows are inserted directly, with fixture tokens generated here.
 *
 * Time: workers use the real clock, the same machine clock as this process. Pending fixtures are requested a little in
 * the future (PENDING_LEAD_SECONDS) so that worker start-up time never eats into the 120 s finalization deadline;
 * the deadline scenario uses a row that is already past it.
 */
class EmailVerificationConcurrencyTest extends MySqlTestCase
{
    use ConcurrencyAssertions;

    private const PENDING_LEAD_SECONDS = 30;

    protected function setUp(): void
    {
        parent::setUp();

        WorkerHarness::useWorkerScript('verification-worker.php');
    }

    protected function tearDown(): void
    {
        WorkerHarness::resetWorkerScript();

        parent::tearDown();
    }

    // ─── Issuance ─────────────────────────────────────────────────────────────

    public function test_concurrent_sends_produce_one_email_and_one_row(): void
    {
        $user = $this->account();

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id],
            array_fill(0, 5, ['action' => 'issue', 'params' => ['user_id' => $user->id]]),
        );

        $statuses = $this->statuses($run);
        $this->assertSame(1, $statuses[VerificationOutcome::SENT] ?? 0, 'Exactly one request is sent.');
        $this->assertSame(4, $statuses[VerificationOutcome::RATE_LIMITED] ?? 0, 'The others hit the cooldown.');
        foreach ($run['contenders'] as $c) {
            if ($c['data']['status'] === VerificationOutcome::RATE_LIMITED) {
                $this->assertGreaterThanOrEqual(1, $c['data']['retry_after']);
            }
        }
        $this->assertSame(1, DB::table('email_verifications')->where('user_id', $user->id)->count(), 'Exactly one row.');
        $this->assertSame(1, array_sum(array_column(array_column($run['contenders'], 'data'), 'messages')),
            'Exactly one message across all workers.');
        $this->assertSame('sent', DB::table('email_verifications')->where('user_id', $user->id)->value('status'));
    }

    public function test_hourly_limit_holds_under_concurrency(): void
    {
        $user = $this->account();
        foreach ([3000, 2400, 1800, 1200] as $ago) {
            $this->insertRow($user, 'failed', requestedAgo: $ago);
        }

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id],
            array_fill(0, 3, ['action' => 'issue', 'params' => ['user_id' => $user->id]]),
        );

        $statuses = $this->statuses($run);
        $this->assertSame(1, $statuses[VerificationOutcome::SENT] ?? 0, 'Exactly one request is sent.');
        $this->assertSame(2, $statuses[VerificationOutcome::RATE_LIMITED] ?? 0);
        $this->assertSame(5, DB::table('email_verifications')->where('user_id', $user->id)->count(), 'Four plus one.');

        $next = $this->app->make(IssueEmailVerification::class)->reserve(User::query()->findOrFail($user->id));
        $this->assertInstanceOf(VerificationOutcome::class, $next, 'A further request is refused.');
        $this->assertSame(VerificationOutcome::RATE_LIMITED, $next->status);
        $this->assertContains($next->reason, [VerificationOutcome::COOLDOWN, VerificationOutcome::HOURLY_LIMIT]);
        $this->assertSame(5, DB::table('email_verifications')->where('user_id', $user->id)->count());
    }

    // ─── Finalization order and duplicates ────────────────────────────────────

    public function test_out_of_order_successful_finalization_never_leaves_an_older_link_current(): void
    {
        $user = $this->account();
        [$a] = $this->insertRow($user, 'pending', requestedAgo: -self::PENDING_LEAD_SECONDS);
        [$b] = $this->insertRow($user, 'pending', requestedAgo: -self::PENDING_LEAD_SECONDS);
        $this->assertLessThan($b, $a);

        $this->contend(['lock' => 'account', 'id' => $user->id], [
            ['action' => 'finalize', 'params' => ['user_id' => $user->id, 'verification_id' => $a, 'accepted' => true]],
            ['action' => 'finalize', 'params' => ['user_id' => $user->id, 'verification_id' => $b, 'accepted' => true]],
        ]);

        $statusA = $this->statusOf($a);
        $statusB = $this->statusOf($b);
        $this->assertSame('sent', $statusB, 'The later reservation is sent.');
        $this->assertFalse($statusA === 'sent' && $statusB === 'failed', 'Never the older link sent and the newer failed.');
        $this->assertContains($statusA, ['sent', 'failed']);
        $this->assertSame($b, $this->currentLinkId($user), 'The current link is the higher reservation id.');
    }

    public function test_older_reservation_finalized_after_a_newer_one_is_failed(): void
    {
        $user = $this->account();
        [$a] = $this->insertRow($user, 'pending', requestedAgo: -self::PENDING_LEAD_SECONDS);
        [$b] = $this->insertRow($user, 'pending', requestedAgo: -self::PENDING_LEAD_SECONDS);

        $this->contend([
            'lock' => 'account', 'id' => $user->id,
            'then' => [['action' => 'finalize', 'params' => ['user_id' => $user->id, 'verification_id' => $b, 'accepted' => true]]],
        ], [
            ['action' => 'finalize', 'params' => ['user_id' => $user->id, 'verification_id' => $a, 'accepted' => true]],
        ]);

        $this->assertSame('sent', $this->statusOf($b));
        $this->assertSame('failed', $this->statusOf($a), 'The older reservation finalized later is failed.');
        $this->assertNull(DB::table('email_verifications')->where('id', $a)->value('token_hash'));
        $this->assertSame($b, $this->currentLinkId($user));
    }

    public function test_duplicate_finalization_sends_once(): void
    {
        $user = $this->account();
        [$id, , $hash] = $this->insertRow($user, 'pending', requestedAgo: -self::PENDING_LEAD_SECONDS);

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id],
            array_fill(0, 3, ['action' => 'finalize', 'params' => ['user_id' => $user->id, 'verification_id' => $id, 'accepted' => true]]),
        );

        $this->assertSame([VerificationOutcome::SENT => 3], $this->statuses($run), 'Every duplicate reports sent.');
        $row = DB::table('email_verifications')->where('id', $id)->first();
        $this->assertSame('sent', $row->status);
        $this->assertNotNull($row->sent_at, 'sent_at is set once.');
        $this->assertSame($hash, $row->token_hash, 'The token hash is kept.');
        $this->assertSame(1, DB::table('email_verifications')->where('user_id', $user->id)->count());
    }

    public function test_failed_newer_outcome_keeps_the_earlier_link(): void
    {
        $user = $this->account();
        [$a, $tokenA] = $this->insertRow($user, 'sent', requestedAgo: 200);
        [$b] = $this->insertRow($user, 'pending', requestedAgo: -self::PENDING_LEAD_SECONDS);

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], [
            ['action' => 'finalize', 'params' => ['user_id' => $user->id, 'verification_id' => $b, 'accepted' => false]],
            ['action' => 'confirm', 'params' => ['user_id' => $user->id, 'token' => $tokenA]],
        ]);

        $this->assertSame(VerificationOutcome::VERIFIED, $run['contenders'][1]['data']['status'], 'The earlier link still works.');
        $rowA = DB::table('email_verifications')->where('id', $a)->first();
        $this->assertNotNull($rowA->consumed_at);
        $this->assertNull($rowA->token_hash);
        $rowB = DB::table('email_verifications')->where('id', $b)->first();
        $this->assertSame('failed', $rowB->status);
        $this->assertNull($rowB->token_hash);
        $this->assertNull($rowB->sent_at);
        $this->assertSame($rowA->consumed_at, $this->verifiedAt($user), 'The account is verified once, by A.');
    }

    // ─── Confirmation races ───────────────────────────────────────────────────

    public function test_confirmation_racing_a_pending_resend_ends_in_a_consistent_state(): void
    {
        $user = $this->account();
        [$a, $tokenA] = $this->insertRow($user, 'sent', requestedAgo: 200);
        [$b] = $this->insertRow($user, 'pending', requestedAgo: -self::PENDING_LEAD_SECONDS);

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], [
            ['action' => 'confirm', 'params' => ['user_id' => $user->id, 'token' => $tokenA]],
            ['action' => 'finalize', 'params' => ['user_id' => $user->id, 'verification_id' => $b, 'accepted' => true]],
        ]);

        $confirm = $run['contenders'][0]['data']['status'];
        $rowA = DB::table('email_verifications')->where('id', $a)->first();
        $rowB = DB::table('email_verifications')->where('id', $b)->first();
        $verifiedAt = $this->verifiedAt($user);

        $confirmFirst = $confirm === VerificationOutcome::VERIFIED
            && $rowA->consumed_at !== null && $verifiedAt === $rowA->consumed_at
            && $rowB->status === 'failed' && $rowB->token_hash === null;
        $resendFirst = $confirm === VerificationOutcome::INVALID
            && $rowA->consumed_at === null && $verifiedAt === null
            && $rowB->status === 'sent' && $rowB->token_hash !== null;

        $this->assertTrue($confirmFirst xor $resendFirst,
            'Exactly one consistent end state: '.json_encode(['confirm' => $confirm, 'a' => $rowA->consumed_at !== null,
                'b' => $rowB->status, 'verified' => $verifiedAt !== null]));
    }

    public function test_concurrent_duplicate_confirmations_verify_once(): void
    {
        $user = $this->account();
        [$a, $token] = $this->insertRow($user, 'sent', requestedAgo: 200);

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id],
            array_fill(0, 5, ['action' => 'confirm', 'params' => ['user_id' => $user->id, 'token' => $token]]),
        );

        $this->assertEquals(
            [VerificationOutcome::VERIFIED => 1, VerificationOutcome::ALREADY_VERIFIED => 4],
            $this->statuses($run),
        );
        $row = DB::table('email_verifications')->where('id', $a)->first();
        $this->assertNotNull($row->consumed_at);
        $this->assertSame($row->consumed_at, $this->verifiedAt($user), 'email_verified_at is set once, with the consumption.');
        $this->assertSame(1, DB::table('email_verifications')->whereNotNull('consumed_at')->count());
    }

    public function test_pending_resend_finalized_after_verification_is_failed_and_changes_nothing(): void
    {
        $user = $this->account();
        [$a, $token] = $this->insertRow($user, 'sent', requestedAgo: 200);
        [$b] = $this->insertRow($user, 'pending', requestedAgo: -self::PENDING_LEAD_SECONDS);

        $run = $this->contend([
            'lock' => 'account', 'id' => $user->id,
            'then' => [['action' => 'confirm', 'params' => ['user_id' => $user->id, 'token' => $token]]],
        ], [
            ['action' => 'finalize', 'params' => ['user_id' => $user->id, 'verification_id' => $b, 'accepted' => true]],
        ]);

        $this->assertSame(VerificationOutcome::ALREADY_VERIFIED, $run['contenders'][0]['data']['status']);
        $rowB = DB::table('email_verifications')->where('id', $b)->first();
        $this->assertSame('failed', $rowB->status);
        $this->assertNull($rowB->sent_at, 'The late resend is never sent.');
        $this->assertNull($rowB->token_hash);
        $rowA = DB::table('email_verifications')->where('id', $a)->first();
        $this->assertNotNull($rowA->consumed_at);
        $this->assertSame($rowA->consumed_at, $this->verifiedAt($user), 'Verification is untouched by the late finalization.');
    }

    public function test_deactivation_during_delivery_fails_the_reservation(): void
    {
        $user = $this->account();
        [$b] = $this->insertRow($user, 'pending', requestedAgo: -self::PENDING_LEAD_SECONDS);

        $run = $this->contend([
            'lock' => 'account', 'id' => $user->id,
            'then' => [['action' => 'suspend-account', 'params' => ['user_id' => $user->id]]],
        ], [
            ['action' => 'finalize', 'params' => ['user_id' => $user->id, 'verification_id' => $b, 'accepted' => true]],
        ]);

        $this->assertSame(VerificationOutcome::INACTIVE, $run['contenders'][0]['data']['status']);
        $row = DB::table('email_verifications')->where('id', $b)->first();
        $this->assertSame('failed', $row->status);
        $this->assertNull($row->token_hash);
        $this->assertNull($row->sent_at);
    }

    /**
     * Quickstart V22, TC-5 condition 5: the stored email changes while request B is in delivery. Feature 003 has no
     * email change path, so the holder makes the change through the test-only worker action under the account lock.
     */
    public function test_email_change_during_delivery_fails_the_reservation_and_invalidates_the_old_address_link(): void
    {
        $user = $this->account();
        $original = (string) $user->email;
        // An earlier link A for the original address, still valid before the change.
        [$a, $tokenA] = $this->insertRow($user, 'sent', requestedAgo: 200);

        // 1. B is reserved through the real reservation path, bound to the original address.
        $pending = $this->app->make(IssueEmailVerification::class)->reserve(User::query()->findOrFail($user->id));
        $this->assertInstanceOf(PendingVerification::class, $pending, 'B is reserved.');
        $b = $pending->verificationId;
        $rowB = DB::table('email_verifications')->where('id', $b)->first();
        $this->assertSame('pending', $rowB->status);
        $this->assertSame(VerificationToken::emailHash($original), $rowB->email_hash, 'B is bound to the original address.');
        $this->assertNotNull($rowB->token_hash);

        // 2 and 3. The holder keeps the account lock until MySQL reports B's finalization waiting on it, then changes
        // the stored email (savepoint on the holder's connection) and commits; only then can B's finalization proceed.
        $changed = 'changed-'.bin2hex(random_bytes(4)).'@example.test';
        $run = $this->contend([
            'lock' => 'account', 'id' => $user->id,
            'then' => [['action' => 'change-email', 'params' => ['user_id' => $user->id, 'email' => $changed]]],
        ], [
            ['action' => 'finalize', 'params' => ['user_id' => $user->id, 'verification_id' => $b, 'accepted' => true]],
        ]);
        $this->assertTrue($run['holder']['data']['then'][0]['data']['ok'] ?? false, 'The email change was applied under the lock.');
        $this->assertSame($changed, DB::table('users')->where('id', $user->id)->value('email'));

        // 4. Every other TC-5 condition still held, so condition 5 (re-read under the account lock) decided the outcome:
        // accepted hand-off, within the 120 s deadline, no newer sent row, account active and unverified.
        $this->assertTrue(now()->lessThanOrEqualTo(Carbon::parse($rowB->requested_at)->addSeconds(IssueEmailVerification::FINALIZE_DEADLINE_SECONDS)),
            'The finalization ran within the deadline.');
        $this->assertSame('active', DB::table('users')->where('id', $user->id)->value('status'));
        $this->assertLessThan($b, $a, 'A is older than B, so no newer sent row existed.');

        // 5 and 7. B never becomes a usable link: failed, token hash cleared, never sent; the finalization answers
        // unconfirmed (TC-5; contracts §1 503 unconfirmed).
        $this->assertSame(VerificationOutcome::UNCONFIRMED, $run['contenders'][0]['data']['status']);
        $rowB = DB::table('email_verifications')->where('id', $b)->first();
        $this->assertSame('failed', $rowB->status);
        $this->assertNull($rowB->token_hash);
        $this->assertNull($rowB->sent_at);
        $this->assertNull($rowB->consumed_at);

        // 6 and 8. The account is not verified, and A, bound to the previous address, is no longer usable: the generic
        // invalid outcome, nothing consumed.
        $this->assertNull($this->verifiedAt($user), 'The account is not marked verified.');
        $outcome = $this->app->make(ConfirmEmailVerification::class)->handle(User::query()->findOrFail($user->id), $tokenA);
        $this->assertSame(VerificationOutcome::INVALID, $outcome->status, 'A link for the previous address is invalid.');
        $this->assertNull(DB::table('email_verifications')->where('id', $a)->value('consumed_at'));
        $this->assertNull($this->verifiedAt($user));
        $this->assertNull($this->currentLinkIdForAddress($user, $changed), 'No usable link exists for the new address.');
    }

    public function test_finalization_after_the_deadline_never_sends(): void
    {
        $user = $this->account();
        [$id] = $this->insertRow($user, 'pending', requestedAgo: IssueEmailVerification::FINALIZE_DEADLINE_SECONDS + 1);

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id],
            array_fill(0, 2, ['action' => 'finalize', 'params' => ['user_id' => $user->id, 'verification_id' => $id, 'accepted' => true]]),
        );

        $this->assertSame([VerificationOutcome::UNCONFIRMED => 2], $this->statuses($run));
        $row = DB::table('email_verifications')->where('id', $id)->first();
        $this->assertSame('failed', $row->status);
        $this->assertNull($row->sent_at);
        $this->assertNull($row->token_hash);
    }

    // ─── Schema (MySQL behavior; no workers) ──────────────────────────────────

    public function test_token_hash_is_unique_and_null_is_repeatable(): void
    {
        $user = $this->account();
        [, , $hash] = $this->insertRow($user, 'sent', requestedAgo: 100);

        try {
            $this->insertRow($user, 'sent', requestedAgo: 90, hash: $hash);
            $this->fail('A duplicate token_hash must be rejected.');
        } catch (UniqueConstraintViolationException $e) {
            $this->assertStringContainsString('token_hash', $e->getMessage());
        }

        foreach ([80, 70, 60] as $ago) {
            $this->insertRow($user, 'failed', requestedAgo: $ago);
        }
        $this->assertSame(3, DB::table('email_verifications')->whereNull('token_hash')->count(), 'NULL token hashes repeat.');
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function account(): User
    {
        return User::factory()->create([
            'email' => 'verify-'.bin2hex(random_bytes(4)).'@example.test',
            'email_verified_at' => null,
            'status' => 'active',
        ]);
    }

    /**
     * Insert a verification row. A negative $requestedAgo is that many seconds in the future (pending fixtures).
     *
     * @return array{0: int, 1: string|null, 2: string|null} id, raw fixture token, stored token hash
     */
    private function insertRow(User $user, string $status, int $requestedAgo, ?string $hash = null): array
    {
        $token = null;
        if ($status !== 'failed') {
            $token = VerificationToken::generate();
            $hash ??= VerificationToken::hash($token);
        }
        $requested = now()->subSeconds($requestedAgo);

        $id = DB::table('email_verifications')->insertGetId([
            'user_id' => $user->id,
            'email_hash' => VerificationToken::emailHash((string) $user->email),
            'token_hash' => $status === 'failed' ? null : $hash,
            'status' => $status,
            'requested_at' => $requested->toDateTimeString(),
            'expires_at' => $requested->copy()->addMinutes(IssueEmailVerification::EXPIRY_MINUTES)->toDateTimeString(),
            'sent_at' => $status === 'sent' ? $requested->copy()->addSeconds(5)->toDateTimeString() : null,
            'consumed_at' => null,
        ]);

        return [$id, $token, $status === 'failed' ? null : $hash];
    }

    /**
     * Outcome statuses of the contenders, counted.
     *
     * @return array<string, int>
     */
    private function statuses(array $run): array
    {
        $counts = [];
        foreach ($run['contenders'] as $c) {
            $this->assertTrue($c['data']['ok'] ?? false, "{$c['action']} must not be refused: ".json_encode($c['data']));
            $counts[$c['data']['status']] = ($counts[$c['data']['status']] ?? 0) + 1;
        }
        ksort($counts);

        return $counts;
    }

    private function statusOf(int $id): string
    {
        return (string) DB::table('email_verifications')->where('id', $id)->value('status');
    }

    private function currentLinkId(User $user): ?int
    {
        $id = DB::table('email_verifications')->where('user_id', $user->id)->where('status', 'sent')->max('id');

        return $id === null ? null : (int) $id;
    }

    /** The current sent link bound to the given address, if any. */
    private function currentLinkIdForAddress(User $user, string $email): ?int
    {
        $id = DB::table('email_verifications')->where('user_id', $user->id)->where('status', 'sent')
            ->whereNull('consumed_at')->where('email_hash', VerificationToken::emailHash($email))->max('id');

        return $id === null ? null : (int) $id;
    }

    private function verifiedAt(User $user): ?string
    {
        $value = DB::table('users')->where('id', $user->id)->value('email_verified_at');

        return $value === null ? null : (string) $value;
    }
}
