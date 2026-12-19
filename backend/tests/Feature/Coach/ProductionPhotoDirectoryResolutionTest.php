<?php

namespace Tests\Feature\Coach;

use App\Coach\Actions\ActivateCoach;
use App\Coach\Actions\ChangeParticipation;
use App\Coach\Actions\CreateOnboardingDraft;
use App\Coach\Actions\DiscardOnboardingDraft;
use App\Coach\Actions\SaveOnboardingDraft;
use App\Coach\Actions\UpdateCoachProfile;
use App\Coach\Photos\CoachPhotoDirectory;
use App\Console\Commands\Coach\PruneCoachPhotos;
use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Models\CoachOnboardingDraft;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * The photo directory refuses production until a location is approved (UD-8; research R10, C-1). That refusal must
 * stay where a photo file is actually read, written or deleted; it must not make the Coach actions unresolvable,
 * because most of them never touch a file. In production a purge is simply deferred: the discarded row remains the
 * recovery record (M-4) and nothing on disk is touched.
 *
 * The environment is switched directly here, without InteractsWithCoach's testing-directory pin, so the real
 * production resolution is exercised.
 */
class ProductionPhotoDirectoryResolutionTest extends TestCase
{
    use InteractsWithCoach, RefreshDatabase;

    private function useProduction(): void
    {
        // The singleton may already hold a testing-kind instance from boot; production must resolve afresh.
        $this->app->forgetInstance(CoachPhotoDirectory::class);
        $this->app['env'] = 'production';
    }

    public function test_the_directory_still_refuses_production(): void
    {
        $this->useProduction();

        $this->expectException(RuntimeException::class);
        $this->app->make(CoachPhotoDirectory::class);
    }

    public function test_every_coach_action_resolves_in_production(): void
    {
        $this->useProduction();

        foreach ([CreateOnboardingDraft::class, SaveOnboardingDraft::class, DiscardOnboardingDraft::class,
            ActivateCoach::class, UpdateCoachProfile::class, ChangeParticipation::class] as $action) {
            $this->assertInstanceOf($action, $this->app->make($action));
        }
    }

    public function test_the_prune_command_can_be_registered_in_production_and_still_refuses_to_run(): void
    {
        // Artisan constructs every registered command when it starts, so a constructor that resolves the directory
        // would stop every Artisan command (migrate, config:cache, ...) in production.
        $this->useProduction();

        $this->assertInstanceOf(PruneCoachPhotos::class, $this->app->make(PruneCoachPhotos::class));

        try {
            $exitCode = $this->app->make(Kernel::class)->call('coach:photos:prune');
            $this->assertNotSame(0, $exitCode, 'The prune must still refuse production.');
        } catch (RuntimeException) {
            // Refusing by exception is also fail-closed.
        }
    }

    public function test_draft_actions_without_photos_work_in_production(): void
    {
        $user = $this->makeCoach(CoachState::None);
        $this->useProduction();

        $draft = $this->app->make(CreateOnboardingDraft::class)->handle($user);
        $draft = $this->app->make(SaveOnboardingDraft::class)->handle($user, [
            'draft_id' => $draft->public_id, 'revision' => 1, 'step' => 1, 'fields' => ['headline' => 'Laravel coach'],
        ]);
        $this->app->make(DiscardOnboardingDraft::class)->handle($user, ['draft_id' => $draft->public_id, 'revision' => 2]);

        $this->assertSame(0, CoachOnboardingDraft::query()->count());
    }

    public function test_a_purge_is_deferred_in_production_and_the_discarded_row_is_kept(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $photo = $this->makePhoto($user);
        $draft = CoachOnboardingDraft::query()->where('user_id', $user->id)->firstOrFail();
        $this->useProduction();
        Log::spy();

        $this->app->make(DiscardOnboardingDraft::class)->handle($user, ['draft_id' => $draft->public_id, 'revision' => 1]);

        $this->assertPhotoState($photo, CoachPhotoState::Discarded);
        Log::shouldHaveReceived('warning')->once()->with('Coach photo purge deferred.', ['photo' => $photo->public_id]);
    }
}
