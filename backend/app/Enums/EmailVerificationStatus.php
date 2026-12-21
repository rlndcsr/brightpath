<?php

namespace App\Enums;

/**
 * email_verifications.status (Feature 003, data-model §2). Read through FailClosedEnum: an unknown stored value is
 * null, never a real state, so it can never be a link.
 */
enum EmailVerificationStatus: string
{
    /** Reserved under the account lock; the SMTP hand-off has not been finalized. Never a link. */
    case Pending = 'pending';

    /** The mail server accepted the message and finalization succeeded. The only status that can be a link. */
    case Sent = 'sent';

    /** Not accepted, ambiguous, late, superseded during delivery or refused by a TC-5 condition. Never a link. */
    case Failed = 'failed';

    public function isLink(): bool
    {
        return $this === self::Sent;
    }
}
