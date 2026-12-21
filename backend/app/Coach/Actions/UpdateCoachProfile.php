<?php

namespace App\Coach\Actions;

use App\Coach\CoachAccess;
use App\Coach\CoachException;
use App\Coach\Support\CoachInput;
use App\Coach\Support\CoachPhotoReferences;
use App\Coach\Support\CoachProfileFields;
use App\Coach\Support\CoachRules;
use App\Coach\Support\LockedCoach;
use App\Enums\CoachCapability;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Save the professional profile from the editing modal (contracts §4.2; FR-045 to FR-052, FR-060, FR-061; plan S4).
 *
 * 1. The envelope and every sent field are validated with the strict rules (required fields cannot be emptied;
 *    optional fields can be cleared); protected and unknown keys are rejected (FR-049).
 * 2. One transaction: lock the account and the profile; EditProfile (and ManageProfilePhoto for a photo change)
 *    from the locked rows → 403 (a restriction or eligibility loss committed meanwhile; US4 scenario 11); a
 *    different revision → 409 stale; then the columns, whole attribute sets, the photo change, retirement of every
 *    other staged photo and revision + 1.
 *
 * Participation status, the restriction overlay, the activation basis and status_revision are never written here.
 * Any failure leaves the profile, its attribute rows and every photo as they were.
 */
final class UpdateCoachProfile
{
    public function __construct(
        private readonly CoachAccess $access,
        private readonly CoachPhotoReferences $photos,
    ) {}

    /**
     * @param  array<array-key, mixed>  $input  {revision, fields?, photo_id?}
     *
     * @throws ValidationException|CoachException
     */
    public function handle(User $user, array $input): CoachProfile
    {
        [$envelope, $fields] = self::validateInput($input);
        $photoChange = array_key_exists('photo_id', $envelope);

        return DB::transaction(function () use ($user, $envelope, $fields, $photoChange) {
            $locked = LockedCoach::acquire($user);
            $standing = $locked->standing($this->access);
            $this->access->require($standing, CoachCapability::EditProfile);

            if ($photoChange) {
                $this->access->require($standing, CoachCapability::ManageProfilePhoto);
            }

            $profile = $locked->profile;
            if ($profile->revision !== (int) $envelope['revision']) {
                throw CoachException::stale();
            }

            if ($photoChange) {
                $previous = $profile->photo_id;
                $attached = $envelope['photo_id'] === null
                    ? null
                    : $this->photos->attachStaged($locked->account, $envelope['photo_id']);

                $profile->photo_id = $attached?->getKey();
                $this->photos->discard($previous);
            }

            $this->photos->retireStaged($locked->account);

            CoachProfileFields::fillColumns($profile, $fields);
            $profile->revision = $profile->revision + 1;
            $profile->save();
            CoachProfileFields::replaceAttributes($profile, $fields);

            return $profile->refresh();
        });
    }

    /**
     * The envelope and the strict rules for every sent field, without touching the database. The profile request
     * runs this same validation so the HTTP layer reports exactly the domain's keys and messages.
     *
     * @param  array<array-key, mixed>  $input
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} the validated envelope and fields
     *
     * @throws ValidationException
     */
    public static function validateInput(array $input): array
    {
        $envelope = CoachInput::envelope($input, [
            'revision' => ['required', 'integer', 'min:1'],
            'fields' => ['sometimes', 'array'],
            'photo_id' => ['sometimes', 'nullable', 'string'],
        ]);

        return [$envelope, CoachRules::validate($envelope['fields'] ?? [], strict: true)];
    }
}
