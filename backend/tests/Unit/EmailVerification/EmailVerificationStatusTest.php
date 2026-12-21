<?php

namespace Tests\Unit\EmailVerification;

use App\Coach\Support\FailClosedEnum;
use App\Enums\EmailVerificationStatus;
use App\Models\EmailVerification;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * email_verifications.status (T004; data-model §2): pending, sent, failed; unknown stored values fail closed.
 */
class EmailVerificationStatusTest extends TestCase
{
    public function test_the_cases_are_exactly_pending_sent_failed(): void
    {
        $this->assertSame(['pending', 'sent', 'failed'], array_map(fn ($c) => $c->value, EmailVerificationStatus::cases()));
    }

    public function test_only_sent_can_be_a_link(): void
    {
        $this->assertTrue(EmailVerificationStatus::Sent->isLink());
        $this->assertFalse(EmailVerificationStatus::Pending->isLink());
        $this->assertFalse(EmailVerificationStatus::Failed->isLink());
    }

    public function test_an_unknown_stored_value_reads_as_null(): void
    {
        $cast = new FailClosedEnum(EmailVerificationStatus::class);
        $model = new EmailVerification;

        $this->assertNull($cast->get($model, 'status', 'consumed', []));
        $this->assertNull($cast->get($model, 'status', 'SENT', []));
        $this->assertNull($cast->get($model, 'status', '', []));
        $this->assertSame(EmailVerificationStatus::Sent, $cast->get($model, 'status', 'sent', []));
    }

    public function test_an_unknown_value_can_never_be_written(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new FailClosedEnum(EmailVerificationStatus::class))->set(new EmailVerification, 'status', 'verified', []);
    }
}
