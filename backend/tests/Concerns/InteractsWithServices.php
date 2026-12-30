<?php

namespace Tests\Concerns;

use App\CoachServices\Locations\LocationReference;
use App\CoachServices\ServiceRestrictionService;
use App\Enums\CoachActorType;
use App\Enums\RestrictionReasonCategory;
use App\Enums\ServiceDeliveryFormat;
use App\Enums\ServiceStatus;
use App\Models\CoachProfile;
use App\Models\CoachService;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Feature 004 helpers: services of a Coach, valid request fields, and the fictional location reference. Use with
 * InteractsWithCoach. Every place name is invented.
 */
trait InteractsWithServices
{
    protected const SERVICES = '/api/v1/coach/services';

    protected const SAMPLE_CITY = ['area_id' => 'TEST-A1', 'city_id' => 'TEST-C1'];

    protected function setUpInteractsWithServices(): void
    {
        $this->useLocations(LocationReference::fromFile(database_path('seeders/BrowserTest/locations.fictional.json'), allowFictional: true));
    }

    protected function useLocations(LocationReference $locations): void
    {
        $this->app->instance(LocationReference::class, $locations);
    }

    /** The reference as shipped: no location is supported. */
    protected function useShippedLocations(): void
    {
        $this->useLocations(LocationReference::fromFile(resource_path('reference/philippine-locations.json')));
    }

    protected function coachProfile(User $user): CoachProfile
    {
        return CoachProfile::query()->where('user_id', $user->id)->firstOrFail();
    }

    protected function declareAreas(User $user, string ...$areas): void
    {
        $profile = $this->coachProfile($user);
        $profile->learningAreas()->delete();
        foreach ($areas as $position => $area) {
            $profile->learningAreas()->create(['learning_area' => $area, 'position' => $position]);
        }
    }

    protected function makeService(User $user, ServiceStatus $status = ServiceStatus::Draft, array $attributes = []): CoachService
    {
        return CoachService::factory()->for($this->coachProfile($user), 'profile')->status($status)->create($attributes)->refresh();
    }

    /** The saved columns of a Face-to-face service in Sample City. */
    protected function faceToFace(array $attributes = []): array
    {
        return array_merge(['delivery_format' => ServiceDeliveryFormat::FaceToFace, 'area_id' => 'TEST-A1',
            'area_name' => 'Testland Province', 'city_id' => 'TEST-C1', 'city_name' => 'Sample City'], $attributes);
    }

    protected function restrictService(CoachService $service, ?string $explanation = null): CoachService
    {
        return app(ServiceRestrictionService::class)->apply($service, RestrictionReasonCategory::Policy, CoachActorType::Administrator, $explanation);
    }

    /**
     * Complete, valid request fields of an Online service.
     *
     * @return array<string, mixed>
     */
    protected function serviceFields(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Web design for beginners',
            'learning_area' => 'technology',
            'description' => 'Plan, design and build a simple web page, with feedback at every step.',
            'skills' => ['HTML', 'CSS'],
            'experience_level' => 'beginner',
            'outcomes' => ['Publish a simple web page'],
            'preparation' => 'Bring a laptop.',
            'delivery_format' => 'online',
            'location' => null,
            'duration_minutes' => 60,
            'price' => '750.50',
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    protected function creation(array $fields, string $intent = 'draft', ?string $key = null): array
    {
        return ['creation_key' => $key ?? (string) Str::uuid(), 'intent' => $intent, 'fields' => $fields];
    }

    protected function serviceUri(CoachService $service, string $action = ''): string
    {
        return self::SERVICES.'/'.$service->public_id.($action === '' ? '' : "/{$action}");
    }

    /**
     * @return array<string, mixed> the raw saved row, to prove that nothing was written
     */
    protected function serviceRow(CoachService $service): array
    {
        return CoachService::query()->whereKey($service->getKey())->firstOrFail()->getAttributes();
    }
}
