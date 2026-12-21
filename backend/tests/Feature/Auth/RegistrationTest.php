<?php

namespace Tests\Feature\Auth;

use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithVerificationMail;
use Tests\Support\CapturingTransport;
use Tests\TestCase;

/**
 * US4 (TR-010; FR-040 to FR-048, FR-051, FR-053): development registration.
 */
class RegistrationTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithVerificationMail, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableRegistration();
    }

    public function test_registration_creates_an_account_and_profile_and_signs_in(): void
    {
        // Feature 003 (supersession F001 FR-051; contracts §3): registration also requests a verification email and
        // adds meta.verification_email. The SMTP transport is replaced in memory; nothing leaves the process.
        $this->useInMemorySmtp(new CapturingTransport);
        $this->api('GET', '/sanctum/csrf-cookie');
        $sessionBefore = $this->jar[$this->sessionCookieName()] ?? null;

        $response = $this->api('POST', '/api/v1/auth/register', $this->validRegistration());

        $response->assertCreated()->assertExactJson([
            'message' => 'Your account has been created.',
            'data' => [
                'id' => User::first()->id,
                'email' => 'maria.santos+demo@example.com',
                'email_verified_at' => null,
                'status' => 'active',
                'profile' => ['first_name' => 'María José', 'last_name' => 'Dela Cruz'],
            ],
            'meta' => ['verification_email' => ['delivery' => 'sent', 'expires_in_minutes' => 60, 'retry_after' => 60]],
        ]);

        $this->assertSame(1, User::count());
        $this->assertSame(1, UserProfile::count());

        $user = User::first();
        $this->assertNotSame(self::PASSWORD, $user->password);
        $this->assertSame('argon2id', Hash::info($user->password)['algoName']);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
        $this->assertNull($user->email_verified_at);
        $this->assertSame('active', $user->status);
        $this->assertNull($user->remember_expires_at, 'registration never sets Remember Me');
        $this->assertArrayNotHasKey($this->recallerCookieName(), $this->jar);

        $this->assertNotSame($sessionBefore, $this->jar[$this->sessionCookieName()], 'session ID regenerated');
        $this->api('GET', '/api/v1/auth/me')->assertOk()->assertJsonPath('data.email', 'maria.santos+demo@example.com');
    }

    public function test_email_is_trimmed_and_lowercased(): void
    {
        $this->api('POST', '/api/v1/auth/register', $this->validRegistration([
            'email' => '  Maria.Santos+Demo@Example.COM ',
        ]))->assertCreated()->assertJsonPath('data.email', 'maria.santos+demo@example.com');

        $this->assertDatabaseHas('users', ['email' => 'maria.santos+demo@example.com']);
    }

    public function test_a_duplicate_email_in_another_case_is_rejected_with_the_approved_message(): void
    {
        User::factory()->create(['email' => 'maria.santos+demo@example.com']);

        $response = $this->api('POST', '/api/v1/auth/register', $this->validRegistration([
            'email' => 'MARIA.Santos+demo@example.com',
        ]));

        $response->assertUnprocessable()->assertJsonPath('errors.email', [
            'This email address cannot be used to create an account. If you already have an account, please sign in.',
        ]);
        $this->assertSame(1, User::count());
        $this->assertSame(0, UserProfile::count());
    }

    public function test_a_concurrent_duplicate_is_a_422_not_a_500(): void
    {
        // Simulate another request inserting the same email after validation passed.
        User::creating(function (User $user) {
            if ($user->email === 'race@example.com') {
                DB::table('users')->insert([
                    'email' => 'race@example.com',
                    'password' => Hash::make('Another-Fictional-Pass-1'),
                    'status' => 'active',
                ]);
            }
        });

        $response = $this->api('POST', '/api/v1/auth/register', $this->validRegistration(['email' => 'race@example.com']));

        $response->assertUnprocessable()->assertJsonPath('errors.email', [RegisterRequest::DUPLICATE_EMAIL_MESSAGE]);
        $body = $response->getContent();
        foreach (['SQLSTATE', 'UNIQUE', 'constraint', 'insert into'] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $body);
        }
        // In this single-connection simulation the "concurrent" row is rolled back with the failed transaction;
        // what matters is that no partial account or profile from this request remains.
        $this->assertSame(0, User::where('email', 'race@example.com')->has('profile')->count());
        $this->assertSame(0, UserProfile::count());
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_required_and_invalid_fields_return_field_errors(): void
    {
        $this->api('POST', '/api/v1/auth/register', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.first_name', ['Enter your first name.'])
            ->assertJsonPath('errors.last_name', ['Enter your last name.'])
            ->assertJsonPath('errors.email', ['Enter your email address.'])
            ->assertJsonPath('errors.password', ['Create a password.'])
            ->assertJsonPath('errors.password_confirmation', ['Re-enter your password.']);

        $this->api('POST', '/api/v1/auth/register', $this->validRegistration([
            'first_name' => '   ',
            'last_name' => str_repeat('a', 101),
            'email' => 'not-an-email',
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.first_name', ['Enter your first name.'])
            ->assertJsonPath('errors.last_name', ['Keep your last name to 100 characters or fewer.'])
            ->assertJsonPath('errors.email', ['Enter an email address like name@example.com.']);

        $this->api('POST', '/api/v1/auth/register', $this->validRegistration([
            'email' => str_repeat('a', 250).'@example.com',
        ]))->assertUnprocessable()->assertJsonPath('errors.email', ['Enter an email address like name@example.com.']);

        $this->assertSame(0, User::count());
    }

    public function test_unicode_names_are_accepted_and_stored_exactly(): void
    {
        $names = [
            ['María José', 'Dela Cruz'],
            ["O'Neil-Reyes", 'Sto. Tomas'],
            [str_repeat('ñ', 100), 'Ng'],
        ];

        foreach ($names as $index => [$first, $last]) {
            $this->jar = [];
            $this->api('POST', '/api/v1/auth/register', $this->validRegistration([
                'first_name' => $first,
                'last_name' => $last,
                'email' => "unicode{$index}@example.com",
            ]))->assertCreated();

            $this->assertDatabaseHas('user_profiles', ['first_name' => $first, 'last_name' => $last]);
        }
    }

    public function test_control_and_bidirectional_override_characters_are_rejected(): void
    {
        foreach (["Ana\u{0007}", "Ana\nMaria", "Ana\u{202E}lim", "Ana\u{2066}x"] as $index => $name) {
            $this->api('POST', '/api/v1/auth/register', $this->validRegistration([
                'first_name' => $name,
                'email' => "control{$index}@example.com",
            ]))->assertUnprocessable()->assertJsonPath('errors.first_name', ['Remove unsupported characters from your first name.']);
        }

        $this->api('POST', '/api/v1/auth/register', $this->validRegistration([
            'last_name' => "Cruz\u{202D}",
        ]))->assertUnprocessable()->assertJsonPath('errors.last_name', ['Remove unsupported characters from your last name.']);

        $this->assertSame(0, User::count());
    }

    public function test_extra_fields_are_ignored(): void
    {
        $this->api('POST', '/api/v1/auth/register', $this->validRegistration([
            'id' => 999,
            'status' => 'suspended',
            'email_verified_at' => '2026-01-01 00:00:00',
            'remember_token' => 'attacker-token',
            'remember_expires_at' => '2099-01-01 00:00:00',
            'acceptTerms' => true,
            'role' => 'admin',
        ]))->assertCreated();

        $user = User::first();
        $this->assertNotSame(999, $user->id);
        $this->assertSame('active', $user->status);
        $this->assertNull($user->email_verified_at);
        $this->assertNotSame('attacker-token', $user->remember_token);
        $this->assertNull($user->remember_expires_at);
    }

    public function test_a_failure_while_creating_the_profile_rolls_back_the_account(): void
    {
        UserProfile::creating(function () {
            throw new RuntimeException('simulated failure');
        });

        $this->api('POST', '/api/v1/auth/register', $this->validRegistration())
            ->assertStatus(500)
            ->assertExactJson(['message' => 'Something went wrong. Please try again.']);

        $this->assertSame(0, User::count());
        $this->assertSame(0, UserProfile::count());
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_confirmation_and_terms_are_never_persisted(): void
    {
        $this->api('POST', '/api/v1/auth/register', $this->validRegistration(['acceptTerms' => true]))->assertCreated();

        $this->assertEqualsCanonicalizing(
            ['id', 'email', 'email_verified_at', 'password', 'status', 'remember_token', 'remember_expires_at', 'created_at', 'updated_at'],
            array_keys((array) DB::table('users')->first()),
        );
        // Increment 3 added five optional personal columns (data-model.md); registration never fills them.
        $optional = ['middle_name', 'suffix', 'display_name', 'bio', 'mobile_number'];
        $profile = (array) DB::table('user_profiles')->first();
        $this->assertEqualsCanonicalizing(
            ['id', 'user_id', 'first_name', 'last_name', 'created_at', 'updated_at', ...$optional],
            array_keys($profile),
        );
        foreach ($optional as $column) {
            $this->assertNull($profile[$column], $column);
        }

        $everything = json_encode([DB::table('users')->get(), DB::table('user_profiles')->get(), DB::table('sessions')->get()]);
        $this->assertStringNotContainsString(self::PASSWORD, $everything);
    }
}
