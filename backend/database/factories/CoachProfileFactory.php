<?php

namespace Database\Factories;

use App\Enums\ActivationBasis;
use App\Enums\ParticipationStatus;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Coach profiles for tests (data-model §3.3 to §3.6). Every profile gets the required attribute rows (one
 * language, one learning area, one skill) so it satisfies the application invariants. The activation basis
 * is always "development": the production path is unreachable in Feature 002. Fictional content only.
 *
 * @extends Factory<CoachProfile>
 */
class CoachProfileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'headline' => 'Laravel and web development coach',
            'introduction' => 'I help beginners build real web projects step by step, at their own pace.',
            'experience' => null,
            'education' => null,
            'certifications' => null,
            'portfolio_links' => null,
            'photo_id' => null,
            'participation_status' => ParticipationStatus::Active,
            'restricted_at' => null,
            'activation_basis' => ActivationBasis::Development,
            'activated_at' => now(),
            'revision' => 1,
            'status_revision' => 1,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (CoachProfile $profile) {
            if (! $profile->languages()->exists()) {
                $profile->languages()->create(['language' => 'en', 'position' => 0]);
            }

            if (! $profile->learningAreas()->exists()) {
                $profile->learningAreas()->create(['learning_area' => 'technology', 'position' => 0]);
            }

            if (! $profile->skills()->exists()) {
                $profile->skills()->create(['name' => 'Laravel', 'name_key' => 'laravel', 'position' => 0]);
            }
        });
    }

    public function paused(): static
    {
        return $this->state(['participation_status' => ParticipationStatus::Paused]);
    }

    public function deactivated(): static
    {
        return $this->state(['participation_status' => ParticipationStatus::Deactivated]);
    }

    /**
     * The restriction overlay, set directly as test data. Domain tests apply real restrictions through
     * App\Coach\CoachRestrictionService instead.
     */
    public function restricted(): static
    {
        return $this->state(['restricted_at' => now()]);
    }
}
