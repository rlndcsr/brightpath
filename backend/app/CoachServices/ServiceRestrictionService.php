<?php

namespace App\CoachServices;

use App\Coach\CoachException;
use App\Coach\Support\CoachText;
use App\Coach\Support\LockedCoach;
use App\Enums\CoachActorType;
use App\Enums\RestrictionReasonCategory;
use App\Enums\ServiceRestrictionEvent;
use App\Models\CoachProfile;
use App\Models\CoachService;
use App\Models\CoachServiceRestrictionEvent;
use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * The restriction foundation of one service (Feature 004 FR-043 to FR-047, FR-065, FR-068; research R9).
 *
 * A restriction is an overlay: the lifecycle status never changes here, and neither do `revision` and `updated_at`, so
 * nothing about internal activity shows and a Coach's open editor stays valid. Applying one records private evidence of
 * the information as saved at that moment. The explanation is the only text meant for the Coach.
 *
 * Like App\Coach\CoachRestrictionService it is called only by tests, the concurrency workers and the guarded
 * browser-test seeder. No route, command or screen reaches it, and it is not an authorization mechanism.
 */
final class ServiceRestrictionService
{
    public const EXPLANATION_MAX = 500;

    public function apply(CoachService $service, RestrictionReasonCategory $reason, CoachActorType $actor, ?string $explanation = null): CoachService
    {
        $explanation = $this->explanation($explanation);

        return $this->change($service, $actor, function (CoachService $locked) use ($reason, $actor, $explanation) {
            if ($locked->isRestricted()) {
                throw CoachException::serviceTransitionNotPermitted();
            }

            $locked->restricted_at = now();
            $locked->restriction_explanation = $explanation;
            $this->record($locked, ServiceRestrictionEvent::Restricted, $actor, $reason, [
                'status' => $locked->status?->value,
                'revision' => $locked->revision,
                ...$locked->information(),
            ]);
        });
    }

    public function changeExplanation(CoachService $service, CoachActorType $actor, ?string $explanation): CoachService
    {
        $explanation = $this->explanation($explanation);

        return $this->change($service, $actor, function (CoachService $locked) use ($actor, $explanation) {
            if (! $locked->isRestricted()) {
                throw CoachException::serviceTransitionNotPermitted();
            }

            $locked->restriction_explanation = $explanation;
            $this->record($locked, ServiceRestrictionEvent::ExplanationChanged, $actor);
        });
    }

    public function lift(CoachService $service, CoachActorType $actor, RestrictionReasonCategory $reason): CoachService
    {
        return $this->change($service, $actor, function (CoachService $locked) use ($actor, $reason) {
            if (! $locked->isRestricted()) {
                throw CoachException::serviceTransitionNotPermitted();
            }

            $locked->restricted_at = null;
            $locked->restriction_explanation = null;
            $this->record($locked, ServiceRestrictionEvent::Lifted, $actor, $reason);
        });
    }

    /**
     * Account, profile, then service, as in every Coach write; the given instance only identifies the row.
     *
     * @param  Closure(CoachService): void  $change
     */
    private function change(CoachService $service, CoachActorType $actor, Closure $change): CoachService
    {
        if ($actor === CoachActorType::Owner) {
            throw new LogicException('A service restriction is never changed by its owner.');
        }

        return DB::transaction(function () use ($service, $change) {
            $account = (int) CoachProfile::query()->whereKey($service->coach_profile_id)->value('user_id');
            $profile = LockedCoach::acquire($account)->profile;
            $locked = CoachService::query()->whereKey($service->getKey())
                ->where('coach_profile_id', $profile?->getKey())->lockForUpdate()->first()
                ?? throw CoachException::serviceNotFound();

            $change($locked);
            $locked->timestamps = false;
            $locked->save();

            return $locked->fresh();
        });
    }

    /**
     * @param  array<string, mixed>|null  $evidence
     */
    private function record(CoachService $service, ServiceRestrictionEvent $event, CoachActorType $actor, ?RestrictionReasonCategory $reason = null, ?array $evidence = null): void
    {
        $record = new CoachServiceRestrictionEvent;
        $record->coach_service_id = $service->getKey();
        $record->event = $event;
        $record->actor_type = $actor;
        $record->reason_category = $reason;
        $record->coach_explanation = $service->restriction_explanation;
        $record->evidence = $evidence;
        $record->save();
    }

    private function explanation(?string $text): ?string
    {
        $text = $text === null ? '' : CoachText::normalize($text, multiline: true);
        if (CoachText::length($text) > self::EXPLANATION_MAX || preg_match(CoachText::BIO_PATTERN, $text) !== 1) {
            throw new InvalidArgumentException('The Coach-facing explanation is too long or has unsupported characters.');
        }

        return $text === '' ? null : $text;
    }
}
