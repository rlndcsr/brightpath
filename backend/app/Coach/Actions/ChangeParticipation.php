<?php

namespace App\Coach\Actions;

use App\Coach\CoachAccess;
use App\Coach\CoachException;
use App\Coach\Support\CoachInput;
use App\Coach\Support\CoachStatusEvents;
use App\Coach\Support\LockedCoach;
use App\Enums\CoachActorType;
use App\Enums\CoachCapability;
use App\Enums\CoachState;
use App\Enums\CoachStatusEvent;
use App\Enums\ParticipationStatus;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Voluntary lifecycle transitions: Pause, Resume, Deactivate, Reactivate (contracts §7; FR-080 to FR-087;
 * research R5; plan S5, S7).
 *
 * One transaction: lock the account (its status re-checked from the locked row) and the profile. Then, in order:
 * 1. a restriction (or no profile) → 403;
 * 2. Pause, Resume and Reactivate: a status_revision different from the committed value → 409 stale;
 * 3. Resume and Reactivate: no eligibility → 403;
 * 4. a transition not permitted from the COMMITTED participation status, including a repeat → 409;
 * 5. update participation_status, increment status_revision and write the event (actor owner).
 *
 * Deactivate carries no token: it is evaluated against the committed status (US7 scenario 9). A stale Deactivate that
 * the committed status permits is accepted; this is the documented residual of research R5.
 */
final class ChangeParticipation
{
    private const TRANSITIONS = [
        'pause' => [ParticipationStatus::Paused, CoachStatusEvent::Paused],
        'resume' => [ParticipationStatus::Active, CoachStatusEvent::Resumed],
        'deactivate' => [ParticipationStatus::Deactivated, CoachStatusEvent::Deactivated],
        'reactivate' => [ParticipationStatus::Active, CoachStatusEvent::Reactivated],
    ];

    public function __construct(private readonly CoachAccess $access) {}

    /**
     * @param  array<array-key, mixed>  $input  {status_revision} for Pause, Resume and Reactivate; {} for Deactivate
     *
     * @throws ValidationException|CoachException
     */
    public function handle(User $user, CoachCapability $action, array $input): CoachProfile
    {
        if (! $action->isLifecycleTransition()) {
            throw new LogicException('Only lifecycle transitions are handled here.');
        }

        $tokenRequired = $action !== CoachCapability::Deactivate;
        $envelope = CoachInput::envelope($input, $tokenRequired
            ? ['status_revision' => ['required', 'integer', 'min:1']]
            : []);

        [$to, $event] = self::TRANSITIONS[$action->value];

        return DB::transaction(function () use ($user, $action, $envelope, $tokenRequired, $to, $event) {
            $locked = LockedCoach::acquire($user);
            $standing = $locked->standing($this->access);

            if (! $standing->state->hasProfile() || $standing->state === CoachState::Suspended) {
                throw CoachException::capabilityDenied();
            }

            $profile = $locked->profile;
            if ($tokenRequired && $profile->status_revision !== (int) $envelope['status_revision']) {
                throw CoachException::stale();
            }

            $this->access->require($standing, $action);

            $from = $profile->lifecycleStatus();
            $profile->participation_status = $to;
            $profile->status_revision = $profile->status_revision + 1;
            $profile->save();

            CoachStatusEvents::record($profile, $event, $from, CoachActorType::Owner);

            return $profile->refresh();
        });
    }
}
