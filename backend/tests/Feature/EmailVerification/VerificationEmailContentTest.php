<?php

namespace Tests\Feature\EmailVerification;

use App\Mail\VerifyEmailAddress;
use Illuminate\Contracts\Queue\ShouldQueue;
use Tests\TestCase;

/**
 * Content contract of the verification email (contracts/verification-email.md).
 *
 * Renders from a fixed fictional token. Link-related assertions use booleans with
 * custom messages so a failure never prints the link.
 */
class VerificationEmailContentTest extends TestCase
{
    private const TOKEN = 'AbCdEfGhIjKlMnOpQrStUvWxYz0123456789_-abcde';

    private function url(): string
    {
        return 'http://localhost:3000/verify-email#token='.self::TOKEN;
    }

    private function mailable(?string $firstName = 'Ana'): VerifyEmailAddress
    {
        return new VerifyEmailAddress($this->url(), $firstName);
    }

    private function html(?string $firstName = 'Ana'): string
    {
        return $this->mailable($firstName)->render();
    }

    private function text(?string $firstName = 'Ana'): string
    {
        $content = $this->mailable($firstName)->content();

        return view($content->text, $content->with)->render();
    }

    /** @return list<string> */
    private function copyLines(): array
    {
        return [
            "Welcome to BrightPath! We're excited to be part of your learning and coaching journey.",
            'Please verify your email address to confirm your account and unlock features that require email verification.',
            'Verify email address',
            "If the button doesn't work, copy and paste this link into your browser:",
            'This verification link expires in 60 minutes.',
            "If you didn't create a BrightPath account or request this email, you can safely ignore this message.",
            'See you on BrightPath,',
            'The BrightPath Team',
        ];
    }

    private function assertOrdered(string $body, string $greeting, string $part): void
    {
        $last = -1;
        foreach ([$greeting, ...$this->copyLines()] as $line) {
            $pos = strpos($body, $line);
            $this->assertTrue($pos !== false, "$part part is missing copy line: $line");
            $this->assertTrue($pos > $last, "$part part has copy line out of order: $line");
            $last = $pos;
        }
    }

    public function test_envelope_sender_and_subject(): void
    {
        $mailable = $this->mailable();

        $this->assertTrue($mailable->hasFrom(config('mail.from.address'), 'BrightPath'), 'Sender must be BrightPath at the configured address.');
        $mailable->assertHasSubject('Verify your email address | BrightPath');
        $this->assertNotInstanceOf(ShouldQueue::class, $mailable);
    }

    public function test_html_and_text_contain_all_copy_in_order(): void
    {
        $this->assertOrdered($this->html(), 'Hi Ana,', 'HTML');
        $this->assertOrdered($this->text(), 'Hi Ana,', 'Text');
    }

    public function test_greeting_falls_back_to_hi_there(): void
    {
        foreach ([null, '', '   '] as $name) {
            $this->assertTrue(str_contains($this->html($name), 'Hi there,'), 'HTML fallback greeting missing.');
            $this->assertTrue(str_contains($this->text($name), 'Hi there,'), 'Text fallback greeting missing.');
        }
    }

    public function test_first_name_is_trimmed(): void
    {
        $this->assertTrue(str_contains($this->html('  Ana  '), 'Hi Ana,'), 'First name must be trimmed.');
        $this->assertTrue(str_contains($this->text('  Ana  '), 'Hi Ana,'), 'First name must be trimmed in text.');
    }

    public function test_first_name_is_html_escaped(): void
    {
        $html = $this->html('<b>Ana & "Jo"</b>');

        $this->assertFalse(str_contains($html, '<b>Ana'), 'Raw tag from first name must not appear.');
        $this->assertTrue(str_contains($html, '&lt;b&gt;Ana &amp; &quot;Jo&quot;&lt;/b&gt;'), 'First name must be HTML-escaped.');
    }

    public function test_button_and_fallback_link_carry_the_same_url(): void
    {
        $html = $this->html();
        $escaped = e($this->url());

        $this->assertTrue(substr_count($html, 'href="'.$escaped.'"') === 1, 'Exactly one link with the verification URL expected.');
        $this->assertTrue(substr_count($html, $escaped) === 2, 'URL must appear in the button href and the fallback text only.');
        $this->assertTrue((bool) preg_match('/<a [^>]*href="[^"]+"[^>]*>\s*Verify email address\s*<\/a>/', $html), 'Button label must be inside the link.');
        $this->assertTrue((bool) preg_match('/copy and paste this link into your browser:.*'.preg_quote($escaped, '/').'/s', $html), 'Fallback line must be followed by the URL.');
    }

    public function test_text_part_has_url_on_its_own_line(): void
    {
        $lines = array_map('trim', preg_split('/\R/', $this->text()));

        $this->assertTrue(in_array($this->url(), $lines, true), 'Plain text must carry the URL on its own line.');
    }

    public function test_expiry_and_security_message_present(): void
    {
        foreach ([$this->html(), $this->text()] as $body) {
            $this->assertTrue(str_contains($body, '60 minutes'), 'Expiry missing.');
            $this->assertTrue(str_contains($body, 'you can safely ignore this message.'), 'Security message missing.');
        }
    }

    public function test_no_images_scripts_or_foreign_urls(): void
    {
        $html = $this->html();
        $text = $this->text();
        $url = $this->url();

        $this->assertFalse(stripos($html, '<img') !== false, 'No images allowed.');
        $this->assertFalse(stripos($html, '<script') !== false, 'No scripts allowed.');
        $this->assertFalse(stripos($html, '<link') !== false, 'No remote CSS allowed.');
        $this->assertFalse(stripos($html, '@import') !== false, 'No remote fonts allowed.');
        $this->assertFalse(stripos($html, 'src=') !== false, 'No src attributes allowed.');

        foreach ([$html, $text] as $body) {
            $stripped = str_replace([$url, e($url)], '', $body);
            $this->assertFalse((bool) preg_match('#https?://#i', $stripped), 'Only the verification URL may be an external URL.');
        }
        preg_match_all('/href="([^"]*)"/i', $html, $m);
        foreach ($m[1] as $href) {
            $this->assertTrue(html_entity_decode($href) === $url, 'Every href must be the verification URL.');
        }
    }

    public function test_no_personal_data_beyond_first_name(): void
    {
        foreach ([$this->html(), $this->text()] as $body) {
            $this->assertFalse(str_contains($body, '@'), 'No email address may appear in the body.');
        }
    }

    public function test_colours_are_limited_and_meet_contrast(): void
    {
        $html = $this->html();
        preg_match_all('/#[0-9a-fA-F]{3,8}\b/', $html, $m);
        $found = array_unique(array_map('strtolower', $m[0]));
        $allowed = ['#1b2550', '#44526e', '#f8f9fc', '#ffffff'];

        $this->assertSame([], array_values(array_diff($found, $allowed)), 'Only the four approved colours may be used.');

        $pairs = [
            ['#1b2550', '#ffffff'], ['#1b2550', '#f8f9fc'],
            ['#44526e', '#ffffff'], ['#44526e', '#f8f9fc'],
            ['#ffffff', '#1b2550'],
        ];
        foreach ($pairs as [$fg, $bg]) {
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($fg, $bg), "Contrast $fg on $bg must be at least 4.5.");
        }
    }

    private function contrast(string $a, string $b): float
    {
        $la = $this->luminance($a);
        $lb = $this->luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private function luminance(string $hex): float
    {
        $channels = array_map(function (string $c): float {
            $v = hexdec($c) / 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
