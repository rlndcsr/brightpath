<?php

namespace App\Coach;

use App\EmailVerification\EmailVerificationEvidence;
use App\Enums\ActivationBasis;
use App\Models\CoachProfile;
use App\Models\User;

/**
 * Coach eligibility (research R7, D-TECH.2; FR-008 to FR-011, FR-102 to FR-104).
 *
 * The single eligibility decision, used by activation, resume, reactivation, every eligibility-dependent
 * capability and GET /coach. It reads only the account (and profile) it is given, so inside transactions the
 * freshly locked rows decide (M-2). It never writes: it does not touch email_verified_at or any verification.
 *
 * - Production path: never satisfied in Feature 002. Its prerequisites (email verification, age eligibility,
 *   legal prerequisites, production eligibility enforcement; UD-1 to UD-4) are not implemented and approved.
 *   Only a reviewed code change can enable it; no configuration value can, and a verified email does not.
 * - Development path: ALL of (a) the environment is exactly "local", (b) the flag is exactly true, (c) the
 *   account is active, (d) the email is in the configured allowlist AND on a reserved fictional domain.
 *   The domain list below is code, not configuration, so configuration alone cannot designate a real address.
 * - Local standard path (Feature 003, research R14; FR-046, FR-048, FR-049, FR-061): the standard rules
 *   (meetsStandardRules: an active account with current-email verification evidence, EmailVerificationEvidence)
 *   plus a temporary safeguard: the environment is exactly "local" and its own setting is exactly true. The
 *   safeguard is checked first, so the evidence is read only when the path could admit the account. Nothing reads
 *   a "testing" flag: in any other environment the path is closed whatever the setting says.
 * - Initial activation tries production, then the fictional-account path, then the local standard path; the first
 *   that admits the account names the recorded basis.
 * - Per profile: a profile is evaluated by the path matching its activation_basis; an unknown basis fails closed.
 *   There is no fallback between paths (FR-049).
 *
 * The standard path reads the account's stored email and verification rows (EmailVerificationEvidence); the other
 * paths read only the given account.
 */
final class CoachEligibility
{
    /** Reserved example domains (RFC 2606, RFC 6761), matched exactly. */
    public const RESERVED_DOMAINS = ['example.com', 'example.net', 'example.org'];

    /** Reserved top-level domains (RFC 2606, RFC 6761), matched as a suffix after at least one label. */
    public const RESERVED_TLDS = ['test', 'example', 'invalid'];

    /**
     * Whether the account is currently eligible. With a profile, the path matching its activation basis decides;
     * without one (a draft activating), whether any path would admit it now.
     */
    public function isEligible(User $account, ?CoachProfile $profile = null): bool
    {
        if ($profile === null) {
            return $this->activationBasisFor($account) !== null;
        }

        return match ($profile->activation_basis) {
            ActivationBasis::Development => $this->developmentPathSatisfied($account),
            ActivationBasis::Production => $this->productionPathSatisfied($account),
            ActivationBasis::LocalStandard => $this->localStandardPathSatisfied($account),
            default => false,
        };
    }

    /**
     * The basis an activation would record now, or null when no path admits the account.
     */
    public function activationBasisFor(User $account): ?ActivationBasis
    {
        if ($this->productionPathSatisfied($account)) {
            return ActivationBasis::Production;
        }

        if ($this->developmentPathSatisfied($account)) {
            return ActivationBasis::Development;
        }

        if ($this->localStandardPathSatisfied($account)) {
            return ActivationBasis::LocalStandard;
        }

        return null;
    }

    /**
     * Never satisfied in Features 002 and 003 (FR-008, FR-104; Feature 003 FR-032), whatever the account, its email
     * verification or the configuration. Its future form is meetsStandardRules() plus the production prerequisites,
     * enabled only by a future approved specification.
     */
    public function productionPathSatisfied(User $account): bool
    {
        return false;
    }

    /**
     * The standard Coach eligibility rules (Feature 003 FR-046 (c) and (d), FR-061), defined once and independent of
     * the environment and of any setting: an active account whose current email is verified with evidence (PD-D).
     * Draft validity, ownership, concurrency, restrictions and account status at request time stay in ActivateCoach,
     * CoachAccess and LockedCoach, which apply them to every path.
     */
    public function meetsStandardRules(User $account): bool
    {
        return $account->isActive() && EmailVerificationEvidence::holds($account);
    }

    /**
     * The local standard activation path (Feature 003 FR-046 (a) and (b), FR-048): the temporary safeguard first,
     * then the standard rules.
     */
    public function localStandardPathSatisfied(User $account): bool
    {
        return app()->environment() === 'local'
            && config('brightpath.local_standard_coach_activation') === true
            && $this->meetsStandardRules($account);
    }

    public function developmentPathSatisfied(User $account): bool
    {
        return app()->environment() === 'local'
            && config('brightpath.dev_coach_activation') === true
            && $account->isActive()
            && is_string($account->email)
            && self::isReservedFictionalEmail($account->email)
            && in_array(mb_strtolower($account->email), $this->allowlist(), true);
    }

    /**
     * Whether the email's domain is a reserved fictional domain (case-insensitive).
     */
    public static function isReservedFictionalEmail(string $email): bool
    {
        $at = strrpos($email, '@');
        if ($at === false || $at === 0) {
            return false;
        }

        $domain = strtolower(substr($email, $at + 1));

        if (in_array($domain, self::RESERVED_DOMAINS, true)) {
            return true;
        }

        foreach (self::RESERVED_TLDS as $tld) {
            if (preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+'.$tld.'$/', $domain) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * The configured allowlist, lowercased and trimmed. Anything but a string fails closed (empty).
     *
     * @return list<string>
     */
    private function allowlist(): array
    {
        $configured = config('brightpath.dev_coach_accounts');
        if (! is_string($configured)) {
            return [];
        }

        return array_values(array_filter(
            array_map(fn (string $email) => mb_strtolower(trim($email)), explode(',', $configured)),
            fn (string $email) => $email !== '',
        ));
    }
}
