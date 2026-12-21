<?php

namespace Tests\Feature\EmailVerification;

use App\EmailVerification\IssueEmailVerification;
use App\EmailVerification\PendingVerification;
use App\EmailVerification\VerificationOutcome;
use App\EmailVerification\VerificationToken;
use App\Enums\EmailVerificationStatus;
use App\Models\EmailVerification;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithVerificationMail;
use Tests\TestCase;

/**
 * Issuance (T011; research R5, TC-2, TC-5, PD-A; FR-005, FR-024 to FR-026, FR-045; TR-013; SC-011).
 *
 * T1 reserves under the account lock, the hand-off runs with no open transaction, T2 finalizes under the account lock
 * then the row lock and makes the row "sent" only when all six conditions hold. DatabaseMigrations (not
 * RefreshDatabase) so the transaction level seen by the transport is the application's own.
 */
class IssueEmailVerificationTest extends TestCase
{
    use DatabaseMigrations, InteractsWithVerificationMail;

    private function issuer(): IssueEmailVerification
    {
        return $this->app->make(IssueEmailVerification::class);
    }

    private function account(array $attributes = [], ?string $firstName = 'Ana'): User
    {
        $user = User::factory()->create(array_merge(['email' => 'ana.issue@example.test'], $attributes));
        UserProfile::factory()->for($user)->create(['first_name' => $firstName ?? '']);

        return $user->fresh();
    }

    private function reserve(User $user): PendingVerification
    {
        $pending = $this->issuer()->reserve($user);
        $this->assertInstanceOf(PendingVerification::class, $pending);

        return $pending;
    }

    private function row(int $id): EmailVerification
    {
        return EmailVerification::query()->findOrFail($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function usersSnapshot(): array
    {
        return DB::table('users')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
    }

    // ── T1: reservation ────────────────────────────────────────────────────────────────────────────────────────

    public function test_reservation_inserts_a_pending_row_bound_to_the_account_and_address(): void
    {
        $this->freezeSecond();
        $user = $this->account();

        $pending = $this->reserve($user);
        $row = $this->row($pending->verificationId);

        $this->assertSame($user->id, $row->user_id);
        $this->assertSame(EmailVerificationStatus::Pending, $row->status);
        $this->assertSame(VerificationToken::emailHash('ana.issue@example.test'), $row->email_hash);
        $this->assertTrue(hash_equals($row->token_hash, VerificationToken::hash($pending->token())), 'Only the hash is stored.');
        $this->assertTrue($row->requested_at->equalTo(now()));
        $this->assertTrue($row->expires_at->equalTo(now()->addMinutes(60)));
        $this->assertNull($row->sent_at);
        $this->assertNull($row->consumed_at);

        $stored = json_encode(DB::table('email_verifications')->get());
        $this->assertFalse(str_contains((string) $stored, $pending->token()), 'The raw token is never stored.');
    }

    public function test_reservation_refuses_an_already_verified_account_without_a_row(): void
    {
        $user = $this->account(['email_verified_at' => now()]);

        $outcome = $this->issuer()->reserve($user);

        $this->assertInstanceOf(VerificationOutcome::class, $outcome);
        $this->assertSame(VerificationOutcome::ALREADY_VERIFIED, $outcome->status);
        $this->assertSame(0, EmailVerification::query()->count());
    }

    public function test_reservation_refuses_a_non_active_account_without_a_row(): void
    {
        $user = $this->account(['status' => 'suspended']);

        $this->assertSame(VerificationOutcome::INACTIVE, $this->issuer()->reserve($user)->status);
        $this->assertSame(0, EmailVerification::query()->count());
    }

    public function test_reservation_rechecks_the_stored_account_not_the_callers_model(): void
    {
        $user = $this->account();
        DB::table('users')->where('id', $user->id)->update(['email_verified_at' => now()]);

        $this->assertSame(VerificationOutcome::ALREADY_VERIFIED, $this->issuer()->reserve($user)->status);
    }

    public function test_reservation_applies_the_cooldown_and_the_hourly_limit(): void
    {
        $this->freezeSecond();
        $user = $this->account();
        $this->reserve($user);

        $this->travel(59)->seconds();
        $cooldown = $this->issuer()->reserve($user);
        $this->assertSame(VerificationOutcome::RATE_LIMITED, $cooldown->status);
        $this->assertSame(VerificationOutcome::COOLDOWN, $cooldown->reason);
        $this->assertSame(1, $cooldown->retryAfter);

        foreach (range(1, 4) as $i) {
            $this->travel(61)->seconds();
            $this->reserve($user);
        }
        $this->travel(61)->seconds();
        $hourly = $this->issuer()->reserve($user);
        $this->assertSame(VerificationOutcome::HOURLY_LIMIT, $hourly->reason);
        $this->assertSame(5, EmailVerification::query()->count(), 'Refusals insert nothing.');
    }

    // ── Complete issuance ─────────────────────────────────────────────────────────────────────────────────────

    public function test_a_successful_issuance_sends_one_email_outside_any_transaction_and_marks_the_row_sent(): void
    {
        $this->freezeSecond();
        $capture = $this->captureMail();
        $user = $this->account();

        $outcome = $this->issuer()->handle($user);

        $this->assertSame(VerificationOutcome::SENT, $outcome->status);
        $this->assertSame(60, $outcome->retryAfter);
        $this->assertSame([0], $capture->transactionLevels, 'No transaction or lock is held across the SMTP hand-off.');
        $this->assertCount(1, $capture->messages);
        $this->assertSame('ana.issue@example.test', $this->recipientOf($capture->messages[0]));

        $row = EmailVerification::query()->sole();
        $this->assertSame(EmailVerificationStatus::Sent, $row->status);
        $this->assertTrue($row->sent_at->equalTo(now()));
        $token = $this->tokenFrom($capture->messages[0]);
        $this->assertTrue(hash_equals($row->token_hash, VerificationToken::hash($token)), 'The emailed link matches the stored hash.');
    }

    public function test_the_link_points_to_the_frontend_confirmation_page_with_the_token_in_the_fragment(): void
    {
        $capture = $this->captureMail();
        $user = $this->account();

        $this->issuer()->handle($user);

        $text = (string) $capture->messages[0]->getOriginalMessage()->getTextBody();
        $this->assertTrue(preg_match('~http://localhost:3000/verify-email#token=[A-Za-z0-9_-]{43}(\s|$)~', $text) === 1,
            'The link is {frontend_url}/verify-email#token=<43 characters>.');
        $this->assertFalse(str_contains($text, 'ana.issue@example.test'), 'No email address in the body.');
        $this->assertFalse(str_contains($text, '?'), 'No query string in the link.');
    }

    public function test_a_failed_hand_off_is_unconfirmed_counted_and_leaves_no_usable_link(): void
    {
        $this->freezeSecond();
        $throwing = $this->failMail();
        $user = $this->account();

        $outcome = $this->issuer()->handle($user);

        $this->assertSame(VerificationOutcome::UNCONFIRMED, $outcome->status);
        $this->assertSame(60, $outcome->retryAfter);
        $this->assertSame([0], $throwing->transactionLevels);
        $row = EmailVerification::query()->sole();
        $this->assertSame(EmailVerificationStatus::Failed, $row->status);
        $this->assertNull($row->token_hash);
        $this->assertNull($row->sent_at);
        $this->assertSame(VerificationOutcome::COOLDOWN, $this->issuer()->reserve($user)->reason, 'The failed attempt counts.');
    }

    public function test_a_refused_transport_is_unconfirmed_and_never_hands_off(): void
    {
        config(['mail.default' => 'log']);
        $this->captureLogs();
        $user = $this->account();

        $outcome = $this->issuer()->handle($user);

        $this->assertSame(VerificationOutcome::UNCONFIRMED, $outcome->status);
        $this->assertSame(EmailVerificationStatus::Failed, EmailVerification::query()->sole()->status);
        $this->assertContains('Verification email not sent: mailer not allowed', $this->loggedMessages());
    }

    public function test_issuance_logs_no_token_link_or_recipient(): void
    {
        $this->captureLogs();
        $capture = $this->captureMail();
        $user = $this->account();
        $this->issuer()->handle($user);
        $token = $this->tokenFrom($capture->messages[0]);
        $this->travel(61)->seconds();
        $this->failMail();
        $this->issuer()->handle($user);

        $text = $this->loggedText();
        $this->assertFalse(str_contains($text, $token), 'No token logged.');
        $this->assertFalse(str_contains($text, 'verify-email'), 'No link logged.');
        $this->assertFalse(str_contains($text, 'ana.issue@example.test'), 'No recipient logged.');
    }

    // ── T2: the six finalization conditions (one negative test each) ───────────────────────────────────────────

    public function test_condition_1_the_hand_off_must_have_been_accepted(): void
    {
        $pending = $this->reserve($this->account());

        $outcome = $this->issuer()->finalize($pending->userId, $pending->verificationId, false);

        $this->assertSame(VerificationOutcome::UNCONFIRMED, $outcome->status);
        $this->assertSame(EmailVerificationStatus::Failed, $this->row($pending->verificationId)->status);
        $this->assertNull($this->row($pending->verificationId)->token_hash);
    }

    public function test_condition_2_finalize_within_120_seconds_and_not_after(): void
    {
        $this->freezeSecond();
        $user = $this->account();
        $onTime = $this->reserve($user);
        $this->travel(120)->seconds();
        $this->assertSame(VerificationOutcome::SENT, $this->issuer()->finalize($user->id, $onTime->verificationId, true)->status);

        $this->travel(1)->hours();
        $late = $this->reserve($user);
        $this->travel(121)->seconds();
        $outcome = $this->issuer()->finalize($user->id, $late->verificationId, true);

        $this->assertSame(VerificationOutcome::UNCONFIRMED, $outcome->status);
        $this->assertSame(EmailVerificationStatus::Failed, $this->row($late->verificationId)->status);
        $this->assertNull($this->row($late->verificationId)->token_hash);
    }

    public function test_condition_3_a_lower_id_finalize_after_a_higher_id_sent_fails(): void
    {
        $this->freezeSecond();
        $user = $this->account();
        $older = $this->reserve($user);
        $this->travel(61)->seconds();
        $newer = $this->reserve($user);

        $this->assertSame(VerificationOutcome::SENT, $this->issuer()->finalize($user->id, $newer->verificationId, true)->status);
        $outcome = $this->issuer()->finalize($user->id, $older->verificationId, true);

        $this->assertSame(VerificationOutcome::UNCONFIRMED, $outcome->status);
        $this->assertSame(EmailVerificationStatus::Failed, $this->row($older->verificationId)->status);
        $this->assertSame(EmailVerificationStatus::Sent, $this->row($newer->verificationId)->status, 'The newer link stays current.');
    }

    public function test_condition_4_the_account_must_still_be_active(): void
    {
        $user = $this->account();
        $pending = $this->reserve($user);
        DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);

        $outcome = $this->issuer()->finalize($user->id, $pending->verificationId, true);

        $this->assertSame(VerificationOutcome::INACTIVE, $outcome->status);
        $this->assertSame(EmailVerificationStatus::Failed, $this->row($pending->verificationId)->status);
        $this->assertNull($this->row($pending->verificationId)->token_hash);
    }

    public function test_condition_5_the_email_identity_must_be_unchanged(): void
    {
        $user = $this->account();
        $pending = $this->reserve($user);
        // Feature 003 has no email change path; the test changes the stored fixture directly.
        DB::table('users')->where('id', $user->id)->update(['email' => 'ana.changed@example.test']);

        $outcome = $this->issuer()->finalize($user->id, $pending->verificationId, true);

        $this->assertSame(VerificationOutcome::UNCONFIRMED, $outcome->status);
        $this->assertSame(EmailVerificationStatus::Failed, $this->row($pending->verificationId)->status);
    }

    public function test_condition_6_the_account_must_still_be_unverified(): void
    {
        $user = $this->account();
        $pending = $this->reserve($user);
        DB::table('users')->where('id', $user->id)->update(['email_verified_at' => now()]);
        $before = $this->usersSnapshot();

        $outcome = $this->issuer()->finalize($user->id, $pending->verificationId, true);

        $this->assertSame(VerificationOutcome::ALREADY_VERIFIED, $outcome->status);
        $this->assertSame(EmailVerificationStatus::Failed, $this->row($pending->verificationId)->status);
        $this->assertSame($before, $this->usersSnapshot());
    }

    public function test_conditions_are_evaluated_during_a_real_delivery(): void
    {
        $user = $this->account();
        $capture = $this->captureMail();
        $capture->during = fn () => DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);

        $outcome = $this->issuer()->handle($user);

        $this->assertSame(VerificationOutcome::INACTIVE, $outcome->status);
        $this->assertSame(EmailVerificationStatus::Failed, EmailVerification::query()->sole()->status);
    }

    // ── Ordering, duplicates and preservation ─────────────────────────────────────────────────────────────────

    public function test_duplicate_finalize_and_finalize_of_a_missing_row_are_no_ops(): void
    {
        $user = $this->account();
        $pending = $this->reserve($user);
        $this->issuer()->finalize($user->id, $pending->verificationId, true);
        $after = $this->row($pending->verificationId)->getAttributes();

        $this->issuer()->finalize($user->id, $pending->verificationId, false);
        $this->assertSame($after, $this->row($pending->verificationId)->getAttributes(), 'A second finalize changes nothing.');

        $failed = $this->row($pending->verificationId);
        $this->issuer()->finalize($user->id, 999_999, true);
        $this->assertSame(1, EmailVerification::query()->count());
        $this->assertSame($after, $failed->fresh()->getAttributes());
    }

    public function test_finalize_ignores_a_row_of_another_account(): void
    {
        $user = $this->account();
        $other = User::factory()->create();
        $pending = $this->reserve($user);

        $this->issuer()->finalize($other->id, $pending->verificationId, true);

        $this->assertSame(EmailVerificationStatus::Pending, $this->row($pending->verificationId)->status);
    }

    public function test_an_older_row_finalizes_sent_after_a_newer_failure_and_stays_current(): void
    {
        $this->freezeSecond();
        $user = $this->account();
        $older = $this->reserve($user);
        $this->travel(61)->seconds();
        $newer = $this->reserve($user);
        $this->issuer()->finalize($user->id, $newer->verificationId, false);

        $outcome = $this->issuer()->finalize($user->id, $older->verificationId, true);

        $this->assertSame(VerificationOutcome::SENT, $outcome->status);
        $current = EmailVerification::query()->where('user_id', $user->id)->where('status', 'sent')->max('id');
        $this->assertSame($older->verificationId, $current);
    }

    public function test_a_failed_or_pending_newer_attempt_leaves_the_older_link_current(): void
    {
        $this->freezeSecond();
        $user = $this->account();
        $this->captureMail();
        $this->issuer()->handle($user);
        $sent = EmailVerification::query()->sole();

        $this->travel(61)->seconds();
        $this->failMail();
        $this->issuer()->handle($user);
        $this->travel(61)->seconds();
        $this->reserve($user);

        $this->assertSame(EmailVerificationStatus::Sent, $sent->fresh()->status);
        $this->assertNotNull($sent->fresh()->token_hash, 'The older link keeps its hash.');
        $this->assertSame($sent->id, EmailVerification::query()->where('user_id', $user->id)->where('status', 'sent')->max('id'));
    }

    public function test_finalize_never_writes_users_or_the_consumed_evidence_row(): void
    {
        $this->freezeSecond();
        $user = $this->account();
        $consumedId = DB::table('email_verifications')->insertGetId([
            'user_id' => $user->id, 'email_hash' => VerificationToken::emailHash($user->email), 'token_hash' => null,
            'status' => 'sent', 'requested_at' => now()->subHours(2), 'expires_at' => now()->subHour(),
            'sent_at' => now()->subHours(2), 'consumed_at' => now()->subMinutes(90),
        ]);
        $pending = $this->reserve($user);
        DB::table('users')->where('id', $user->id)->update(['email_verified_at' => now()->subMinutes(90)]);
        $users = $this->usersSnapshot();
        $consumed = (array) DB::table('email_verifications')->find($consumedId);

        $this->travel(5)->seconds();
        $this->issuer()->finalize($user->id, $pending->verificationId, true);

        $this->assertSame($users, $this->usersSnapshot(), 'users (timestamp, updated_at) unchanged.');
        $this->assertSame($consumed, (array) DB::table('email_verifications')->find($consumedId), 'Evidence unchanged.');
        $this->assertSame(EmailVerificationStatus::Failed, $this->row($pending->verificationId)->status);
    }

    public function test_successful_finalize_also_never_writes_users(): void
    {
        $user = $this->account();
        $pending = $this->reserve($user);
        $users = $this->usersSnapshot();

        $this->issuer()->finalize($user->id, $pending->verificationId, true);

        $this->assertSame($users, $this->usersSnapshot());
    }

    public function test_the_greeting_falls_back_when_the_account_has_no_first_name(): void
    {
        $capture = $this->captureMail();
        $user = $this->account([], '   ');

        $this->issuer()->handle($user);

        $text = (string) $capture->messages[0]->getOriginalMessage()->getTextBody();
        $this->assertTrue(str_contains($text, 'Hi there,'));
    }

    public function test_the_pending_verification_never_exposes_its_token_when_dumped_or_serialized(): void
    {
        $pending = $this->reserve($this->account());

        $this->assertFalse(str_contains(print_r($pending, true), $pending->token()), 'Not in print_r.');
        $this->assertFalse(str_contains((string) json_encode($pending), $pending->token()), 'Not in JSON.');
        $this->assertFalse(str_contains(var_export(get_object_vars($pending), true), $pending->token()), 'Not a public property.');
        $this->expectException(\LogicException::class);
        serialize($pending);
    }
}
