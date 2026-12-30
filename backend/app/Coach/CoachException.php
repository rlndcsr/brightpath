<?php

namespace App\Coach;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The exact Coach error bodies of contracts §0.4, in one place.
 *
 * The project renderer (bootstrap/app.php) answers an HttpException below 500 with {"message": <message>}, so the
 * message here is the whole response body. None of them states the cause of a capability denial (FR-090) or reveals
 * whether another account's resource exists (M-5).
 */
final class CoachException extends HttpException
{
    private static function make(int $status, string $message): self
    {
        return new self($status, $message, null, [], $status);
    }

    /** The account is not active (Feature 001 wording); re-checked from the locked row inside transactions. */
    public static function accountUnavailable(): self
    {
        return self::make(403, "This account can't be used right now.");
    }

    /** Restriction, eligibility, or a state without the capability. Never states which. */
    public static function capabilityDenied(): self
    {
        return self::make(403, "This isn't available for your Coach profile right now.");
    }

    /** Activation refused for eligibility, only once the draft was found (FR-013). */
    public static function activationUnavailable(): self
    {
        return self::make(403, "Coach activation isn't available yet. Your draft is saved.");
    }

    public static function noDraft(): self
    {
        return self::make(404, 'No onboarding draft found.');
    }

    public static function noProfile(): self
    {
        return self::make(404, 'No Coach profile found.');
    }

    /** Malformed, unknown, another user's, pending or discarded photo, or a missing file. */
    public static function photoNotFound(): self
    {
        return self::make(404, 'Photo not found.');
    }

    /** Stale draft_id, revision or status_revision. */
    public static function stale(): self
    {
        return self::make(409, 'This was changed somewhere else. Load the latest version and try again.');
    }

    public static function profileExists(): self
    {
        return self::make(409, 'You already have a Coach profile.');
    }

    public static function draftExists(): self
    {
        return self::make(409, 'You already have an onboarding draft.');
    }

    /** A lifecycle transition not permitted from the committed status, including a repeat (TD-18). */
    public static function transitionNotPermitted(): self
    {
        return self::make(409, "This change can't be made from your current status.");
    }

    /** photo_id is not a staged photo of the user, or an upload was superseded before it finished. */
    public static function photoUnusable(): self
    {
        return self::make(409, "This photo can't be used. Upload it again.");
    }

    // ----- Services (Feature 004 contracts §7) -----------------------------------------------------------------

    /** Malformed, unknown or another Coach's service: always identical (SPR-001). */
    public static function serviceNotFound(): self
    {
        return self::make(404, 'Service not found.');
    }

    public static function publishingWhilePaused(): self
    {
        return self::make(403, 'Your Coach participation is paused. Resume it to publish services.');
    }

    /** The restriction itself is already shown to the Coach; its reason never is (FR-047). */
    public static function serviceRestricted(): self
    {
        return self::make(403, "This service is restricted, so it can't be published.");
    }

    public static function serviceArchived(): self
    {
        return self::make(409, "This service is archived, so it can't be changed.");
    }

    public static function unpublishBeforeArchiving(): self
    {
        return self::make(409, 'Unpublish this service before you archive it.');
    }

    /** Any other transition FR-029 does not list, including a repeat. */
    public static function serviceTransitionNotPermitted(): self
    {
        return self::make(409, "This change can't be made from the service's current status.");
    }
}
