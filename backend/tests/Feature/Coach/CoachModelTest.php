<?php

namespace Tests\Feature\Coach;

use App\Enums\ActivationBasis;
use App\Enums\CoachActorType;
use App\Enums\CoachLifecycleStatus;
use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Enums\CoachStatusEvent as StatusEventType;
use App\Enums\ParticipationStatus;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\CoachStatusEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * T007 and T008 (data-model §1, §3, §9): models, protections and factory states. The full invariant and
 * write-once suites are CoachInvariantTest and ActivationBasisTest (T034).
 */
class CoachModelTest extends TestCase
{
    use InteractsWithCoach, RefreshDatabase;

    public function test_make_coach_builds_every_state(): void
    {
        foreach (CoachState::cases() as $state) {
            $user = $this->makeCoach($state);

            $this->assertStringEndsWith('@example.com', $user->email);
            $this->assertSame($state === CoachState::Draft, $user->coachOnboardingDraft()->exists(), $state->value);
            $this->assertSame($state->hasProfile(), $user->coachProfile()->exists(), $state->value);
        }
    }

    public function test_a_profile_has_its_required_attribute_rows_and_derived_lifecycle_status(): void
    {
        $profile = $this->makeCoach(CoachState::Paused)->coachProfile;

        $this->assertSame(['en'], $profile->languages->pluck('language')->all());
        $this->assertSame(['technology'], $profile->learningAreas->pluck('learning_area')->all());
        $this->assertSame(['Laravel'], $profile->skills->pluck('name')->all());
        $this->assertSame(ParticipationStatus::Paused, $profile->participation_status);
        $this->assertSame(CoachLifecycleStatus::Paused, $profile->lifecycleStatus());

        $suspended = $this->makeCoach(CoachState::Suspended)->coachProfile;
        $this->assertSame(CoachLifecycleStatus::Suspended, $suspended->lifecycleStatus());
        $this->assertSame(ParticipationStatus::Active, $suspended->participation_status);
    }

    public function test_internal_fields_are_never_serialized(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $profile = $user->coachProfile;
        $photo = CoachPhoto::factory()->for($user)->create();
        $draft = $this->makeCoach(CoachState::Draft)->coachOnboardingDraft;

        foreach (['id', 'user_id', 'photo_id', 'participation_status', 'restricted_at', 'activation_basis', 'revision', 'status_revision'] as $key) {
            $this->assertArrayNotHasKey($key, $profile->toArray());
        }
        foreach (['id', 'user_id', 'path'] as $key) {
            $this->assertArrayNotHasKey($key, $photo->toArray());
        }
        foreach (['id', 'user_id', 'photo_id'] as $key) {
            $this->assertArrayNotHasKey($key, $draft->toArray());
        }
        $this->assertArrayNotHasKey('name_key', $profile->skills->first()->toArray());
    }

    public function test_the_activation_basis_cannot_be_changed_or_mass_assigned(): void
    {
        $profile = $this->makeCoach(CoachState::Active)->coachProfile;

        $profile->fill(['activation_basis' => 'production', 'participation_status' => 'paused', 'headline' => 'New headline']);
        $this->assertSame(ActivationBasis::Development, $profile->activation_basis);
        $this->assertSame(ParticipationStatus::Active, $profile->participation_status);
        $this->assertSame('New headline', $profile->headline);

        $profile->activation_basis = ActivationBasis::Production;
        try {
            $profile->save();
            $this->fail('The activation basis was changed.');
        } catch (LogicException) {
            $this->assertSame('development', DB::table('coach_profiles')->where('id', $profile->id)->value('activation_basis'));
        }
    }

    public function test_status_events_are_append_only(): void
    {
        $profile = $this->makeCoach(CoachState::Active)->coachProfile;
        $event = new CoachStatusEvent;
        $event->coach_profile_id = $profile->id;
        $event->event = StatusEventType::Activated;
        $event->to_status = CoachLifecycleStatus::Active;
        $event->participation_status = ParticipationStatus::Active;
        $event->actor_type = CoachActorType::Owner;
        $event->activation_basis = ActivationBasis::Development;
        $event->save();

        $this->assertNull($event->toArray()['event'] ?? null);
        $this->assertNotNull($event->created_at);

        $event->to_status = CoachLifecycleStatus::Paused;
        try {
            $event->save();
            $this->fail('An event was updated.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        try {
            $event->delete();
            $this->fail('An event was deleted.');
        } catch (LogicException) {
            $this->assertSame(1, CoachStatusEvent::query()->count());
        }
    }

    public function test_unknown_stored_values_read_as_null(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        DB::table('coach_profiles')->where('user_id', $user->id)->update(['participation_status' => 'archived']);
        $photo = CoachPhoto::factory()->for($user)->create();
        DB::table('coach_photos')->where('id', $photo->id)->update(['state' => 'approved']);

        $this->assertNull(CoachProfile::query()->where('user_id', $user->id)->first()->participation_status);
        $this->assertNull(CoachProfile::query()->where('user_id', $user->id)->first()->lifecycleStatus());
        $this->assertNull(CoachPhoto::query()->whereKey($photo->id)->first()->state);
    }

    public function test_generated_public_identifiers_are_uppercase_ulids(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $photo = new CoachPhoto;
        $photo->user_id = $user->id;
        $photo->state = CoachPhotoState::Pending;
        $photo->path = 'placeholder.jpg';
        $photo->mime = 'image/jpeg';
        $photo->width = 128;
        $photo->height = 128;
        $photo->size_bytes = 1;
        $photo->state_changed_at = now();
        $photo->save();

        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $photo->public_id);
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $user->coachOnboardingDraft->public_id);
    }
}
