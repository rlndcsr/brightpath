<?php

namespace App\Http\Resources\Coach;

use App\Coach\CoachProfileCompleteness;
use App\Coach\CoachReadinessChecklist;
use App\Coach\CoachStanding;
use App\CoachServices\ServiceList;
use App\Enums\CoachPhotoState;
use App\Enums\ServiceStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The Coach Dashboard of contracts §6 (FR-064 to FR-070, FR-077, FR-095, FR-096): an explicit allowlist, built from
 * saved data only. Reached only by Active and Paused Coaches, so a restriction never appears here. The only
 * metric is the stored number of Published services (Feature 004 FR-056); Upcoming Sessions, Booking Requests and Total
 * Earnings are fixed Coming soon content in the frontend (OD-4c). Every verification type is not_verified and unavailable (FR-095, FR-096).
 *
 * @property CoachStanding $resource
 */
class CoachDashboardResource extends JsonResource
{
    private const VERIFICATION_TYPES = ['identity', 'credential', 'mobile', 'financial'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $standing = $this->resource;
        $profile = $standing->profile;
        $profile->loadMissing(['languages', 'learningAreas', 'skills', 'photo']);

        $photo = $profile->photo?->state === CoachPhotoState::Attached ? $profile->photo : null;
        $account = $request->user()?->profile;

        $services = app(ServiceList::class)->counts($profile);

        return [
            'lifecycle_status' => $profile->lifecycleStatus()?->value,
            'status_revision' => $profile->status_revision,
            'summary' => [
                'account_name' => [
                    'first_name' => $account?->first_name,
                    'last_name' => $account?->last_name,
                ],
                'headline' => $profile->headline,
                'skills' => $profile->skills->pluck('name')->values()->all(),
                'photo' => CoachPhotoResource::ref($photo),
            ],
            'completeness' => app(CoachProfileCompleteness::class)->calculate($profile),
            'checklist' => app(CoachReadinessChecklist::class)->forProfile($profile, $services['all'] > 0),
            'services' => ['published_count' => $services[ServiceStatus::Published->value]],
            'verification' => array_map(
                fn (string $type) => ['type' => $type, 'status' => 'not_verified', 'available' => false],
                self::VERIFICATION_TYPES,
            ),
        ];
    }
}
