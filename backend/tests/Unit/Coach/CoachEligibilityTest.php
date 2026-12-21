<?php

namespace Tests\Unit\Coach;

use App\Coach\CoachEligibility;
use App\Enums\ActivationBasis;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * Coach eligibility (research R7; TR-008 domain level, TR-031; FR-008 to FR-011, FR-104).
 *
 * The development exception needs ALL of: environment exactly "local", the flag exactly true, an active account,
 * and an allowlisted email on a reserved fictional domain. The production path is never satisfied in Feature 002.
 * Accounts are made in memory (fictional, never persisted); eligibility reads only the given account.
 *
 * Feature 003 (research R14, PD-E; FR-046, FR-048, FR-049, FR-061, SPR-010, SPR-011; TR-015, TR-016): the standard
 * rules (an active account with current-email verification evidence) are defined once in meetsStandardRules(); the
 * local standard path adds only its temporary safeguard (environment exactly "local" and its own setting exactly
 * true). The standard tests persist their accounts, because the evidence is read from the database.
 */
class CoachEligibilityTest extends TestCase
{
    use InteractsWithCoach, RefreshDatabase;

    private function account(string $email = 'coach-a@example.com', array $attributes = []): User
    {
        return User::factory()->make(array_merge(['email' => $email], $attributes));
    }

    private function eligibility(): CoachEligibility
    {
        return app(CoachEligibility::class);
    }

    private function profile(mixed $basis): CoachProfile
    {
        $profile = new CoachProfile;
        $profile->setRawAttributes(['activation_basis' => $basis instanceof ActivationBasis ? $basis->value : $basis]);

        return $profile;
    }

    public function test_all_four_conditions_make_the_account_eligible_on_the_development_path(): void
    {
        $user = $this->account();
        $this->enableCoachActivation($user);

        $this->assertTrue($this->eligibility()->developmentPathSatisfied($user));
        $this->assertTrue($this->eligibility()->isEligible($user));
        $this->assertSame(ActivationBasis::Development, $this->eligibility()->activationBasisFor($user));
    }

    public function test_the_committed_test_defaults_deny(): void
    {
        $user = $this->account();

        $this->assertFalse(config('brightpath.dev_coach_activation'));
        $this->assertSame('', config('brightpath.dev_coach_accounts'));
        $this->assertFalse($this->eligibility()->isEligible($user));
        $this->assertNull($this->eligibility()->activationBasisFor($user));
    }

    public function test_a_non_local_environment_denies(): void
    {
        $user = $this->account();
        $this->enableCoachActivation($user);

        foreach (['production', 'staging', 'testing'] as $environment) {
            $this->setEnvironment($environment);
            $this->assertFalse($this->eligibility()->isEligible($user), $environment);
            $this->assertNull($this->eligibility()->activationBasisFor($user), $environment);
        }
    }

    public function test_the_environment_must_be_exactly_local(): void
    {
        $user = $this->account();
        $this->enableCoachActivation($user);

        foreach (['Local', 'LOCAL', 'local ', ' local', 'local-dev', 'localhost', 'loc*', ''] as $environment) {
            $this->app['env'] = $environment;
            $this->assertFalse($this->eligibility()->isEligible($user), var_export($environment, true));
        }
    }

    public function test_the_flag_off_denies(): void
    {
        $user = $this->account();
        $this->enableCoachActivation($user);
        $this->disableCoachActivationFlag();

        $this->assertFalse($this->eligibility()->isEligible($user));
    }

    public function test_the_flag_must_be_exactly_boolean_true(): void
    {
        $user = $this->account();
        $this->enableCoachActivation($user);

        foreach (['true', '1', 1, 'yes', 'on', null] as $value) {
            config(['brightpath.dev_coach_activation' => $value]);
            $this->assertFalse($this->eligibility()->isEligible($user), var_export($value, true));
        }
    }

    public function test_an_inactive_account_is_denied(): void
    {
        $user = $this->account('coach-b@example.com', ['status' => 'suspended']);
        $this->enableCoachActivation($user);

        $this->assertFalse($this->eligibility()->isEligible($user));
    }

    public function test_an_unknown_account_status_fails_closed(): void
    {
        $user = $this->account('coach-c@example.com', ['status' => 'unknown']);
        $this->enableCoachActivation($user);

        $this->assertFalse($this->eligibility()->isEligible($user));
    }

    public function test_an_account_missing_from_the_allowlist_is_denied(): void
    {
        $listed = $this->account('coach-a@example.com');
        $unlisted = $this->account('coach-z@example.com');
        $this->enableCoachActivation($listed);

        $this->assertTrue($this->eligibility()->isEligible($listed));
        $this->assertFalse($this->eligibility()->isEligible($unlisted));
    }

    public function test_an_account_removed_from_the_allowlist_is_denied(): void
    {
        $user = $this->account();
        $this->enableCoachActivation($user);
        $this->removeFromCoachAllowlist($user);

        $this->assertFalse($this->eligibility()->isEligible($user));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function realLookingEmails(): array
    {
        return [
            'webmail' => ['fictional-coach@gmail.com'],
            'company' => ['fictional-coach@brightpath.ph'],
            'country code example' => ['coach@example.com.ph'],
            'lookalike' => ['coach@example.co'],
            'prefix lookalike' => ['coach@notexample.com'],
            'reserved name as a subdomain' => ['coach@example.com.attacker.org'],
            'subdomain of a reserved name' => ['coach@mail.example.com'],
            'bare reserved tld' => ['coach@test'],
            'tld-like suffix without a dot' => ['coach@latest'],
            'reserved word inside a label' => ['coach@contest.com'],
            'invalid suffix inside a label' => ['coach@notinvalid'],
            'trailing dot' => ['coach@example.com.'],
            'no domain' => ['coach-example.com'],
        ];
    }

    #[DataProvider('realLookingEmails')]
    public function test_an_allowlisted_email_on_a_non_reserved_domain_is_denied(string $email): void
    {
        $user = $this->account($email);
        $this->enableCoachActivation($user);

        $this->assertFalse(CoachEligibility::isReservedFictionalEmail($email));
        $this->assertFalse($this->eligibility()->isEligible($user));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function reservedEmails(): array
    {
        return [
            'example.com' => ['coach@example.com'],
            'example.net' => ['coach@example.net'],
            'example.org' => ['coach@example.org'],
            '.test' => ['coach@brightpath.test'],
            '.example' => ['coach@brightpath.example'],
            '.invalid' => ['coach@brightpath.invalid'],
            'mixed case' => ['Coach@Example.COM'],
            'nested .test' => ['coach@dev.brightpath.test'],
        ];
    }

    #[DataProvider('reservedEmails')]
    public function test_an_allowlisted_email_on_a_reserved_domain_is_eligible(string $email): void
    {
        $user = $this->account($email);
        $this->enableCoachActivation($user);

        $this->assertTrue(CoachEligibility::isReservedFictionalEmail($email));
        $this->assertTrue($this->eligibility()->isEligible($user));
    }

    public function test_the_allowlist_is_comma_separated_trimmed_and_case_insensitive(): void
    {
        $this->enableCoachActivation();
        config(['brightpath.dev_coach_accounts' => ' Other@Example.com , ,COACH-A@EXAMPLE.COM ,']);

        $this->assertTrue($this->eligibility()->isEligible($this->account('coach-a@example.com')));
        $this->assertTrue($this->eligibility()->isEligible($this->account('other@example.com')));
        $this->assertFalse($this->eligibility()->isEligible($this->account('coach-a@example.net')));
    }

    public function test_the_allowlist_matches_whole_addresses_only(): void
    {
        $this->enableCoachActivation();
        config(['brightpath.dev_coach_accounts' => 'coach-a@example.com']);

        $this->assertFalse($this->eligibility()->isEligible($this->account('a@example.com')));
        $this->assertFalse($this->eligibility()->isEligible($this->account('coach-a@example.co')));
        $this->assertFalse($this->eligibility()->isEligible($this->account('xcoach-a@example.com')));
    }

    public function test_a_non_string_allowlist_fails_closed(): void
    {
        $user = $this->account();
        $this->enableCoachActivation();

        foreach ([null, ['coach-a@example.com'], true, 1] as $value) {
            config(['brightpath.dev_coach_accounts' => $value]);
            $this->assertFalse($this->eligibility()->isEligible($user), var_export($value, true));
        }
    }

    public function test_the_production_path_is_never_satisfied(): void
    {
        $unverified = $this->account('coach-a@example.com');
        $verified = $this->account('coach-b@example.com', ['email_verified_at' => now()]);

        foreach (['production', 'local'] as $environment) {
            $this->setEnvironment($environment);
            config(['brightpath.dev_coach_activation' => true]);

            $this->assertFalse($this->eligibility()->productionPathSatisfied($unverified));
            $this->assertFalse($this->eligibility()->productionPathSatisfied($verified));
        }
    }

    public function test_a_verified_email_without_the_development_path_is_denied(): void
    {
        $user = $this->account('coach-a@example.com', ['email_verified_at' => now()]);
        $this->setEnvironment('production');

        $this->assertFalse($this->eligibility()->isEligible($user));
        $this->assertNull($this->eligibility()->activationBasisFor($user));
    }

    public function test_a_verified_email_does_not_change_the_development_decision(): void
    {
        $unverified = $this->account('coach-a@example.com');
        $verified = $this->account('coach-b@example.com', ['email_verified_at' => now()]);
        $this->enableCoachActivation($unverified, $verified);

        $this->assertTrue($this->eligibility()->isEligible($verified));
        $this->assertSame(ActivationBasis::Development, $this->eligibility()->activationBasisFor($verified));

        $this->disableCoachActivationFlag();
        $this->assertFalse($this->eligibility()->isEligible($unverified));
        $this->assertFalse($this->eligibility()->isEligible($verified));
    }

    public function test_a_development_profile_follows_the_development_path(): void
    {
        $user = $this->account();
        $profile = $this->profile(ActivationBasis::Development);

        $this->assertFalse($this->eligibility()->isEligible($user, $profile));

        $this->enableCoachActivation($user);
        $this->assertTrue($this->eligibility()->isEligible($user, $profile));

        $this->disableCoachActivationFlag();
        $this->assertFalse($this->eligibility()->isEligible($user, $profile));
    }

    public function test_a_development_profile_never_passes_by_email_verification(): void
    {
        $user = $this->account('coach-a@example.com', ['email_verified_at' => now()]);
        $profile = $this->profile(ActivationBasis::Development);
        $this->setEnvironment('production');
        config(['brightpath.dev_coach_activation' => true]);
        $this->allowlistForCoachActivation($user->email);

        $this->assertFalse($this->eligibility()->isEligible($user, $profile));
    }

    public function test_a_production_profile_uses_the_production_path_and_is_never_eligible(): void
    {
        $user = $this->account('coach-a@example.com', ['email_verified_at' => now()]);
        $this->enableCoachActivation($user);

        $this->assertFalse($this->eligibility()->isEligible($user, $this->profile(ActivationBasis::Production)));
    }

    public function test_an_unknown_activation_basis_fails_closed(): void
    {
        $user = $this->account();
        $this->enableCoachActivation($user);

        foreach (['legacy', '', null] as $basis) {
            $this->assertFalse($this->eligibility()->isEligible($user, $this->profile($basis)), var_export($basis, true));
        }
    }

    public function test_eligibility_reads_only_the_given_account_and_never_writes(): void
    {
        $listed = $this->account('coach-a@example.com');
        $this->enableCoachActivation($listed);
        $before = $listed->getAttributes();

        // The same account as another (e.g. freshly locked) instance with a changed email: the given row decides.
        $changed = $this->account('coach-changed@example.com');
        $changed->id = $listed->id;

        $this->assertTrue($this->eligibility()->isEligible($listed));
        $this->assertSame(ActivationBasis::Development, $this->eligibility()->activationBasisFor($listed));
        $this->assertFalse($this->eligibility()->isEligible($changed));

        $this->assertSame($before, $listed->getAttributes());
        $this->assertNull($listed->email_verified_at);
        $this->assertFalse($listed->exists);
    }

    // ─── Feature 003: standard rules and the local standard path ──────────────

    private function standardAccount(string $email = 'standard.coach@example.com', array $attributes = []): User
    {
        return $this->giveVerificationEvidence($this->makeCoachAccount(array_merge(['email' => $email], $attributes)));
    }

    public function test_the_standard_rules_are_an_active_account_with_current_email_evidence(): void
    {
        $verified = $this->standardAccount();
        $unverified = $this->makeCoachAccount(['email' => 'unverified.coach@example.com']);

        // The business rules do not depend on the environment or any setting (FR-061): reusable for production.
        $this->assertTrue($this->eligibility()->meetsStandardRules($verified));
        $this->assertFalse($this->eligibility()->meetsStandardRules($unverified));
        $this->setEnvironment('production');
        $this->assertTrue($this->eligibility()->meetsStandardRules($verified));
    }

    public function test_the_local_standard_path_admits_a_verified_active_account_with_basis_local_standard(): void
    {
        $user = $this->standardAccount();
        $this->enableLocalStandardActivation();

        $this->assertTrue($this->eligibility()->localStandardPathSatisfied($user));
        $this->assertTrue($this->eligibility()->isEligible($user));
        $this->assertSame(ActivationBasis::LocalStandard, $this->eligibility()->activationBasisFor($user));
        $this->assertFalse($this->eligibility()->developmentPathSatisfied($user), 'No designation is involved.');
    }

    public function test_the_standard_path_needs_no_designation_and_no_reserved_domain(): void
    {
        $user = $this->standardAccount('standard.coach@gmail.com');
        $this->enableLocalStandardActivation();

        $this->assertSame(ActivationBasis::LocalStandard, $this->eligibility()->activationBasisFor($user));
    }

    public function test_the_committed_test_default_keeps_the_local_standard_path_off(): void
    {
        $user = $this->standardAccount();
        $this->setEnvironment('local');

        $this->assertFalse(config('brightpath.local_standard_coach_activation'));
        $this->assertFalse($this->eligibility()->localStandardPathSatisfied($user));
        $this->assertNull($this->eligibility()->activationBasisFor($user));
    }

    public function test_the_local_standard_setting_must_be_exactly_boolean_true(): void
    {
        $user = $this->standardAccount();
        $this->enableLocalStandardActivation();

        foreach (['true', 1, '1', 'yes', null] as $value) {
            config(['brightpath.local_standard_coach_activation' => $value]);
            $this->assertFalse($this->eligibility()->localStandardPathSatisfied($user), var_export($value, true));
        }
    }

    public function test_non_local_environments_deny_the_standard_path_with_the_setting_on_so_there_is_no_test_bypass(): void
    {
        $user = $this->standardAccount();
        $this->enableLocalStandardActivation();
        config(['brightpath.dev_coach_activation' => true]);

        foreach (['testing', 'staging', 'production', 'Local', 'local '] as $environment) {
            $this->app['env'] = $environment;
            $this->assertFalse($this->eligibility()->localStandardPathSatisfied($user), $environment);
            $this->assertNull($this->eligibility()->activationBasisFor($user), $environment);
        }
    }

    public function test_the_standard_path_denies_an_unverified_account(): void
    {
        $user = $this->makeCoachAccount(['email' => 'unverified.coach@example.com']);
        $this->enableLocalStandardActivation();

        $this->assertFalse($this->eligibility()->isEligible($user));
    }

    public function test_a_manual_verified_timestamp_without_evidence_does_not_satisfy_the_standard_path(): void
    {
        $user = $this->makeCoachAccount(['email' => 'manual.coach@example.com', 'email_verified_at' => now()]);
        $this->enableLocalStandardActivation();

        $this->assertNotNull($user->email_verified_at);
        $this->assertFalse($this->eligibility()->isEligible($user));
    }

    public function test_evidence_of_a_former_address_does_not_satisfy_the_standard_path(): void
    {
        $user = $this->standardAccount('former.coach@example.com');
        // Feature 003 has no email change path; the test changes the stored fixture directly.
        DB::table('users')->where('id', $user->id)->update(['email' => 'current.coach@example.com']);
        $this->enableLocalStandardActivation();

        $this->assertFalse($this->eligibility()->isEligible($user->fresh()));
    }

    public function test_a_non_active_or_unknown_account_status_denies_the_standard_path(): void
    {
        $this->enableLocalStandardActivation();

        foreach (['suspended', 'deactivated', 'unknown'] as $status) {
            $user = $this->standardAccount("{$status}.coach@example.com");
            DB::table('users')->where('id', $user->id)->update(['status' => $status]);

            $this->assertFalse($this->eligibility()->isEligible($user->fresh()), $status);
        }
    }

    public function test_the_fictional_path_takes_precedence_when_both_paths_admit_the_account(): void
    {
        $user = $this->standardAccount('both.coach@example.com');
        $this->enableLocalStandardActivation();
        $this->enableCoachActivation($user);

        $this->assertTrue($this->eligibility()->localStandardPathSatisfied($user));
        $this->assertSame(ActivationBasis::Development, $this->eligibility()->activationBasisFor($user));
    }

    public function test_the_production_path_stays_closed_with_evidence_and_both_settings_on(): void
    {
        $user = $this->standardAccount();
        $this->enableLocalStandardActivation();
        $this->enableCoachActivation($user);

        foreach (['local', 'production'] as $environment) {
            $this->app['env'] = $environment;
            $this->assertFalse($this->eligibility()->productionPathSatisfied($user), $environment);
            $this->assertNotSame(ActivationBasis::Production, $this->eligibility()->activationBasisFor($user), $environment);
            $this->assertFalse($this->eligibility()->isEligible($user, $this->profile(ActivationBasis::Production)), $environment);
        }
    }

    public function test_a_local_standard_profile_follows_only_the_local_standard_path(): void
    {
        $user = $this->standardAccount();
        $profile = $this->profile(ActivationBasis::LocalStandard);

        $this->setEnvironment('local');
        $this->assertFalse($this->eligibility()->isEligible($user, $profile), 'Setting off.');

        // Not kept eligible by the fictional setting (per-basis evaluation, FR-049).
        $this->enableCoachActivation($user);
        $this->assertTrue($this->eligibility()->developmentPathSatisfied($user));
        $this->assertFalse($this->eligibility()->isEligible($user, $profile));

        $this->enableLocalStandardActivation();
        $this->assertTrue($this->eligibility()->isEligible($user, $profile));

        $this->setEnvironment('production');
        $this->assertFalse($this->eligibility()->isEligible($user, $profile));
    }

    public function test_a_development_profile_is_not_kept_eligible_by_the_local_standard_setting(): void
    {
        $user = $this->standardAccount();
        $this->enableLocalStandardActivation();

        $this->assertTrue($this->eligibility()->localStandardPathSatisfied($user));
        $this->assertFalse($this->eligibility()->isEligible($user, $this->profile(ActivationBasis::Development)));
    }

    public function test_the_standard_path_reads_evidence_only_when_its_safeguard_holds_and_never_writes(): void
    {
        $user = $this->standardAccount();
        $before = DB::table('users')->where('id', $user->id)->first();
        $rows = DB::table('email_verifications')->get();

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        // Safeguard closed: the evidence is not even read.
        $this->setEnvironment('local');
        $this->eligibility()->activationBasisFor($user);
        $this->enableLocalStandardActivation();
        $this->setEnvironment('production');
        $this->eligibility()->activationBasisFor($user);
        $this->assertSame(0, $queries);

        // Safeguard open: the evidence is read, and nothing is written.
        $this->setEnvironment('local');
        $this->assertSame(ActivationBasis::LocalStandard, $this->eligibility()->activationBasisFor($user));
        $this->assertGreaterThan(0, $queries);
        $this->assertEquals($before, DB::table('users')->where('id', $user->id)->first());
        $this->assertEquals($rows, DB::table('email_verifications')->get());
    }
}
