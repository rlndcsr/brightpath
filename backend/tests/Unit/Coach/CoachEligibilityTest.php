<?php

namespace Tests\Unit\Coach;

use App\Coach\CoachEligibility;
use App\Enums\ActivationBasis;
use App\Models\CoachProfile;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * Coach eligibility (research R7; TR-008 domain level, TR-031; FR-008 to FR-011, FR-104).
 *
 * The development exception needs ALL of: environment exactly "local", the flag exactly true, an active account,
 * and an allowlisted email on a reserved fictional domain. The production path is never satisfied in Feature 002.
 * Accounts are made in memory (fictional, never persisted); eligibility reads only the given account.
 */
class CoachEligibilityTest extends TestCase
{
    use InteractsWithCoach;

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
}
