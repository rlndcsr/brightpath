<?php

namespace App\Coach\Actions;

use App\Coach\CoachAccess;
use App\Coach\CoachException;
use App\Coach\Support\CoachInput;
use App\Coach\Support\CoachPhotoReferences;
use App\Coach\Support\CoachRules;
use App\Coach\Support\LockedCoach;
use App\Enums\CoachCapability;
use App\Models\CoachOnboardingDraft;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * Save a step, Save and exit, or Continue (contracts §2.3; FR-027 to FR-036; FR-109 cases 1 to 3; plan S3).
 *
 * 1. The envelope and the sent fields are validated with the draft rules (maximums only; minimums deferred).
 * 2. One transaction: lock the account and the draft; a profile → 409; no draft → 404 (a save never creates a
 *    draft); a different draft_id or revision → 409 stale; with advance, the strict rules of the step on the merged
 *    document (422); then the photo change, retirement of every other staged photo, the write and revision + 1.
 *
 * Any failure leaves the draft and every photo exactly as they were.
 */
final class SaveOnboardingDraft
{
    public function __construct(
        private readonly CoachAccess $access,
        private readonly CoachPhotoReferences $photos,
    ) {}

    /**
     * @param  array<array-key, mixed>  $input  {draft_id, revision, step, advance?, fields?, photo_id?}
     *
     * @throws ValidationException|CoachException
     */
    public function handle(User $user, array $input): CoachOnboardingDraft
    {
        [$envelope, $changes] = self::validateInput($input);

        $step = (int) $envelope['step'];
        $advance = filter_var($envelope['advance'] ?? false, FILTER_VALIDATE_BOOL);

        return DB::transaction(function () use ($user, $envelope, $step, $advance, $changes) {
            $locked = LockedCoach::acquire($user);
            $this->access->require($locked->standing($this->access), CoachCapability::SaveDraft);

            $draft = $locked->draft;
            if ($draft->public_id !== $envelope['draft_id'] || $draft->revision !== (int) $envelope['revision']) {
                throw CoachException::stale();
            }

            $data = array_merge(CoachOnboardingDraft::emptyData(), (array) $draft->data, $changes);

            if ($advance) {
                CoachRules::validate($data, strict: true, keys: CoachRules::STEP_KEYS[$step]);
            }

            if (array_key_exists('photo_id', $envelope)) {
                $previous = $draft->photo_id;
                $attached = $envelope['photo_id'] === null
                    ? null
                    : $this->photos->attachStaged($locked->account, $envelope['photo_id']);

                $draft->photo_id = $attached?->getKey();
                $this->photos->discard($previous);
            }

            $this->photos->retireStaged($locked->account);

            $draft->data = $data;
            $draft->current_step = $advance ? $step + 1 : $step;
            $draft->revision = $draft->revision + 1;
            $draft->save();

            return $draft->refresh();
        });
    }

    /**
     * The request-level validation, without locks (contracts §0.3 step 7): the envelope, then the sent fields with
     * the draft rules. Shared with UpdateOnboardingDraftRequest so the HTTP layer and the action always agree.
     *
     * @param  array<array-key, mixed>  $input
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} the validated envelope and the normalized changes
     *
     * @throws ValidationException
     */
    public static function validateInput(array $input): array
    {
        $envelope = CoachInput::envelope($input, [
            'draft_id' => ['required', 'string'],
            'revision' => ['required', 'integer', 'min:1'],
            'step' => ['required', 'integer', 'between:1,4'],
            'advance' => ['sometimes', 'boolean'],
            'fields' => ['sometimes', 'array'],
            'photo_id' => ['sometimes', 'nullable', 'string'],
        ], function (Validator $validator) use ($input) {
            if (filter_var($input['advance'] ?? false, FILTER_VALIDATE_BOOL) && (int) $input['step'] === 4) {
                $validator->errors()->add('advance', CoachRules::RELOAD_MESSAGE);
            }
        });

        return [$envelope, CoachRules::validate($envelope['fields'] ?? [], strict: false)];
    }
}
