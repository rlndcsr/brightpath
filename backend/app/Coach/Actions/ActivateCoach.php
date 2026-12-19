<?php

namespace App\Coach\Actions;

use App\Coach\CoachAccess;
use App\Coach\CoachEligibility;
use App\Coach\CoachException;
use App\Coach\Support\CoachInput;
use App\Coach\Support\CoachPhotoReferences;
use App\Coach\Support\CoachProfileFields;
use App\Coach\Support\CoachRules;
use App\Coach\Support\CoachStatusEvents;
use App\Coach\Support\LockedCoach;
use App\Enums\CoachActorType;
use App\Enums\CoachCapability;
use App\Enums\CoachStatusEvent;
use App\Enums\ParticipationStatus;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Initial activation (contracts §3; FR-038 to FR-042; FR-109 cases 4 and 5; plan S1).
 *
 * One transaction, checks in this order from the freshly locked rows (M-2, M-14): a profile → 409; no draft → 404;
 * a different draft_id or revision → 409 stale; the account status (403) and eligibility (403, "your draft is
 * saved"); the strict rules on the SAVED draft, never on request content (422). Then: insert the Active profile
 * (basis from the eligibility path, revision 1, status_revision 1) and its attribute rows; move the draft's photo to
 * the profile (still attached); retire every staged photo; write the activated event; delete the draft.
 *
 * Any failure rolls everything back and keeps the draft. A unique-constraint race gives 409 (FR-040).
 */
final class ActivateCoach
{
    public function __construct(
        private readonly CoachAccess $access,
        private readonly CoachEligibility $eligibility,
        private readonly CoachPhotoReferences $photos,
    ) {}

    /**
     * @param  array<array-key, mixed>  $input  {draft_id, revision}
     *
     * @throws ValidationException|CoachException
     */
    public function handle(User $user, array $input): CoachProfile
    {
        $envelope = CoachInput::envelope($input, [
            'draft_id' => ['required', 'string'],
            'revision' => ['required', 'integer', 'min:1'],
        ]);

        try {
            return DB::transaction(function () use ($user, $envelope) {
                $locked = LockedCoach::acquire($user);

                if ($locked->profile !== null) {
                    throw CoachException::profileExists();
                }

                $draft = $locked->draft ?? throw CoachException::noDraft();

                if ($draft->public_id !== $envelope['draft_id'] || $draft->revision !== (int) $envelope['revision']) {
                    throw CoachException::stale();
                }

                $this->access->require($locked->standing($this->access), CoachCapability::Activate);
                $basis = $this->eligibility->activationBasisFor($locked->account)
                    ?? throw CoachException::activationUnavailable();

                $fields = CoachRules::validate(
                    array_merge(CoachOnboardingDraft::emptyData(), (array) $draft->data),
                    strict: true,
                    keys: CoachRules::KEYS,
                );

                $profile = new CoachProfile;
                $profile->user_id = $locked->account->getKey();
                CoachProfileFields::fillColumns($profile, $fields);
                $profile->photo_id = $draft->photo_id;
                $profile->participation_status = ParticipationStatus::Active;
                $profile->restricted_at = null;
                $profile->activation_basis = $basis;
                $profile->activated_at = now();
                $profile->revision = 1;
                $profile->status_revision = 1;
                $profile->save();

                CoachProfileFields::replaceAttributes($profile, $fields);
                $this->photos->retireStaged($locked->account);
                CoachStatusEvents::record($profile, CoachStatusEvent::Activated, null, CoachActorType::Owner, $basis);
                $draft->delete();

                return $profile->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw CoachException::profileExists();
        }
    }
}
