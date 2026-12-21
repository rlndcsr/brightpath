<?php

namespace Tests\Feature\EmailVerification;

use App\EmailVerification\VerificationToken;
use App\Models\EmailVerification;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithVerificationMail;
use Tests\TestCase;

/**
 * POST /api/v1/auth/email-verification/confirm (T013; research R6, SC-1 Option A, contracts §2; FR-002, FR-003, FR-006,
 * FR-007, FR-017, FR-020 to FR-022; SPR-001 to SPR-003, SPR-008; TR-001 to TR-004; US1-1 to US1-7, US4-1 to US4-5;
 * SC-001, SC-002).
 */
class ConfirmEmailVerificationTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithVerificationMail, RefreshDatabase;

    private const URI = '/api/v1/auth/email-verification/confirm';

    private const INVALID = '{"message":"This verification link may be invalid, expired, or associated with a different account. Make sure you\'re signed in to the account that requested the verification email, or request a new link.","code":"invalid"}';

    private const EXPIRED = ['message' => 'This verification link has expired. Request a new email to continue.', 'code' => 'expired'];

    private int $tokenSequence = 0;

    /**
     * A link row with a known token (fixture). Defaults: the account's current, sent, unexpired link.
     *
     * @return array{0: string, 1: int} the token and the row id
     */
    private function link(User $user, array $overrides = []): array
    {
        $token = $overrides['token'] ?? $this->fixtureToken();
        unset($overrides['token']);
        $requested = $overrides['requested_at'] ?? now();

        $id = DB::table('email_verifications')->insertGetId(array_merge([
            'user_id' => $user->id,
            'email_hash' => VerificationToken::emailHash($user->email),
            'token_hash' => VerificationToken::hash($token),
            'status' => 'sent',
            'requested_at' => $requested,
            'expires_at' => Carbon::parse($requested)->addMinutes(60),
            'sent_at' => $requested,
            'consumed_at' => null,
        ], $overrides));

        return [$token, $id];
    }

    private function fixtureToken(): string
    {
        $this->tokenSequence++;

        return substr(str_pad('Fixture'.$this->tokenSequence.'Token', 43, 'x'), 0, 43);
    }

    private function confirm(mixed $token, bool $withCsrf = true): TestResponse
    {
        return $this->api('POST', self::URI, $token === '__absent__' ? [] : ['token' => $token], [], $withCsrf);
    }

    private function signedIn(array $attributes = [], string $first = 'Ana'): User
    {
        $user = $this->makeUser(array_merge(['email' => 'ana.confirm@example.test'], $attributes));
        $user->profile->forceFill(['first_name' => $first])->save();
        $this->signIn($user->email)->assertOk();

        return $user->fresh();
    }

    private function assertInvalid(TestResponse $response, string $case): void
    {
        $response->assertStatus(422);
        $this->assertSame(self::INVALID, $response->getContent(), "{$case}: the byte-identical generic invalid body");
    }

    // ── Success and idempotency ────────────────────────────────────────────────────────────────────────────────

    public function test_a_valid_current_link_verifies_the_signed_in_owner_once(): void
    {
        $this->freezeSecond();
        $user = $this->signedIn();
        [$token, $id] = $this->link($user);

        $response = $this->confirm($token);

        $response->assertOk()->assertExactJson([
            'message' => 'Your email address is verified.',
            'data' => [
                'status' => 'verified',
                'user' => [
                    'id' => $user->id, 'email' => 'ana.confirm@example.test',
                    'email_verified_at' => now()->toIso8601String(), 'status' => 'active',
                    'profile' => ['first_name' => 'Ana', 'last_name' => $user->profile->last_name],
                ],
            ],
        ]);
        $this->assertTrue($user->fresh()->email_verified_at->equalTo(now()));
        $row = EmailVerification::query()->findOrFail($id);
        $this->assertTrue($row->consumed_at->equalTo(now()));
        $this->assertNull($row->token_hash, 'The hash is cleared on consumption.');
    }

    public function test_a_repeat_confirmation_is_already_verified_and_keeps_the_original_time(): void
    {
        $this->freezeSecond();
        $user = $this->signedIn();
        [$token] = $this->link($user);
        $this->confirm($token)->assertOk();
        $original = $user->fresh()->email_verified_at;

        $this->travel(5)->minutes();
        $response = $this->confirm($token);

        $response->assertOk()
            ->assertJsonPath('message', 'Your email address is already verified.')
            ->assertJsonPath('data.status', 'already_verified')
            ->assertJsonPath('data.user.email_verified_at', $original->toIso8601String());
        $this->assertTrue($user->fresh()->email_verified_at->equalTo($original));
    }

    public function test_already_verified_is_answered_without_inspecting_the_token(): void
    {
        $user = $this->signedIn(['email_verified_at' => now()->subDay()]);
        DB::enableQueryLog();

        foreach (['not-a-token', $this->fixtureToken(), '__absent__', ['array']] as $token) {
            $this->confirm($token)->assertOk()->assertJsonPath('data.status', 'already_verified');
        }

        $lookups = array_filter(DB::getQueryLog(), fn (array $q) => str_contains($q['query'], 'email_verifications'));
        $this->assertSame([], array_values($lookups), 'No verification row is read for a verified account.');
    }

    // ── The generic invalid response (SC-1 Option A) ───────────────────────────────────────────────────────────

    public function test_every_invalid_case_returns_the_byte_identical_generic_body(): void
    {
        $this->freezeSecond();
        $other = $this->makeUser(['email' => 'ben.other@example.test']);
        [$othersValid] = $this->link($other);
        [$othersExpired] = $this->link($other, ['requested_at' => now()->subHours(2)]);
        // A consumed row keeps no hash; its token is still sent, and must answer like any unknown token.
        [$othersUsed] = $this->link($other, ['requested_at' => now()->subHours(3), 'consumed_at' => now()->subHours(3), 'token_hash' => null]);

        $user = $this->signedIn();
        [$pending] = $this->link($user, ['status' => 'pending', 'sent_at' => null, 'requested_at' => now()->subMinutes(30)]);
        [$superseded] = $this->link($user, ['requested_at' => now()->subMinutes(20)]);
        [$current] = $this->link($user, ['requested_at' => now()->subMinutes(10)]);
        $this->link($user, ['status' => 'failed', 'token_hash' => null, 'sent_at' => null, 'requested_at' => now()->subMinutes(5)]);

        foreach ([$othersValid, $othersExpired, $othersUsed, $pending, $superseded, $current] as $fixture) {
            $this->assertTrue(VerificationToken::isWellFormed($fixture), 'Fixtures are well-formed, so they are refused for their state.');
        }

        $cases = [
            'unknown well-formed' => $this->fixtureToken(),
            'another account, valid' => $othersValid,
            'another account, expired' => $othersExpired,
            'another account, used' => $othersUsed,
            'pending' => $pending,
            'superseded' => $superseded,
            'too short' => 'abc',
            '44 characters' => str_repeat('A', 44),
            'bad alphabet' => str_repeat('A', 42).'=',
            'integer' => 12345,
            'array' => ['a' => 'b'],
            'null' => null,
            'missing' => '__absent__',
        ];

        foreach ($cases as $case => $token) {
            // Each case starts below the failed-attempt limit (the limit itself is tested separately).
            RateLimiter::clear(AppServiceProvider::VERIFICATION_CONFIRM_FAILURES.'|'.$user->id);
            $response = $this->confirm($token);
            $this->assertInvalid($response, $case);
            $this->assertArrayNotHasKey('errors', $response->json(), "{$case}: no errors object");
            if (is_string($token) && $token !== '__absent__') {
                $this->assertFalse(str_contains((string) $response->getContent(), $token), "{$case}: the value is never echoed");
            }
        }

        $this->assertNull($user->fresh()->email_verified_at, 'Nothing verified the caller.');
        $this->assertNull($other->fresh()->email_verified_at, 'Nothing verified the other account.');
        $this->assertNotNull(EmailVerification::query()->where('token_hash', VerificationToken::hash($othersValid))->first(),
            "The other account's link is untouched and still usable by its owner.");

        // The caller's own current link still verifies afterwards: the failures changed nothing.
        RateLimiter::clear(AppServiceProvider::VERIFICATION_CONFIRM_FAILURES.'|'.$user->id);
        $this->confirm($current)->assertOk()->assertJsonPath('data.status', 'verified');
    }

    public function test_a_failed_row_token_is_invalid(): void
    {
        $user = $this->signedIn();
        $token = $this->fixtureToken();
        // A failed row whose hash was (abnormally) kept is still never a link.
        $this->link($user, ['status' => 'failed', 'sent_at' => null, 'token' => $token]);

        $this->assertInvalid($this->confirm($token), 'failed');
    }

    public function test_a_consumed_link_of_an_unverified_account_is_invalid(): void
    {
        $user = $this->signedIn();
        $token = $this->fixtureToken();
        $this->link($user, ['consumed_at' => now()->subMinute(), 'token' => $token]);

        $this->assertInvalid($this->confirm($token), 'consumed');
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_an_address_mismatched_link_is_invalid(): void
    {
        $user = $this->signedIn();
        [$token] = $this->link($user);
        // Feature 003 has no email change path; the test changes the stored fixture directly.
        DB::table('users')->where('id', $user->id)->update(['email' => 'ana.changed@example.test']);

        $this->assertInvalid($this->confirm($token), 'address mismatch');
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_the_lookup_is_scoped_to_the_session_user(): void
    {
        $other = $this->makeUser(['email' => 'ben.other@example.test']);
        [$othersToken] = $this->link($other);
        $user = $this->signedIn();
        DB::enableQueryLog();

        $this->assertInvalid($this->confirm($othersToken), 'another account');

        $queries = array_values(array_filter(DB::getQueryLog(), fn (array $q) => str_contains($q['query'], 'email_verifications')));
        $this->assertNotEmpty($queries);
        foreach ($queries as $q) {
            $this->assertStringContainsString('"user_id" = ?', $q['query'], 'Every verification query is scoped to an account.');
            $this->assertContains($user->id, $q['bindings'], 'Scoped to the session user.');
            $this->assertNotContains($other->id, $q['bindings'], "Another account's rows are never read or locked.");
        }
        // T022 Low finding: only the non-locking id lookup runs; no row read (and on MySQL no locking read) follows.
        $this->assertCount(1, $queries, 'Only the id lookup runs for a hash that is not this account\'s.');
        $this->assertStringStartsWith('select "id" from "email_verifications"', $queries[0]['query']);
    }

    public function test_the_own_row_is_read_again_by_primary_key_scoped_to_the_account_and_hash(): void
    {
        $user = $this->signedIn();
        [$token, $id] = $this->link($user);
        DB::enableQueryLog();

        $this->confirm($token)->assertOk()->assertJsonPath('data.status', 'verified');

        $selects = array_values(array_filter(DB::getQueryLog(), fn (array $q) => str_starts_with($q['query'], 'select') && str_contains($q['query'], 'from "email_verifications"')));
        $this->assertStringStartsWith('select "id" from "email_verifications"', $selects[0]['query'], 'Non-locking id lookup first.');
        $this->assertStringContainsString('"email_verifications"."id" = ?', $selects[1]['query'], 'Then the row by primary key.');
        $this->assertStringContainsString('"user_id" = ?', $selects[1]['query']);
        $this->assertStringContainsString('"token_hash" = ?', $selects[1]['query']);
        $this->assertSame([$id, $user->id, VerificationToken::hash($token)], $selects[1]['bindings']);
    }

    // ── Expiry ─────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_the_own_current_link_is_valid_at_59_59_and_expired_at_60_00(): void
    {
        $this->freezeSecond();
        $user = $this->signedIn();
        [$token] = $this->link($user, ['requested_at' => now()->subMinutes(60)]);

        $this->confirm($token)->assertStatus(422)->assertExactJson(self::EXPIRED);
        $this->assertNull($user->fresh()->email_verified_at);

        [$fresh] = $this->link($user, ['requested_at' => now()->subMinutes(59)->subSeconds(59)]);
        $this->confirm($fresh)->assertOk()->assertJsonPath('data.status', 'verified');
    }

    // ── Authentication, account status, CSRF, method ──────────────────────────────────────────────────────────

    public function test_unauthenticated_is_401_and_the_token_stays_usable(): void
    {
        $user = $this->makeUser(['email' => 'ana.confirm@example.test']);
        [$token, $id] = $this->link($user);

        $this->confirm($token)->assertUnauthorized();
        $this->assertNotNull(EmailVerification::query()->findOrFail($id)->token_hash);

        $this->signIn($user->email)->assertOk();
        $this->confirm($token)->assertOk()->assertJsonPath('data.status', 'verified');
    }

    public function test_a_non_active_account_gets_the_existing_403_and_nothing_changes(): void
    {
        $user = $this->signedIn();
        [$token, $id] = $this->link($user);
        DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);

        $this->confirm($token)->assertForbidden()->assertExactJson(['message' => "This account can't be used right now."]);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertNull(EmailVerification::query()->findOrFail($id)->consumed_at);
    }

    public function test_without_csrf_it_is_419_and_nothing_changes(): void
    {
        $this->app['env'] = 'local';
        $user = $this->signedIn();
        [$token, $id] = $this->link($user);

        $this->confirm($token, false)->assertStatus(419);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertNull(EmailVerification::query()->findOrFail($id)->consumed_at);
    }

    public function test_get_is_405_and_never_verifies(): void
    {
        $user = $this->signedIn();
        [$token] = $this->link($user);

        $this->api('GET', self::URI.'?token='.$token)->assertStatus(405);
        $this->assertNull($user->fresh()->email_verified_at, 'Opening a URL never verifies.');
    }

    public function test_the_response_is_not_cacheable(): void
    {
        $user = $this->signedIn();
        [$token] = $this->link($user);

        $this->assertStringContainsString('no-store', (string) $this->confirm($token)->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $this->confirm('bad')->headers->get('Cache-Control'));
    }

    // ── Limits ─────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_ten_failed_attempts_in_15_minutes_then_429(): void
    {
        $this->freezeSecond();
        $user = $this->signedIn();
        [$valid] = $this->link($user, ['requested_at' => now()->subMinutes(2)]);
        [$expired] = $this->link($user, ['requested_at' => now()->subHours(2)]);
        // The expired link must be the account's current one to answer "expired"; make it the highest sent id.
        DB::table('email_verifications')->where('token_hash', VerificationToken::hash($valid))->update(['status' => 'failed']);
        $unknown = $this->fixtureToken();

        for ($i = 0; $i < 9; $i++) {
            $this->assertInvalid($this->confirm($unknown), "attempt {$i}");
        }
        // An expired outcome counts too (the tenth failure).
        $this->confirm($expired)->assertStatus(422)->assertExactJson(self::EXPIRED);
        // Restore a valid current link: the newest sent row.
        [$valid] = $this->link($user, ['requested_at' => now()->subMinute()]);

        $response = $this->confirm($valid);
        $response->assertStatus(429)
            ->assertJsonPath('code', 'too_many_attempts')
            ->assertJsonPath('retry_after', (int) $response->headers->get('Retry-After'));
        $this->assertGreaterThan(0, (int) $response->headers->get('Retry-After'));
        $this->assertSame('Too many verification attempts. Try again in '.$response->json('retry_after').' seconds.', $response->json('message'));
        $this->assertNull($user->fresh()->email_verified_at, 'The limit is checked before the token.');

        $this->travel(15)->minutes();
        $this->travel(1)->seconds();
        $this->confirm($valid)->assertOk()->assertJsonPath('data.status', 'verified');
    }

    public function test_successful_and_already_verified_outcomes_are_not_counted(): void
    {
        $user = $this->signedIn();
        for ($i = 0; $i < 9; $i++) {
            $this->confirm('bad');
        }
        [$token] = $this->link($user);
        $this->confirm($token)->assertOk();
        // Further already_verified answers never reach the failure limit.
        for ($i = 0; $i < 5; $i++) {
            $this->confirm($token)->assertOk()->assertJsonPath('data.status', 'already_verified');
        }
    }

    public function test_the_failed_attempt_limit_is_per_account(): void
    {
        $this->signedIn();
        for ($i = 0; $i < 10; $i++) {
            $this->confirm('bad');
        }
        $this->confirm('bad')->assertStatus(429);

        $this->jar = [];
        $other = $this->makeUser(['email' => 'ben.other@example.test']);
        $this->signIn($other->email)->assertOk();
        [$token] = $this->link($other);
        $this->confirm($token)->assertOk()->assertJsonPath('data.status', 'verified');
    }

    public function test_the_route_throttle_is_30_per_minute(): void
    {
        $this->signedIn(['email_verified_at' => now()]);

        for ($i = 0; $i < 30; $i++) {
            $this->confirm('bad')->assertOk();
        }

        $response = $this->confirm('bad');
        $response->assertStatus(429)->assertJsonPath('code', 'too_many_attempts');
        $this->assertNotNull($response->headers->get('Retry-After'));
    }
}
