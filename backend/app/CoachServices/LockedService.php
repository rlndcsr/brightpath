<?php

namespace App\CoachServices;

use App\Coach\CoachAccess;
use App\Coach\CoachException;
use App\Coach\Support\LockedCoach;
use App\Enums\CoachCapability;
use App\Models\CoachProfile;
use App\Models\CoachService;
use App\Models\User;

/**
 * The locked rows of one service write, in the fixed order: account, profile, service (Feature 004 research R4; it
 * extends the order of App\Coach\Support\AccountLock). Every Coach write and every service restriction starts here or
 * with the same locks, so they serialize per Coach and decide from committed rows (SPR-003).
 */
final readonly class LockedService
{
    private function __construct(public CoachProfile $profile, public CoachService $service) {}

    /**
     * The Coach's own service, after the capability check. Must run inside a transaction.
     *
     * @throws CoachException
     */
    public static function acquire(User $user, string $publicId, CoachAccess $access, CoachCapability $capability): self
    {
        $profile = self::profile($user, $access, $capability);

        return new self($profile, self::find($profile, $publicId, lock: true));
    }

    /**
     * The locked profile of a Coach who holds the capability now.
     *
     * @throws CoachException
     */
    public static function profile(User $user, CoachAccess $access, CoachCapability $capability): CoachProfile
    {
        $locked = LockedCoach::acquire($user);
        $access->require($locked->standing($access), $capability);

        return $locked->profile;
    }

    /**
     * An owner-scoped lookup: a malformed, unknown or foreign ID gives the same 404 (SPR-001).
     *
     * @throws CoachException
     */
    public static function find(CoachProfile $profile, string $publicId, bool $lock = false): CoachService
    {
        $service = preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/D', $publicId) === 1
            ? CoachService::query()
                ->where('coach_profile_id', $profile->getKey())
                ->where('public_id', $publicId)
                ->when($lock, fn ($query) => $query->lockForUpdate())
                ->first()
            : null;

        return $service ?? throw CoachException::serviceNotFound();
    }

    /**
     * The learning areas the profile declares now. Profile saves take the same account lock.
     *
     * @return list<string>
     */
    public static function declaredAreas(CoachProfile $profile): array
    {
        return $profile->learningAreas()->pluck('learning_area')->values()->all();
    }
}
