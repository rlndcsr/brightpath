<?php

namespace Tests\Feature\EmailVerification;

use App\EmailVerification\VerificationOutcome;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Models\EmailVerification;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithVerificationMail;
use Tests\Support\CapturingTransport;
use Tests\Support\ThrowingTransport;
use Tests\TestCase;

/**
 * Registration delivery (T015; research R19, TC-4, contracts §3; FR-009 to FR-011, FR-053; TR-006; US2-1 to US2-6;
 * SC-005). Registration runs as "local" (its availability rule), where only SMTP is allowed, so the SMTP mailer's
 * transport is replaced in memory. DatabaseMigrations so the hand-off sees the application's own transaction level.
 */
class RegistrationVerificationEmailTest extends TestCase
{
    use DatabaseMigrations, InteractsWithAuthApi, InteractsWithVerificationMail;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableRegistration();
    }

    private function register(array $overrides = [])
    {
        return $this->api('POST', '/api/v1/auth/register', $this->validRegistration($overrides));
    }

    public function test_registration_sends_one_email_after_commit_and_sign_in_and_reports_sent(): void
    {
        $this->freezeSecond();
        $capture = $this->useInMemorySmtp(new CapturingTransport);
        $seen = [];
        $capture->during = function () use (&$seen) {
            $seen = [
                'committed' => DB::table('users')->where('email', 'maria.santos+demo@example.com')->exists(),
                'profile' => DB::table('user_profiles')->count(),
                'signed_in' => Auth::guard('web')->check(),
            ];
        };

        $response = $this->register();

        $response->assertCreated()
            ->assertJsonPath('message', 'Your account has been created.')
            ->assertJsonPath('data.email', 'maria.santos+demo@example.com')
            ->assertJsonPath('meta', ['verification_email' => ['delivery' => 'sent', 'expires_in_minutes' => 60, 'retry_after' => 60]]);
        $this->assertSame(['message', 'data', 'meta'], array_keys($response->json()));
        $this->assertCount(1, $capture->messages);
        $this->assertSame('maria.santos+demo@example.com', $this->recipientOf($capture->messages[0]));
        $this->assertSame([0], $capture->transactionLevels, 'Issued after the account transaction committed.');
        $this->assertSame(['committed' => true, 'profile' => 1, 'signed_in' => true], $seen);
        $this->assertTrue(str_contains((string) $capture->messages[0]->getOriginalMessage()->getTextBody(), 'Hi María José,'),
            'The greeting uses the registered first name.');
    }

    public function test_the_registration_request_counts_toward_the_cooldown(): void
    {
        $this->useInMemorySmtp(new CapturingTransport);
        $this->register()->assertCreated();

        $this->api('POST', '/api/v1/auth/email-verification')
            ->assertStatus(429)->assertJsonPath('reason', 'cooldown');
    }

    /**
     * @return array<string, array{0: callable(self): void}>
     */
    public static function rejections(): array
    {
        return [
            'validation' => [fn (self $t) => $t->register(['email' => 'not-an-email'])->assertStatus(422)],
            'duplicate address' => [function (self $t) {
                $t->makeUser(['email' => 'maria.santos+demo@example.com']);
                $t->register()->assertStatus(422);
            }],
            'registration unavailable' => [function (self $t) {
                config(['brightpath.dev_registration' => false]);
                $t->assertNotSame(201, $t->register()->status());
            }],
            'rate limit' => [function (self $t) {
                for ($i = 0; $i < 5; $i++) {
                    $t->register(['email' => 'not-an-email']);
                }
                $t->register()->assertStatus(429);
            }],
        ];
    }

    #[DataProvider('rejections')]
    public function test_no_email_for_a_rejected_registration(callable $reject): void
    {
        $capture = $this->useInMemorySmtp(new CapturingTransport);

        $reject($this);

        $this->assertSame([], $capture->messages);
        $this->assertSame(0, EmailVerification::query()->count());
    }

    public function test_a_throwing_transport_keeps_the_account_profile_and_session(): void
    {
        $this->freezeSecond();
        $this->useInMemorySmtp(new ThrowingTransport);

        $response = $this->register();

        $response->assertCreated()
            ->assertJsonPath('message', 'Your account has been created.')
            ->assertJsonPath('meta', ['verification_email' => ['delivery' => 'unconfirmed', 'retry_after' => 60]]);
        $this->assertSame(1, User::query()->count());
        $this->assertSame(1, UserProfile::query()->count());
        $this->api('GET', '/api/v1/auth/me')->assertOk()->assertJsonPath('data.email', 'maria.santos+demo@example.com');
    }

    public function test_a_failing_reservation_keeps_the_account_profile_and_session(): void
    {
        $capture = $this->useInMemorySmtp(new CapturingTransport);
        $this->captureLogs();
        // The reservation's own insert fails (a database error), after the account was committed.
        Schema::drop('email_verifications');

        $response = $this->register();

        $response->assertCreated()
            ->assertJsonPath('message', 'Your account has been created.')
            ->assertJsonPath('meta', ['verification_email' => ['delivery' => 'unavailable']]);
        $this->assertSame([], $capture->messages);
        $this->assertSame(1, User::query()->count());
        $this->assertSame(1, UserProfile::query()->count());
        $this->api('GET', '/api/v1/auth/me')->assertOk();
        $this->assertContains('Verification email could not be requested at registration.', $this->loggedMessages());
        $this->assertFalse(str_contains($this->loggedText(), 'maria.santos'), 'No address logged.');
    }

    public function test_the_existing_message_and_data_are_unchanged(): void
    {
        $this->useInMemorySmtp(new CapturingTransport);

        $response = $this->register();

        $user = User::query()->sole();
        $this->assertSame([
            'message' => 'Your account has been created.',
            'data' => [
                'id' => $user->id, 'email' => 'maria.santos+demo@example.com', 'email_verified_at' => null,
                'status' => 'active', 'profile' => ['first_name' => 'María José', 'last_name' => 'Dela Cruz'],
            ],
        ], array_diff_key($response->json(), ['meta' => true]));
    }

    public function test_every_outcome_maps_to_a_contract_delivery_value(): void
    {
        $this->assertSame(['delivery' => 'sent', 'expires_in_minutes' => 60, 'retry_after' => 60],
            RegisterController::verificationMeta(VerificationOutcome::sent(60)));
        $this->assertSame(['delivery' => 'unconfirmed', 'retry_after' => 60],
            RegisterController::verificationMeta(VerificationOutcome::unconfirmed(60)));
        $this->assertSame(['delivery' => 'rate_limited', 'retry_after' => 42],
            RegisterController::verificationMeta(VerificationOutcome::rateLimited(VerificationOutcome::COOLDOWN, 42)));
        foreach ([VerificationOutcome::alreadyVerified(), VerificationOutcome::inactive(), null] as $outcome) {
            $this->assertSame(['delivery' => 'unavailable'], RegisterController::verificationMeta($outcome));
        }
    }
}
