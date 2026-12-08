<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\TestCase;

/**
 * US6 (TR-012; FR-043, FR-060, FR-079): status is enforced on every request and fails closed.
 */
class AccountStatusTest extends TestCase
{
    use InteractsWithAuthApi, RefreshDatabase;

    public function test_a_user_suspended_while_signed_in_loses_the_session_and_remember_me(): void
    {
        $user = $this->makeUser(['email' => 'ana.reyes@example.com']);
        $this->signIn('ana.reyes@example.com', self::PASSWORD, true)->assertOk();
        $token = $user->fresh()->remember_token;

        DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);

        $this->api('GET', '/api/v1/auth/me')
            ->assertForbidden()
            ->assertExactJson(['message' => "This account can't be used right now."]);

        $fresh = $user->fresh();
        $this->assertNotSame($token, $fresh->remember_token);
        $this->assertNull($fresh->remember_expires_at);
        $this->assertArrayNotHasKey($this->recallerCookieName(), $this->jar);

        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_an_unknown_stored_status_fails_closed(): void
    {
        $user = $this->makeUser(['email' => 'ana.reyes@example.com']);
        $this->signIn('ana.reyes@example.com')->assertOk();

        DB::table('users')->where('id', $user->id)->update(['status' => 'deleted']);

        $this->api('GET', '/api/v1/auth/me')->assertForbidden();
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    /**
     * Sign Out needs an authenticated session, not an active account: a restricted account can always end its
     * own authentication, and gets an honest success (FR-061; final review 2026-12-08).
     */
    public function test_sign_out_by_a_restricted_account_succeeds_and_revokes_everything(): void
    {
        $user = $this->makeUser(['email' => 'ana.reyes@example.com']);
        $this->signIn('ana.reyes@example.com', self::PASSWORD, true)->assertOk();
        $recaller = $this->jar[$this->recallerCookieName()];
        $tokenBefore = $user->fresh()->remember_token;
        DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);

        $this->api('POST', '/api/v1/auth/logout')
            ->assertOk()
            ->assertExactJson(['message' => "You've been signed out."]);

        $fresh = $user->fresh();
        $this->assertNotSame($tokenBefore, $fresh->remember_token);
        $this->assertNull($fresh->remember_expires_at);
        $this->assertArrayNotHasKey($this->recallerCookieName(), $this->jar);
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();

        $this->jar = [$this->recallerCookieName() => $recaller];
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    /**
     * A restricted account's session never answers 409 on guest-only endpoints: it is ended, and the request
     * continues as a guest. Its own correct credentials are then refused with 403 and no session.
     */
    public function test_a_restricted_session_is_ended_on_guest_only_endpoints_instead_of_409(): void
    {
        $user = $this->makeUser(['email' => 'ana.reyes@example.com']);
        $this->signIn('ana.reyes@example.com')->assertOk();
        DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);

        $this->signIn('ana.reyes@example.com')
            ->assertForbidden()
            ->assertExactJson(['message' => "This account can't be used to sign in right now."]);

        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    /**
     * A restricted account holding only a still-valid Remember Me cookie is not restored on guest-only endpoints:
     * the credential is revoked, and another (active) account can sign in from the same browser.
     */
    public function test_a_restricted_account_with_a_valid_recaller_is_revoked_on_guest_only_endpoints(): void
    {
        $user = $this->makeUser(['email' => 'ana.reyes@example.com']);
        $this->makeUser(['email' => 'ben.cruz@example.com']);
        $this->signIn('ana.reyes@example.com', self::PASSWORD, true)->assertOk();
        $recaller = $this->jar[$this->recallerCookieName()];
        $this->dropCookie($this->sessionCookieName());
        DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);

        $this->signIn('ben.cruz@example.com')->assertOk()->assertJsonPath('data.email', 'ben.cruz@example.com');

        $fresh = $user->fresh();
        $this->assertNull($fresh->remember_expires_at);
        $this->jar = [$this->recallerCookieName() => $recaller];
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_registration_proceeds_after_a_restricted_session_is_ended(): void
    {
        $user = $this->makeUser(['email' => 'ana.reyes@example.com']);
        $this->signIn('ana.reyes@example.com')->assertOk();
        DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);
        $this->enableRegistration();

        $this->api('POST', '/api/v1/auth/register', $this->validRegistration(['email' => 'new.learner@example.com']))
            ->assertCreated()
            ->assertJsonPath('data.email', 'new.learner@example.com');
    }

    public function test_an_active_signed_in_account_still_gets_409_on_guest_only_endpoints(): void
    {
        $this->makeUser(['email' => 'ana.reyes@example.com']);
        $this->signIn('ana.reyes@example.com', self::PASSWORD, true)->assertOk();
        $this->dropCookie($this->sessionCookieName());

        // Restored from the recaller alone: still an active, authenticated account.
        $this->signIn('ana.reyes@example.com')->assertStatus(409);
    }

    public function test_an_unverified_active_user_can_use_the_dashboard_data_only(): void
    {
        $user = $this->makeUser(['email' => 'ana.reyes@example.com', 'email_verified_at' => null]);
        $this->signIn('ana.reyes@example.com')->assertOk();

        $this->api('GET', '/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email_verified_at', null)
            ->assertJsonPath('data.id', $user->id);

        // No other authenticated capability exists (RouteInventoryTest asserts the full route list).
        $this->api('GET', '/api/v1/bookings')->assertNotFound();
        $this->api('GET', '/api/v1/auth/users')->assertNotFound();
    }
}
