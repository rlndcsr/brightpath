<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\EnsureRememberedLoginIsCurrent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\TestCase;

/**
 * US5 (TR-011; FR-058, FR-060; OD-1): Remember Me is bounded to 30 days on the server, never extended,
 * revocable, overridden by suspension, and never affects ordinary sessions.
 */
class RememberMeTest extends TestCase
{
    use InteractsWithAuthApi, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->makeUser(['email' => 'ana.reyes@example.com']);
    }

    /** Sign in with Remember Me, then keep only the recaller cookie (a new browser session). */
    private function rememberedBrowser(): void
    {
        $this->signIn('ana.reyes@example.com', self::PASSWORD, true)->assertOk();
        $this->assertArrayHasKey($this->recallerCookieName(), $this->jar);
        $this->dropCookie($this->sessionCookieName());
    }

    public function test_no_recaller_cookie_without_remember(): void
    {
        $response = $this->signIn('ana.reyes@example.com');

        $response->assertOk();
        $this->assertNull($response->getCookie($this->recallerCookieName(), false));
        $this->assertNull($this->user->fresh()->remember_expires_at);
    }

    public function test_remember_sets_an_http_only_cookie_of_at_most_thirty_days_and_a_server_bound(): void
    {
        $response = $this->signIn('ana.reyes@example.com', self::PASSWORD, true);

        $cookie = $response->getCookie($this->recallerCookieName(), false);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertLessThanOrEqual(now()->addDays(30)->getTimestamp() + 5, $cookie->getExpiresTime());
        $this->assertGreaterThan(now()->addDays(29)->getTimestamp(), $cookie->getExpiresTime());

        $expires = $this->user->fresh()->remember_expires_at;
        $this->assertNotNull($expires);
        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), $expires->getTimestamp(), 5);
    }

    public function test_a_second_remembered_sign_in_does_not_extend_the_bound(): void
    {
        $this->signIn('ana.reyes@example.com', self::PASSWORD, true)->assertOk();
        $first = $this->user->fresh();

        $this->travel(5)->days();
        $this->jar = [];
        $this->signIn('ana.reyes@example.com', self::PASSWORD, true)->assertOk();
        $second = $this->user->fresh();

        $this->assertSame($first->remember_expires_at->getTimestamp(), $second->remember_expires_at->getTimestamp());
        $this->assertSame($first->remember_token, $second->remember_token);
    }

    public function test_the_recaller_alone_authenticates_before_expiry_and_marks_the_session(): void
    {
        $this->rememberedBrowser();

        $this->api('GET', '/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $this->user->id);

        $session = DB::table('sessions')->where('id', $this->jar[$this->sessionCookieName()])->first();
        $this->assertNotNull($session);
        $payload = json_decode(base64_decode($session->payload), true);
        $this->assertSame(
            $this->user->fresh()->remember_expires_at->getTimestamp(),
            Arr::get($payload, EnsureRememberedLoginIsCurrent::SESSION_KEY),
        );
    }

    public function test_boundary_valid_just_before_thirty_days(): void
    {
        $this->rememberedBrowser();

        $this->travel(30 * 24 * 60 - 60)->minutes();
        $this->api('GET', '/api/v1/auth/me')->assertOk();
    }

    public function test_after_expiry_the_recaller_is_refused_and_revoked(): void
    {
        $this->rememberedBrowser();
        $tokenBefore = $this->user->fresh()->remember_token;

        $this->travel(30 * 24 * 60 + 1)->minutes();
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();

        $user = $this->user->fresh();
        $this->assertNotSame($tokenBefore, $user->remember_token);
        $this->assertNull($user->remember_expires_at);
    }

    public function test_thirty_one_days_later_the_same_request_is_refused(): void
    {
        $this->rememberedBrowser();

        $this->travel(31)->days();
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
        $this->assertNull($this->user->fresh()->remember_expires_at);
    }

    public function test_a_session_restored_from_the_recaller_is_ended_after_expiry(): void
    {
        $this->rememberedBrowser();
        $this->api('GET', '/api/v1/auth/me')->assertOk();

        // The browser now holds a remember-derived session; keep only that session cookie.
        $this->dropCookie($this->recallerCookieName());
        $this->api('GET', '/api/v1/auth/me')->assertOk();

        $this->travel(30)->days();
        $this->travel(2)->minutes();
        // Keep the session alive for the test by refreshing last_activity (sessions idle out after 120 minutes).
        DB::table('sessions')->update(['last_activity' => now()->getTimestamp()]);

        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_an_ordinary_session_is_never_affected_by_the_remember_check(): void
    {
        $this->signIn('ana.reyes@example.com')->assertOk();
        $this->assertNull($this->user->fresh()->remember_expires_at);

        for ($i = 0; $i < 3; $i++) {
            $this->travel(30)->minutes();
            $this->api('GET', '/api/v1/auth/me')->assertOk();
        }
    }

    public function test_an_expired_recaller_on_login_does_not_cause_409_and_sign_in_proceeds(): void
    {
        $this->rememberedBrowser();
        $this->travel(31)->days();

        $this->signIn('ana.reyes@example.com')->assertOk();
    }

    public function test_after_expiry_a_new_remembered_sign_in_issues_a_new_token_and_the_old_cookie_stays_invalid(): void
    {
        $this->rememberedBrowser();
        $oldRecaller = $this->jar[$this->recallerCookieName()];
        $oldToken = $this->user->fresh()->remember_token;

        $this->travel(31)->days();
        $this->jar = [];
        $this->signIn('ana.reyes@example.com', self::PASSWORD, true)->assertOk();

        $user = $this->user->fresh();
        $this->assertNotSame($oldToken, $user->remember_token);
        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), $user->remember_expires_at->getTimestamp(), 5);

        $this->jar = [$this->recallerCookieName() => $oldRecaller];
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_a_recaller_without_a_server_bound_is_refused(): void
    {
        $this->rememberedBrowser();
        DB::table('users')->where('id', $this->user->id)->update(['remember_expires_at' => null]);

        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_a_suspended_account_presenting_a_valid_recaller_is_refused_and_revoked(): void
    {
        $this->rememberedBrowser();
        $tokenBefore = $this->user->fresh()->remember_token;
        DB::table('users')->where('id', $this->user->id)->update(['status' => 'suspended']);

        $this->api('GET', '/api/v1/auth/me')
            ->assertForbidden()
            ->assertExactJson(['message' => "This account can't be used right now."]);

        $user = $this->user->fresh();
        $this->assertNotSame($tokenBefore, $user->remember_token);
        $this->assertNull($user->remember_expires_at);
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_a_new_remembered_sign_in_after_sign_out_never_revives_the_old_cookie(): void
    {
        $this->signIn('ana.reyes@example.com', self::PASSWORD, true)->assertOk();
        $oldRecaller = $this->jar[$this->recallerCookieName()];
        $this->api('POST', '/api/v1/auth/logout')->assertOk();

        $this->jar = [];
        $this->signIn('ana.reyes@example.com', self::PASSWORD, true)->assertOk();
        $newRecaller = $this->jar[$this->recallerCookieName()];
        $this->assertNotSame($oldRecaller, $newRecaller);

        $this->jar = [$this->recallerCookieName() => $oldRecaller];
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();

        $this->jar = [$this->recallerCookieName() => $newRecaller];
        $this->api('GET', '/api/v1/auth/me')->assertOk();
    }

    public function test_reactivating_an_account_does_not_revive_a_recaller_revoked_by_suspension(): void
    {
        $this->rememberedBrowser();
        $recaller = $this->jar[$this->recallerCookieName()];
        DB::table('users')->where('id', $this->user->id)->update(['status' => 'suspended']);
        $this->api('GET', '/api/v1/auth/me')->assertForbidden();

        DB::table('users')->where('id', $this->user->id)->update(['status' => 'active']);
        $this->jar = [$this->recallerCookieName() => $recaller];

        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    /**
     * Accepted limitation (OD-1, plan.md): one remember token per account, so Sign Out on one device also ends
     * remembered sign-in on the others. Devices share the original bound, which is never extended.
     */
    public function test_sign_out_on_one_device_revokes_remembered_sign_in_on_another(): void
    {
        $this->signIn('ana.reyes@example.com', self::PASSWORD, true)->assertOk();
        $deviceA = $this->jar[$this->recallerCookieName()];

        $this->jar = [];
        $this->signIn('ana.reyes@example.com', self::PASSWORD, true)->assertOk();
        $deviceB = $this->jar;

        $this->jar = [$this->recallerCookieName() => $deviceA];
        $this->api('GET', '/api/v1/auth/me')->assertOk();

        $this->jar = $deviceB;
        $this->api('POST', '/api/v1/auth/logout')->assertOk();

        $this->jar = [$this->recallerCookieName() => $deviceA];
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_sign_out_revokes_remembered_sign_in(): void
    {
        $this->signIn('ana.reyes@example.com', self::PASSWORD, true)->assertOk();
        $recaller = $this->jar[$this->recallerCookieName()];

        $this->api('POST', '/api/v1/auth/logout')->assertOk();

        $this->jar = [$this->recallerCookieName() => $recaller];
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
        $this->assertNull($this->user->fresh()->remember_expires_at);
    }
}
