<?php

namespace Tests\Concerns;

use App\Coach\Photos\CoachPhotoDirectory;
use App\Coach\Photos\CoachPhotoStore;
use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\User;
use App\Models\UserProfile;
use Database\Factories\CoachOnboardingDraftFactory;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\Support\CoachImageFixtures;

/**
 * Coach test helpers (Feature 002).
 *
 * Accounts are fictional, on the reserved example.com domain. Eligibility for the development activation
 * exception is switched in memory only, like Feature 001's enableRegistration(): the environment becomes
 * "local" and the configuration values are set for this test process. No environment file is read or changed.
 *
 * Restricted ("suspended") Coaches made here use the factory overlay as test data; tests of the restriction
 * itself go through App\Coach\CoachRestrictionService.
 */
trait InteractsWithCoach
{
    /**
     * A fictional active account with its personal profile and no Coach data.
     */
    protected function makeCoachAccount(array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'email' => 'coach-'.Str::lower(Str::random(10)).'@example.com',
        ], $attributes));
        UserProfile::factory()->for($user)->create(['first_name' => 'María José', 'last_name' => 'Dela Cruz']);

        return $user->fresh();
    }

    /**
     * An account in the given effective Coach state (data-model §7). Profiles are eligible (allowlisted for the
     * development exception) unless the state is "ineligible".
     */
    protected function makeCoach(CoachState $state, array $attributes = []): User
    {
        $user = $this->makeCoachAccount($attributes);

        match ($state) {
            CoachState::None => null,
            CoachState::Draft => CoachOnboardingDraft::factory()->for($user)->create(),
            CoachState::Active => CoachProfile::factory()->for($user)->create(),
            CoachState::Paused => CoachProfile::factory()->for($user)->paused()->create(),
            CoachState::Deactivated => CoachProfile::factory()->for($user)->deactivated()->create(),
            CoachState::Suspended => CoachProfile::factory()->for($user)->restricted()->create(),
            CoachState::Ineligible => CoachProfile::factory()->for($user)->create(),
        };

        if ($state->hasProfile() && $state !== CoachState::Ineligible) {
            $this->enableCoachActivation($user);
        }

        return $user->fresh();
    }

    /**
     * makeCoach() plus a browser sign-in through the Feature 001 API. Needs InteractsWithAuthApi in the test class.
     */
    protected function signedInCoach(CoachState $state, array $attributes = []): User
    {
        $user = $this->makeCoach($state, array_merge(['password' => static::PASSWORD], $attributes));
        $this->signIn($user->email)->assertOk();

        return $user;
    }

    /**
     * An account with a draft that passes the strict rules (ready to activate), allowlisted when eligible.
     */
    protected function makeCompleteDraft(bool $eligible = true, array $data = []): User
    {
        $user = $this->makeCoachAccount();
        CoachOnboardingDraft::factory()->for($user)->complete($data)->create();

        if ($eligible) {
            $this->enableCoachActivation($user);
        }

        return $user->fresh();
    }

    /**
     * Turn on the development activation exception for these accounts: environment "local", flag on, and each
     * email added to the in-memory allowlist (research R7).
     */
    protected function enableCoachActivation(User ...$users): void
    {
        $this->pinTestingPhotoDirectory();
        $this->app['env'] = 'local';
        config(['brightpath.dev_coach_activation' => true]);

        foreach ($users as $user) {
            $this->allowlistForCoachActivation($user->email);
        }
    }

    protected function allowlistForCoachActivation(string $email): void
    {
        $current = array_filter(array_map('trim', explode(',', (string) config('brightpath.dev_coach_accounts'))));
        $current[] = $email;
        config(['brightpath.dev_coach_accounts' => implode(',', array_unique($current))]);
    }

    protected function removeFromCoachAllowlist(User $user): void
    {
        $remaining = array_filter(
            array_map('trim', explode(',', (string) config('brightpath.dev_coach_accounts'))),
            fn (string $email) => $email !== '' && strcasecmp($email, $user->email) !== 0,
        );
        config(['brightpath.dev_coach_accounts' => implode(',', $remaining)]);
    }

    protected function disableCoachActivationFlag(): void
    {
        config(['brightpath.dev_coach_activation' => false]);
    }

    protected function setEnvironment(string $environment): void
    {
        if (! in_array($environment, ['local', 'testing', 'staging', 'production'], true)) {
            throw new InvalidArgumentException('Unexpected environment.');
        }

        $this->pinTestingPhotoDirectory();
        $this->app['env'] = $environment;
    }

    /**
     * Bind the testing-kind photo directory before the environment changes. CoachPhotoDirectory derives its root
     * from the environment when first resolved, so without this pin a test that switches to "local" for the
     * development activation exception would resolve the development root. Tests only ever use the testing root.
     */
    protected function pinTestingPhotoDirectory(): void
    {
        if ($this->app->environment() === 'testing' && ! $this->app->resolved(CoachPhotoDirectory::class)) {
            $this->app->instance(CoachPhotoDirectory::class, CoachPhotoDirectory::forEnvironment());
        }
    }

    /**
     * A photo row (no file) owned by the given account, in the given state.
     */
    protected function makePhoto(User $owner, CoachPhotoState $state = CoachPhotoState::Staged): CoachPhoto
    {
        return CoachPhoto::factory()->for($owner)->state(['state' => $state])->create();
    }

    /**
     * A real staged upload through CoachPhotoStore (a generated fictional image) in the testing-kind root. Only
     * the file created here is removed after the test; nothing else in the directory is touched.
     */
    protected function uploadStagedPhoto(User $owner): CoachPhoto
    {
        $this->pinTestingPhotoDirectory();
        $directory = $this->app->make(CoachPhotoDirectory::class);
        $directory->assertSafe();

        $photo = $this->app->make(CoachPhotoStore::class)
            ->store($owner, CoachImageFixtures::jpegBaseline(), 'image/jpeg', 640, 640);

        $file = $directory->path($photo->path);
        $this->beforeApplicationDestroyed(function () use ($file) {
            if (is_file($file)) {
                @unlink($file);
            }
        });

        return $photo;
    }

    protected function photoFile(CoachPhoto $photo): string
    {
        return $this->app->make(CoachPhotoDirectory::class)->path($photo->path);
    }

    /**
     * Retired photos are set "discarded" in the action's transaction and purged after commit (research R10), so
     * the row is gone once the action returns; a row left behind must at least be discarded.
     */
    protected function assertPhotoRetired(CoachPhoto $photo): void
    {
        $fresh = CoachPhoto::query()->whereKey($photo->getKey())->first();

        $this->assertTrue($fresh === null || $fresh->state === CoachPhotoState::Discarded,
            'The photo must be discarded or purged.');
    }

    protected function assertPhotoState(CoachPhoto $photo, CoachPhotoState $state): void
    {
        $this->assertSame($state, CoachPhoto::query()->whereKey($photo->getKey())->firstOrFail()->state);
    }

    /**
     * Valid strict draft data (fictional), optionally overridden.
     *
     * @return array<string, mixed>
     */
    protected function completeDraftData(array $overrides = []): array
    {
        return array_merge(CoachOnboardingDraftFactory::completeData(), $overrides);
    }
}
