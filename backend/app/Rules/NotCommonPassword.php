<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Rejects passwords found in the bundled common-password list (FR-049, research R13, OD-4).
 *
 * The list (resources/security/common-passwords.txt, see its README for source and licence) holds
 * lowercased entries of 12-128 code points. The candidate is lowercased the same way and looked up in a
 * set loaded once per process. The candidate is never logged, stored, or sent anywhere.
 */
class NotCommonPassword implements ValidationRule
{
    public const MESSAGE = 'This password is too common. Choose a less common password.';

    /** @var array<string, true>|null */
    private static ?array $entries = null;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        if (isset(self::entries()[mb_strtolower($value, 'UTF-8')])) {
            $fail(self::MESSAGE);
        }
    }

    /**
     * @return array<string, true>
     */
    public static function entries(): array
    {
        if (self::$entries === null) {
            $lines = file(resource_path('security/common-passwords.txt'), FILE_IGNORE_NEW_LINES);

            self::$entries = $lines === false ? [] : array_fill_keys($lines, true);
            unset(self::$entries['']);
        }

        return self::$entries;
    }

    /**
     * Test support: forget the loaded list.
     */
    public static function flush(): void
    {
        self::$entries = null;
    }

    public static function isLoaded(): bool
    {
        return self::$entries !== null;
    }
}
