<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\TestCase;

/**
 * US4 (TR-010, FR-049): 12-128 Unicode characters, blocklist, confirmation, and no trimming.
 */
class PasswordPolicyTest extends TestCase
{
    use InteractsWithAuthApi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableRegistration();
    }

    private function register(string $password, ?string $confirmation = null, string $email = 'policy@example.com')
    {
        $this->jar = [];
        // These cases exercise validation, not the 5-per-minute registration limit (tested separately).
        RateLimiter::clear(md5('register'.'register|127.0.0.1'));

        return $this->api('POST', '/api/v1/auth/register', $this->validRegistration([
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $confirmation ?? $password,
        ]));
    }

    public function test_length_boundaries_are_counted_in_code_points(): void
    {
        $this->register('Abcdefgh-1x')->assertUnprocessable()->assertJsonPath('errors.password', ['Use at least 12 characters.']);
        $this->register('Abcdefgh-12x', null, 'twelve@example.com')->assertCreated();
        $this->register(str_repeat('Zq9-', 32), null, 'max@example.com')->assertCreated();
        $this->register(str_repeat('Zq9-', 32).'x', null, 'over@example.com')
            ->assertUnprocessable()->assertJsonPath('errors.password', ['Use 128 characters or fewer.']);

        // 128 multibyte characters (256 bytes) are accepted; 11 multibyte characters are too short.
        $this->register(str_repeat('ñ', 127).'z', null, 'multibyte@example.com')->assertCreated();
        $this->register(str_repeat('ñ', 11), null, 'short-multibyte@example.com')
            ->assertUnprocessable()->assertJsonPath('errors.password', ['Use at least 12 characters.']);
    }

    public function test_a_confirmation_mismatch_is_rejected(): void
    {
        $this->register('Fictional-Pass-2026!', 'Fictional-Pass-2026?')
            ->assertUnprocessable()
            ->assertJsonPath('errors.password', ["Passwords don't match. Enter the same password in both fields."]);

        $this->assertSame(0, User::count());
    }

    public function test_a_blocklisted_password_is_rejected(): void
    {
        $this->register('Password1234')
            ->assertUnprocessable()
            ->assertJsonPath('errors.password', ['This password is too common. Choose a less common password.']);

        $this->assertSame(0, User::count());
    }

    public function test_a_passphrase_with_spaces_and_unicode_is_accepted(): void
    {
        $this->register('kumain ng mañana sa bahay')->assertCreated();
    }

    public function test_surrounding_whitespace_is_preserved(): void
    {
        $this->register('  correct horse battery  ')->assertCreated();

        $this->jar = [];
        $this->signIn('policy@example.com', 'correct horse battery')->assertUnauthorized();

        $this->jar = [];
        $this->signIn('policy@example.com', '  correct horse battery  ')->assertOk();
    }
}
