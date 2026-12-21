<?php

namespace Tests\Feature\EmailVerification;

use App\EmailVerification\VerificationToken;
use App\Enums\EmailVerificationStatus;
use App\Models\EmailVerification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithVerificationMail;
use Tests\Support\CapturingTransport;
use Tests\TestCase;

/**
 * POST /api/v1/auth/email-verification (T017; contracts §1 and §0 precedence; FR-012 to FR-016, FR-018, FR-024 to FR-026,
 * FR-044 non-concurrent part, FR-045; TR-003, TR-005, TR-013; US3-1 to US3-8; SC-004, SC-011).
 */
class SendEmailVerificationTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithVerificationMail, RefreshDatabase;

    private const URI = '/api/v1/auth/email-verification';

    private const SENT = [
        'message' => "We've sent a verification link to your email address. It expires in 60 minutes.",
        'data' => ['delivery' => 'sent', 'expires_in_minutes' => 60, 'retry_after' => 60],
    ];

    private const UNCONFIRMED = [
        'message' => "We couldn't confirm that your verification email was sent. If it doesn't arrive, you can request another in 60 seconds.",
        'data' => ['delivery' => 'unconfirmed', 'retry_after' => 60],
    ];

    private const ALREADY = ['message' => 'Your email address is already verified.', 'code' => 'already_verified'];

    private const INACTIVE = ['message' => "This account can't be used right now."];

    private function signedIn(array $attributes = []): User
    {
        $user = $this->makeUser(array_merge(['email' => 'ana.send@example.test'], $attributes));
        $this->signIn($user->email)->assertOk();

        return $user;
    }

    private function send(array $body = [], bool $withCsrf = true): TestResponse
    {
        return $this->api('POST', self::URI, $body, [], $withCsrf);
    }

    private function confirm(string $token): TestResponse
    {
        return $this->api('POST', self::URI.'/confirm', ['token' => $token]);
    }

    public function test_a_send_accepted_by_the_mail_server_answers_200(): void
    {
        $this->freezeSecond();
        $capture = $this->captureMail();
        $user = $this->signedIn();

        $this->send()->assertOk()->assertExactJson(self::SENT);

        $this->assertCount(1, $capture->messages);
        $this->assertSame('ana.send@example.test', $this->recipientOf($capture->messages[0]));
        $this->assertSame(EmailVerificationStatus::Sent, EmailVerification::query()->where('user_id', $user->id)->sole()->status);
    }

    public function test_an_already_verified_account_gets_409_and_no_email(): void
    {
        $capture = $this->captureMail();
        $this->signedIn(['email_verified_at' => now()]);

        $this->send()->assertStatus(409)->assertExactJson(self::ALREADY);

        $this->assertSame([], $capture->messages);
        $this->assertSame(0, EmailVerification::query()->count());
    }

    public function test_verification_completed_during_delivery_answers_409(): void
    {
        $capture = $this->captureMail();
        $user = $this->signedIn();
        $capture->during = fn () => DB::table('users')->where('id', $user->id)->update(['email_verified_at' => now()]);

        $this->send()->assertStatus(409)->assertExactJson(self::ALREADY);

        $this->assertSame(EmailVerificationStatus::Failed, EmailVerification::query()->sole()->status);
    }

    public function test_deactivation_during_delivery_answers_the_existing_403(): void
    {
        $capture = $this->captureMail();
        $user = $this->signedIn();
        $capture->during = fn () => DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);

        $this->send()->assertForbidden()->assertExactJson(self::INACTIVE);

        $row = EmailVerification::query()->sole();
        $this->assertSame(EmailVerificationStatus::Failed, $row->status);
        $this->assertNull($row->token_hash);
    }

    public function test_cooldown_answers_429_with_reason_and_retry_after_and_sends_nothing(): void
    {
        $this->freezeSecond();
        $capture = $this->captureMail();
        $this->signedIn();
        $this->send()->assertOk();

        $this->travel(20)->seconds();
        $response = $this->send();

        $response->assertStatus(429)->assertExactJson([
            'message' => 'You can request another email in 40 seconds.', 'reason' => 'cooldown', 'retry_after' => 40,
        ]);
        $this->assertSame('40', $response->headers->get('Retry-After'));
        $this->assertCount(1, $capture->messages);
        $this->assertSame(1, EmailVerification::query()->count());
    }

    public function test_the_hourly_limit_answers_429_in_minutes(): void
    {
        $this->freezeSecond();
        $capture = $this->captureMail();
        $this->signedIn();
        for ($i = 0; $i < 5; $i++) {
            $this->send()->assertOk();
            $this->travel(61)->seconds();
        }

        $response = $this->send();

        // The oldest of the five was 305 s ago: 3295 s remain, shown as 55 minutes.
        $response->assertStatus(429)->assertExactJson([
            'message' => "You've requested several emails. You can request another in 55 minutes.",
            'reason' => 'hourly_limit', 'retry_after' => 3295,
        ]);
        $this->assertSame('3295', $response->headers->get('Retry-After'));
        $this->assertCount(5, $capture->messages);
    }

    public function test_the_route_throttle_is_10_per_minute(): void
    {
        $this->signedIn(['email_verified_at' => now()]);
        for ($i = 0; $i < 10; $i++) {
            $this->send()->assertStatus(409);
        }

        $response = $this->send();

        $response->assertStatus(429);
        $this->assertNotNull($response->headers->get('Retry-After'));
        $this->assertArrayNotHasKey('reason', $response->json());
    }

    public function test_a_throwing_transport_answers_503_unconfirmed(): void
    {
        $this->freezeSecond();
        $this->failMail();
        $this->signedIn();

        $response = $this->send();

        $response->assertStatus(503)->assertExactJson(self::UNCONFIRMED);
        $this->assertSame('60', $response->headers->get('Retry-After'));
    }

    public function test_a_timed_out_transport_answers_503_unconfirmed_and_counts(): void
    {
        $this->freezeSecond();
        $this->failMail('Connection to "127.0.0.1:2525" timed out.');
        $this->signedIn();

        $this->send()->assertStatus(503)->assertExactJson(self::UNCONFIRMED);
        $this->send()->assertStatus(429)->assertJsonPath('reason', 'cooldown');
    }

    public function test_a_refused_transport_answers_503_unconfirmed(): void
    {
        $this->freezeSecond();
        $this->signedIn();
        config(['mail.default' => 'log']);

        $this->send()->assertStatus(503)->assertExactJson(self::UNCONFIRMED);
    }

    public function test_the_request_body_is_ignored(): void
    {
        $capture = $this->captureMail();
        $other = $this->makeUser(['email' => 'ben.other@example.test']);
        $user = $this->signedIn();

        $this->send(['email' => 'ben.other@example.test', 'user_id' => $other->id, 'to' => 'x@example.test'])->assertOk();

        $this->assertCount(1, $capture->messages);
        $this->assertSame('ana.send@example.test', $this->recipientOf($capture->messages[0]));
        $this->assertSame(0, EmailVerification::query()->where('user_id', $other->id)->count());
        $this->assertSame(1, EmailVerification::query()->where('user_id', $user->id)->count());
    }

    public function test_unauthenticated_is_401(): void
    {
        $capture = $this->captureMail();

        $this->send()->assertUnauthorized();
        $this->assertSame([], $capture->messages);
    }

    public function test_a_non_active_account_gets_the_existing_403(): void
    {
        $capture = $this->captureMail();
        $user = $this->signedIn();
        DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);

        $this->send()->assertForbidden()->assertExactJson(self::INACTIVE);
        $this->assertSame([], $capture->messages);
    }

    public function test_without_csrf_it_is_419_and_sends_nothing(): void
    {
        $this->app['env'] = 'local';
        $capture = $this->useInMemorySmtp(new CapturingTransport);
        $this->signedIn();

        $this->send([], false)->assertStatus(419);
        $this->assertSame([], $capture->messages);
        $this->assertSame(0, EmailVerification::query()->count());
    }

    public function test_get_is_405(): void
    {
        $this->signedIn();

        $this->api('GET', self::URI)->assertStatus(405);
        $this->assertSame(0, EmailVerification::query()->count());
    }

    public function test_a_successful_resend_supersedes_the_earlier_link(): void
    {
        $this->freezeSecond();
        $capture = $this->captureMail();
        $user = $this->signedIn();
        $this->send()->assertOk();
        $this->travel(61)->seconds();
        $this->send()->assertOk();
        [$first, $second] = [$this->tokenFrom($capture->messages[0]), $this->tokenFrom($capture->messages[1])];

        $this->confirm($first)->assertStatus(422)->assertJsonPath('code', 'invalid');
        $this->confirm($second)->assertOk()->assertJsonPath('data.status', 'verified');
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_a_failed_resend_leaves_the_earlier_link_usable_and_no_usable_unsent_link(): void
    {
        $this->freezeSecond();
        $capture = $this->captureMail();
        $user = $this->signedIn();
        $this->send()->assertOk();
        $first = $this->tokenFrom($capture->messages[0]);

        $this->travel(61)->seconds();
        $this->failMail();
        $this->send()->assertStatus(503);

        $failed = EmailVerification::query()->where('user_id', $user->id)->orderByDesc('id')->first();
        $this->assertSame(EmailVerificationStatus::Failed, $failed->status);
        $this->assertNull($failed->token_hash, 'The failed attempt keeps no usable hash.');
        $this->confirm($first)->assertOk()->assertJsonPath('data.status', 'verified');
    }

    public function test_responses_never_contain_a_token_or_link(): void
    {
        $capture = $this->captureMail();
        $this->signedIn();

        $content = (string) $this->send()->getContent();
        $token = $this->tokenFrom($capture->messages[0]);

        $this->assertFalse(str_contains($content, $token));
        $this->assertFalse(str_contains($content, 'verify-email'));
        $this->assertFalse(str_contains($content, VerificationToken::hash($token)));
    }
}
