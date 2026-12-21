<?php

namespace App\Coach\Support;

use Illuminate\Support\Str;

/**
 * Portfolio link rules and duplicate key (FR-020; research R11; TD-11).
 *
 * A link must be an http or https URL with a host, at most 2,048 characters, with no embedded credentials.
 * Links are stored as entered; the key is used only to detect duplicates.
 */
final class PortfolioLink
{
    public const MAX_LENGTH = 2048;

    public const INVALID = 'invalid';

    public const TOO_LONG = 'too_long';

    public const CREDENTIALS = 'credentials';

    /**
     * The first problem with a (normalized) link, or null when it is acceptable.
     */
    public static function problem(string $link): ?string
    {
        if (CoachText::length($link) > self::MAX_LENGTH) {
            return self::TOO_LONG;
        }

        $parts = parse_url($link);

        if (is_array($parts)
            && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && (isset($parts['user']) || isset($parts['pass']))) {
            return self::CREDENTIALS;
        }

        if (! Str::isUrl($link, ['http', 'https']) || ! is_array($parts) || ($parts['host'] ?? '') === '') {
            return self::INVALID;
        }

        return null;
    }

    /**
     * Duplicate key: lowercase scheme and host, IDN host converted to ASCII, default port dropped, an empty path
     * becomes "/", the path and query kept exactly (case and parameter order), the fragment dropped.
     * Call only for links without a problem.
     */
    public static function key(string $link): string
    {
        $parts = parse_url($link) ?: [];
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = mb_strtolower($parts['host'] ?? '', 'UTF-8');
        $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
        $host = strtolower($ascii === false ? $host : $ascii);

        $port = $parts['port'] ?? null;
        if (($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443)) {
            $port = null;
        }

        $path = ($parts['path'] ?? '') === '' ? '/' : $parts['path'];
        $query = array_key_exists('query', $parts) ? '?'.$parts['query'] : '';

        return $scheme.'://'.$host.($port === null ? '' : ':'.$port).$path.$query;
    }
}
