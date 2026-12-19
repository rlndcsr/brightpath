<?php

namespace App\Coach\Actions;

use App\Coach\CoachAccess;
use App\Coach\CoachException;
use App\Coach\Support\CoachInput;
use App\Coach\Support\CoachPhotoReferences;
use App\Coach\Support\LockedCoach;
use App\Enums\CoachCapability;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Discard the onboarding draft (contracts §2.4; FR-036; FR-109 case 5; plan S2).
 *
 * One transaction: lock the account and the draft; a profile → 409; no draft → 404; stale tokens → 409; delete the
 * draft; set its photo and every staged photo of the account discarded. The files are purged after commit.
 */
final class DiscardOnboardingDraft
{
    public function __construct(
        private readonly CoachAccess $access,
        private readonly CoachPhotoReferences $photos,
    ) {}

    /**
     * @param  array<array-key, mixed>  $input  {draft_id, revision}
     *
     * @throws ValidationException|CoachException
     */
    public function handle(User $user, array $input): void
    {
        $envelope = CoachInput::envelope($input, [
            'draft_id' => ['required', 'string'],
            'revision' => ['required', 'integer', 'min:1'],
        ]);

        DB::transaction(function () use ($user, $envelope) {
            $locked = LockedCoach::acquire($user);
            $this->access->require($locked->standing($this->access), CoachCapability::DiscardDraft);

            $draft = $locked->draft;
            if ($draft->public_id !== $envelope['draft_id'] || $draft->revision !== (int) $envelope['revision']) {
                throw CoachException::stale();
            }

            $photoId = $draft->photo_id;
            $draft->delete();

            $this->photos->discard($photoId);
            $this->photos->retireStaged($locked->account);
        });
    }
}
