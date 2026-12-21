<?php

namespace Database\Factories;

use App\Enums\CoachPhotoState;
use App\Models\CoachPhoto;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Photo rows for tests (data-model §3.1). A factory row has no file: files are written only by
 * App\Coach\Photos\CoachPhotoStore through the validated photo directory. Fictional data only.
 *
 * @extends Factory<CoachPhoto>
 */
class CoachPhotoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $id = (string) Str::ulid();

        return [
            'public_id' => $id,
            'user_id' => User::factory(),
            'state' => CoachPhotoState::Staged,
            'path' => $id.'.jpg',
            'mime' => 'image/jpeg',
            'width' => 640,
            'height' => 640,
            'size_bytes' => 20_480,
            'state_changed_at' => now(),
        ];
    }

    public function pending(): static
    {
        return $this->state(['state' => CoachPhotoState::Pending]);
    }

    public function staged(): static
    {
        return $this->state(['state' => CoachPhotoState::Staged]);
    }

    public function attached(): static
    {
        return $this->state(['state' => CoachPhotoState::Attached]);
    }

    public function discarded(): static
    {
        return $this->state(['state' => CoachPhotoState::Discarded]);
    }
}
