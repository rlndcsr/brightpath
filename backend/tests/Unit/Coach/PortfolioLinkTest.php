<?php

namespace Tests\Unit\Coach;

use App\Coach\Support\PortfolioLink;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Research R11 and TD-11 (TR-005, FR-020): link rules and the duplicate key.
 */
class PortfolioLinkTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function validLinks(): array
    {
        return [
            'https' => ['https://example.com/work'],
            'http' => ['http://example.com'],
            'query and fragment' => ['https://example.com/p?id=1#top'],
            'port' => ['https://example.com:8443/portfolio'],
            'idn host' => ['https://bücher.example/katalog'],
            'ip address' => ['http://192.0.2.10/demo'],
        ];
    }

    #[DataProvider('validLinks')]
    public function test_valid_http_and_https_links_are_accepted(string $link): void
    {
        $this->assertNull(PortfolioLink::problem($link));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidLinks(): array
    {
        return [
            'ftp' => ['ftp://example.com/file'],
            'javascript' => ['javascript:alert(1)'],
            'data' => ['data:text/html,<script>alert(1)</script>'],
            'mailto' => ['mailto:coach@example.com'],
            'no scheme' => ['example.com/work'],
            'no host' => ['https://'],
            'empty host' => ['https:///path'],
            'spaces' => ['https://exa mple.com'],
            'empty' => [''],
        ];
    }

    #[DataProvider('invalidLinks')]
    public function test_non_http_or_malformed_links_are_invalid(string $link): void
    {
        $this->assertSame(PortfolioLink::INVALID, PortfolioLink::problem($link));
    }

    public function test_embedded_credentials_are_rejected(): void
    {
        $this->assertSame(PortfolioLink::CREDENTIALS, PortfolioLink::problem('https://user:secret@example.com/'));
        $this->assertSame(PortfolioLink::CREDENTIALS, PortfolioLink::problem('https://user@example.com/'));
        $this->assertSame(PortfolioLink::CREDENTIALS, PortfolioLink::problem('http://:secret@example.com/'));
        $this->assertNull(PortfolioLink::problem('https://example.com/@coach'), 'an @ in the path is not a credential');
    }

    public function test_the_length_limit_is_2048_characters(): void
    {
        $prefix = 'https://example.com/';
        $exact = $prefix.str_repeat('a', 2048 - strlen($prefix));

        $this->assertSame(2048, strlen($exact));
        $this->assertNull(PortfolioLink::problem($exact));
        $this->assertSame(PortfolioLink::TOO_LONG, PortfolioLink::problem($exact.'a'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function duplicatePairs(): array
    {
        return [
            'scheme and host case' => ['HTTPS://Example.COM/work', 'https://example.com/work'],
            'empty path is the root' => ['https://example.com', 'https://example.com/'],
            'default https port' => ['https://example.com:443/a', 'https://example.com/a'],
            'default http port' => ['http://example.com:80/a', 'http://example.com/a'],
            'fragment dropped' => ['https://example.com/a#section', 'https://example.com/a'],
            'idn and punycode' => ['https://bücher.example/', 'https://xn--bcher-kva.example/'],
        ];
    }

    #[DataProvider('duplicatePairs')]
    public function test_links_differing_only_in_insignificant_parts_are_duplicates(string $first, string $second): void
    {
        $this->assertSame(PortfolioLink::key($first), PortfolioLink::key($second));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function distinctPairs(): array
    {
        return [
            'path case' => ['https://example.com/Work', 'https://example.com/work'],
            'query order' => ['https://example.com/?a=1&b=2', 'https://example.com/?b=2&a=1'],
            'query present' => ['https://example.com/a?x=1', 'https://example.com/a'],
            'scheme' => ['http://example.com/a', 'https://example.com/a'],
            'non-default port' => ['https://example.com:8443/a', 'https://example.com/a'],
            'trailing path slash' => ['https://example.com/a/', 'https://example.com/a'],
        ];
    }

    #[DataProvider('distinctPairs')]
    public function test_links_differing_in_meaningful_parts_are_distinct(string $first, string $second): void
    {
        $this->assertNotSame(PortfolioLink::key($first), PortfolioLink::key($second));
    }
}
