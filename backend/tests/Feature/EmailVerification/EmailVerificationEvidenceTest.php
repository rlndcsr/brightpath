<?php

namespace Tests\Feature\EmailVerification;

use App\EmailVerification\EmailVerificationEvidence;
use App\EmailVerification\VerificationToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Verification evidence (T006; PD-D, research R14, SPR-011): holds() is true only when users.email_verified_at is set
 * AND a consumed row exists whose email_hash is the hash of the account's current email.
 */
class EmailVerificationEvidenceTest extends TestCase
{
    use RefreshDatabase;

    private function consumedRow(User $user, string $email): void
    {
        DB::table('email_verifications')->insert([
            'user_id' => $user->id, 'email_hash' => VerificationToken::emailHash($email), 'token_hash' => null,
            'status' => 'sent', 'requested_at' => now()->subMinutes(10), 'expires_at' => now()->addMinutes(50),
            'sent_at' => now()->subMinutes(10), 'consumed_at' => now()->subMinutes(5),
        ]);
    }

    public function test_holds_for_a_verified_account_with_a_consumed_row_for_its_current_address(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.test', 'email_verified_at' => now()]);
        $this->consumedRow($user, 'ana@example.test');

        $this->assertTrue(EmailVerificationEvidence::holds($user->fresh()));
    }

    public function test_a_manual_verified_timestamp_without_a_consumed_row_is_not_evidence(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->assertFalse(EmailVerificationEvidence::holds($user->fresh()));
    }

    public function test_a_consumed_row_without_a_verified_timestamp_is_not_evidence(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.test', 'email_verified_at' => null]);
        $this->consumedRow($user, 'ana@example.test');

        $this->assertFalse(EmailVerificationEvidence::holds($user->fresh()));
    }

    public function test_a_consumed_row_of_a_former_address_is_not_evidence(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.test', 'email_verified_at' => now()]);
        $this->consumedRow($user, 'ana@example.test');
        // Feature 003 has no email change path; the test changes the stored fixture directly.
        DB::table('users')->where('id', $user->id)->update(['email' => 'ana.new@example.test']);

        $this->assertFalse(EmailVerificationEvidence::holds($user->fresh()));
    }

    public function test_another_accounts_consumed_row_is_not_evidence(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.test', 'email_verified_at' => now()]);
        $other = User::factory()->create(['email' => 'ben@example.test', 'email_verified_at' => now()]);
        // A row of the other account even carrying this account's address hash never counts.
        $this->consumedRow($other, 'ana@example.test');

        $this->assertFalse(EmailVerificationEvidence::holds($user->fresh()));
    }

    public function test_unconsumed_rows_are_not_evidence(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.test', 'email_verified_at' => now()]);
        foreach (['sent', 'pending', 'failed'] as $status) {
            DB::table('email_verifications')->insert([
                'user_id' => $user->id, 'email_hash' => VerificationToken::emailHash('ana@example.test'),
                'token_hash' => null, 'status' => $status, 'requested_at' => now(), 'expires_at' => now()->addHour(),
            ]);
        }

        $this->assertFalse(EmailVerificationEvidence::holds($user->fresh()));
    }

    public function test_it_reads_the_stored_values_not_a_stale_in_memory_model(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.test', 'email_verified_at' => now()]);
        $this->consumedRow($user, 'ana@example.test');
        $stale = $user->fresh();
        DB::table('users')->where('id', $user->id)->update(['email_verified_at' => null]);

        $this->assertFalse(EmailVerificationEvidence::holds($stale));
    }
}
