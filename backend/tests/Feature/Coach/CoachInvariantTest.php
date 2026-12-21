<?php

namespace Tests\Feature\Coach;

use App\Coach\Actions\ActivateCoach;
use App\Coach\Actions\ChangeParticipation;
use App\Coach\Actions\CreateOnboardingDraft;
use App\Coach\Actions\DiscardOnboardingDraft;
use App\Coach\Actions\SaveOnboardingDraft;
use App\Coach\Actions\UpdateCoachProfile;
use App\Coach\CoachException;
use App\Coach\CoachRestrictionService;
use App\Coach\Support\CoachText;
use App\Enums\ActivationBasis;
use App\Enums\CoachActorType;
use App\Enums\CoachCapability;
use App\Enums\CoachLanguage;
use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Enums\LearningArea;
use App\Enums\ParticipationStatus;
use App\Enums\RestrictionReasonCategory;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\CoachStatusEvent;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * Every application-enforced invariant of data-model §9, checked after every action of a full Coach journey,
 * including after rejected requests (TR-011; FR-109). The database cannot express these; the domain actions, under
 * the account lock, are their only enforcement points. Sequential SQLite runs prove the logic only.
 */
class CoachInvariantTest extends TestCase
{
    use InteractsWithCoach, RefreshDatabase;

    private function assertInvariants(string $step): void
    {
        $drafts = DB::table('coach_onboarding_drafts')->get();
        $profiles = DB::table('coach_profiles')->get();
        $photos = DB::table('coach_photos')->get()->keyBy('id');

        // No unfinished draft beside a profile.
        $this->assertSame([], array_values(array_intersect(
            $drafts->pluck('user_id')->all(), $profiles->pluck('user_id')->all(),
        )), "{$step}: a draft exists beside a profile.");

        // A referenced photo belongs to the owning record's account and is referenced at most once across both tables.
        $references = [];
        foreach ([$drafts, $profiles] as $records) {
            foreach ($records as $record) {
                if ($record->photo_id === null) {
                    continue;
                }

                $this->assertArrayNotHasKey($record->photo_id, $references, "{$step}: a photo is referenced twice.");
                $references[$record->photo_id] = true;
                $this->assertSame((int) $record->user_id, (int) $photos[$record->photo_id]->user_id,
                    "{$step}: a photo is referenced by another account's record.");
            }
        }

        // attached exactly when referenced; known states only; at most one staged photo per account.
        $stagedPerAccount = [];
        foreach ($photos as $id => $photo) {
            $state = CoachPhotoState::tryFrom($photo->state);
            $this->assertNotNull($state, "{$step}: unknown photo state.");
            $this->assertSame(isset($references[$id]), $state === CoachPhotoState::Attached,
                "{$step}: photo {$photo->public_id} is {$photo->state} but referenced=".json_encode(isset($references[$id])));

            if ($state === CoachPhotoState::Staged) {
                $stagedPerAccount[$photo->user_id] = ($stagedPerAccount[$photo->user_id] ?? 0) + 1;
            }
        }
        foreach ($stagedPerAccount as $count) {
            $this->assertLessThanOrEqual(1, $count, "{$step}: more than one staged photo for an account.");
        }

        foreach ($profiles as $profile) {
            // Supported status values and a written basis.
            $this->assertNotNull(ParticipationStatus::tryFrom($profile->participation_status), "{$step}: unknown status.");
            $this->assertNotNull(ActivationBasis::tryFrom($profile->activation_basis), "{$step}: unknown basis.");

            // 1 to 16 distinct catalog languages, 1 to 6 learning areas, 1 to 12 case-insensitively distinct skills.
            $languages = DB::table('coach_profile_languages')->where('coach_profile_id', $profile->id)->pluck('language')->all();
            $areas = DB::table('coach_profile_learning_areas')->where('coach_profile_id', $profile->id)->pluck('learning_area')->all();
            $skills = DB::table('coach_profile_skills')->where('coach_profile_id', $profile->id)->get();

            $this->assertTrue(count($languages) >= 1 && count($languages) <= 16, "{$step}: language count.");
            $this->assertSame([], array_diff($languages, CoachLanguage::codes()), "{$step}: language outside the catalog.");
            $this->assertTrue(count($areas) >= 1 && count($areas) <= 6, "{$step}: learning-area count.");
            $this->assertSame([], array_diff($areas, LearningArea::codes()), "{$step}: area outside the catalog.");
            $this->assertTrue($skills->count() >= 1 && $skills->count() <= 12, "{$step}: skill count.");
            foreach ($skills as $skill) {
                $this->assertSame(CoachText::key($skill->name), $skill->name_key, "{$step}: skill key.");
            }

            // One event per committed transition: activation is status_revision 1, and every transition,
            // restriction and lift adds one to both.
            $this->assertSame((int) $profile->status_revision,
                DB::table('coach_status_events')->where('coach_profile_id', $profile->id)->count(),
                "{$step}: the event count differs from the committed transitions.");
        }
    }

    /** Run an action expected to be refused; the invariants must still hold. */
    private function refused(string $step, Closure $action): void
    {
        try {
            $action();
            $this->fail("{$step}: expected the request to be refused.");
        } catch (CoachException|ValidationException) {
            $this->assertInvariants($step);
        }
    }

    private function draftTokens(User $user): array
    {
        $draft = CoachOnboardingDraft::query()->where('user_id', $user->id)->firstOrFail();

        return ['draft_id' => $draft->public_id, 'revision' => $draft->revision];
    }

    private function profileRevision(User $user): int
    {
        return CoachProfile::query()->where('user_id', $user->id)->firstOrFail()->revision;
    }

    private function statusRevision(User $user): array
    {
        return ['status_revision' => CoachProfile::query()->where('user_id', $user->id)->firstOrFail()->status_revision];
    }

    public function test_the_invariants_hold_after_every_action_of_a_full_journey(): void
    {
        $user = $this->makeCoachAccount();
        $other = $this->makeCoach(CoachState::Draft);
        $othersPhoto = $this->makePhoto($other);
        $this->enableCoachActivation($user);
        $this->assertInvariants('start');

        $create = $this->app->make(CreateOnboardingDraft::class);
        $save = $this->app->make(SaveOnboardingDraft::class);
        $change = $this->app->make(ChangeParticipation::class);
        $restrictions = $this->app->make(CoachRestrictionService::class);

        $create->handle($user);
        $this->assertInvariants('draft created');
        $this->refused('second draft', fn () => $create->handle($user));

        $first = $this->makePhoto($user);
        $save->handle($user, $this->draftTokens($user) + ['step' => 1, 'photo_id' => $first->public_id,
            'fields' => ['headline' => 'Laravel coach', 'languages' => ['fil', 'en']]]);
        $this->assertInvariants('draft photo attached');

        $this->refused('foreign photo', fn () => $save->handle($user, $this->draftTokens($user) + ['step' => 1, 'photo_id' => $othersPhoto->public_id]));
        $this->refused('stale save', fn () => $save->handle($user, ['draft_id' => $this->draftTokens($user)['draft_id'], 'revision' => 1, 'step' => 1]));

        $unused = $this->makePhoto($user);
        $this->assertInvariants('an unused staged photo');
        $save->handle($user, $this->draftTokens($user) + ['step' => 3,
            'fields' => array_intersect_key($this->completeDraftData(), array_flip(['introduction', 'learning_areas', 'skills']))]);
        $this->assertInvariants('save retires the staged photo');
        $this->assertPhotoRetired($unused);

        $second = $this->makePhoto($user);
        $save->handle($user, $this->draftTokens($user) + ['step' => 4, 'photo_id' => $second->public_id]);
        $this->assertInvariants('draft photo replaced');

        $this->makePhoto($user);
        $this->app->make(ActivateCoach::class)->handle($user, $this->draftTokens($user));
        $this->assertInvariants('activated');
        $this->refused('repeat activation', fn () => $create->handle($user));

        $profilePhoto = $this->makePhoto($user);
        $this->app->make(UpdateCoachProfile::class)->handle($user, ['revision' => $this->profileRevision($user),
            'photo_id' => $profilePhoto->public_id, 'fields' => ['skills' => ['Laravel', 'PHP', 'php7']]]);
        $this->assertInvariants('profile photo replaced');
        $this->refused('stale profile save', fn () => $this->app->make(UpdateCoachProfile::class)->handle($user, ['revision' => 1]));

        $change->handle($user, CoachCapability::Pause, $this->statusRevision($user));
        $this->assertInvariants('paused');
        $this->refused('repeat pause', fn () => $change->handle($user, CoachCapability::Pause, $this->statusRevision($user)));

        $restrictions->apply(CoachProfile::query()->where('user_id', $user->id)->firstOrFail(), RestrictionReasonCategory::Policy, CoachActorType::Administrator);
        $this->assertInvariants('restricted');
        $this->refused('resume while restricted', fn () => $change->handle($user, CoachCapability::Resume, $this->statusRevision($user)));

        $restrictions->lift(CoachProfile::query()->where('user_id', $user->id)->firstOrFail(), CoachActorType::Administrator);
        $this->assertInvariants('lifted');

        $change->handle($user, CoachCapability::Resume, $this->statusRevision($user));
        $change->handle($user, CoachCapability::Deactivate, []);
        $this->assertInvariants('deactivated');
        $change->handle($user, CoachCapability::Reactivate, $this->statusRevision($user));
        $this->assertInvariants('reactivated');

        $this->app->make(UpdateCoachProfile::class)->handle($user, ['revision' => $this->profileRevision($user), 'photo_id' => null]);
        $this->assertInvariants('profile photo removed');

        $this->app->make(DiscardOnboardingDraft::class)->handle($other, $this->draftTokens($other));
        $this->assertInvariants('the other account discarded its draft');

        $this->assertSame(1, CoachProfile::query()->count());
        $this->assertSame(7, CoachStatusEvent::query()->count());
        $this->assertSame(0, CoachPhoto::query()->where('state', CoachPhotoState::Discarded->value)->count(),
            'Every discarded photo was purged after commit.');
    }
}
