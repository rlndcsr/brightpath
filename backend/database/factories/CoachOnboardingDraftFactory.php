<?php

namespace Database\Factories;

use App\Models\CoachOnboardingDraft;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Onboarding drafts for tests (data-model §3.2, §4). Fictional content only.
 *
 * @extends Factory<CoachOnboardingDraft>
 */
class CoachOnboardingDraftFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'public_id' => (string) Str::ulid(),
            'user_id' => User::factory(),
            'current_step' => 1,
            'data' => CoachOnboardingDraft::emptyData(),
            'schema_version' => CoachOnboardingDraft::SCHEMA_VERSION,
            'revision' => 1,
        ];
    }

    /**
     * A draft whose saved data passes the strict rules, on the review step (ready to activate).
     */
    public function complete(array $data = []): static
    {
        return $this->state(fn () => [
            'current_step' => 4,
            'data' => array_merge(self::completeData(), $data),
        ]);
    }

    /**
     * Valid, fictional content for every required key; optional keys empty.
     *
     * @return array<string, mixed>
     */
    public static function completeData(): array
    {
        return array_merge(CoachOnboardingDraft::emptyData(), [
            'headline' => 'Laravel and web development coach',
            'introduction' => 'I help beginners build real web projects step by step, at their own pace.',
            'languages' => ['fil', 'en'],
            'learning_areas' => ['technology'],
            'skills' => ['Laravel', 'Web design'],
        ]);
    }
}
