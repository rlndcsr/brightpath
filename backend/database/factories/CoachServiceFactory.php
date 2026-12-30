<?php

namespace Database\Factories;

use App\Enums\LearningArea;
use App\Enums\ServiceDeliveryFormat;
use App\Enums\ServiceExperienceLevel;
use App\Enums\ServiceStatus;
use App\Models\CoachProfile;
use App\Models\CoachService;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A complete Online Draft. Its learning area is the one CoachProfileFactory declares.
 *
 * @extends Factory<CoachService>
 */
class CoachServiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'coach_profile_id' => CoachProfile::factory(),
            'creation_key' => (string) Str::uuid(),
            'status' => ServiceStatus::Draft,
            'title' => 'Laravel basics for beginners',
            'learning_area' => LearningArea::Technology,
            'description' => 'Build a small Laravel project step by step and learn how the parts fit together.',
            'skills' => ['Laravel', 'PHP'],
            'experience_level' => ServiceExperienceLevel::Beginner,
            'outcomes' => ['Build and run a small Laravel project'],
            'preparation' => null,
            'delivery_format' => ServiceDeliveryFormat::Online,
            'area_id' => null,
            'area_name' => null,
            'city_id' => null,
            'city_name' => null,
            'duration_minutes' => 60,
            'price_centavos' => 75000,
            'restricted_at' => null,
            'restriction_explanation' => null,
            'revision' => 1,
        ];
    }

    public function status(ServiceStatus $status): static
    {
        return $this->state(['status' => $status]);
    }

    public function published(): static
    {
        return $this->status(ServiceStatus::Published);
    }

    public function unpublished(): static
    {
        return $this->status(ServiceStatus::Unpublished);
    }

    public function archived(): static
    {
        return $this->status(ServiceStatus::Archived);
    }

    /** A title-only draft (FR-017). */
    public function titleOnly(): static
    {
        return $this->state(['learning_area' => null, 'description' => null, 'skills' => [], 'experience_level' => null,
            'outcomes' => [], 'delivery_format' => null, 'duration_minutes' => null, 'price_centavos' => null]);
    }
}
