<?php

namespace App\EmailVerification;

use App\Models\EmailVerification;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Per-account delivery limits (research R8; FR-015, FR-016, FR-018, FR-025, FR-044).
 *
 * Every row counts, whatever its status (registration and failed attempts included). The cooldown is checked first:
 * refused while the latest request is less than 60 s old. Then the hourly limit: refused when 5 or more requests are
 * less than 3600 s old. retry_after is rounded up and at least 1. evaluate() is pure; forAccount() reads the account's
 * rows and must run inside the transaction that holds the account lock, so the count cannot race (data-model inv. 5).
 */
final class VerificationLimits
{
    public const COOLDOWN_SECONDS = 60;

    public const HOURLY_MAXIMUM = 5;

    public const HOURLY_WINDOW_SECONDS = 3600;

    /**
     * @param  iterable<CarbonInterface>  $requestedAt  every counted request time of one account
     */
    public static function evaluate(iterable $requestedAt, CarbonInterface $now): ?VerificationOutcome
    {
        $nowSeconds = self::seconds($now);
        $latest = null;
        $inWindow = [];

        foreach ($requestedAt as $time) {
            $t = self::seconds($time);
            $latest = $latest === null ? $t : max($latest, $t);
            if ($t > $nowSeconds - self::HOURLY_WINDOW_SECONDS) {
                $inWindow[] = $t;
            }
        }

        if ($latest !== null && $latest > $nowSeconds - self::COOLDOWN_SECONDS) {
            return VerificationOutcome::rateLimited(
                VerificationOutcome::COOLDOWN,
                self::retryAfter($latest + self::COOLDOWN_SECONDS - $nowSeconds),
            );
        }

        if (count($inWindow) >= self::HOURLY_MAXIMUM) {
            sort($inWindow);
            // The window frees once enough of the oldest requests leave it (HOURLY_MAXIMUM - 1 may remain).
            $leaving = $inWindow[count($inWindow) - self::HOURLY_MAXIMUM];

            return VerificationOutcome::rateLimited(
                VerificationOutcome::HOURLY_LIMIT,
                self::retryAfter($leaving + self::HOURLY_WINDOW_SECONDS - $nowSeconds),
            );
        }

        return null;
    }

    /**
     * The refusal for the account's next request, or null when it would be allowed. Inside the account lock only.
     */
    public static function forAccount(int $userId, CarbonInterface $now): ?VerificationOutcome
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Verification limits must be read inside the account-locked transaction.');
        }

        // The window query is a superset (>=); evaluate() applies the exact strict boundaries.
        $times = EmailVerification::query()
            ->where('user_id', $userId)
            ->where('requested_at', '>=', CarbonImmutable::instance($now)->subSeconds(self::HOURLY_WINDOW_SECONDS + 1))
            ->pluck('requested_at');

        return self::evaluate($times, $now);
    }

    /**
     * Seconds until the account's next request is allowed (contracts §1: normally 60 right after a request).
     */
    public static function nextAllowedIn(int $userId, CarbonInterface $now): int
    {
        return self::forAccount($userId, $now)?->retryAfter ?? 0;
    }

    private static function seconds(CarbonInterface $time): float
    {
        return (float) $time->format('U.u');
    }

    private static function retryAfter(float $seconds): int
    {
        return max(1, (int) ceil(round($seconds, 6)));
    }
}
