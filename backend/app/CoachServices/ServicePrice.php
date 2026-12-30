<?php

namespace App\CoachServices;

/**
 * Exact peso amounts (Feature 004 FR-014, SC-009; research R2): integer centavos inside, decimal strings outside. No
 * float is ever accepted or created, and nothing is rounded.
 */
final class ServicePrice
{
    public const MIN_CENTAVOS = 100;

    public const MAX_CENTAVOS = 10_000_000;

    public const FORMAT_MESSAGE = 'Enter the price as a number, for example 750 or 750.50.';

    public const DECIMALS_MESSAGE = 'Use at most two decimal places.';

    public const RANGE_MESSAGE = 'Enter a price from ₱1 to ₱100,000.';

    /**
     * Centavos for a JSON integer or a decimal string, or the message that explains the refusal.
     */
    public static function parse(mixed $value): int|string
    {
        if (is_int($value)) {
            $value = (string) $value;
        }

        if (! is_string($value) || preg_match('/^(-?)(0|[1-9]\d*)(?:\.(\d+))?$/D', $value, $m) !== 1) {
            return self::FORMAT_MESSAGE;
        }

        $decimals = $m[3] ?? '';
        if (strlen($decimals) > 2) {
            return self::DECIMALS_MESSAGE;
        }

        if ($m[1] !== '' || strlen($m[2]) > 6) {
            return self::RANGE_MESSAGE;
        }

        $centavos = (int) $m[2] * 100 + (int) str_pad($decimals, 2, '0');

        return $centavos >= self::MIN_CENTAVOS && $centavos <= self::MAX_CENTAVOS ? $centavos : self::RANGE_MESSAGE;
    }

    /** "750.00" for 75000. */
    public static function format(?int $centavos): ?string
    {
        return $centavos === null ? null : sprintf('%d.%02d', intdiv($centavos, 100), $centavos % 100);
    }
}
