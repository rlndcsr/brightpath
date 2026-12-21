<?php

namespace App\Http\Resources\Coach;

use App\Coach\CoachStanding;
use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The professional profile of contracts §4.1 (FR-043 to FR-052): an explicit allowlist.
 *
 * Never serialized: IDs, the owner, timestamps, the activation basis, status_revision, eligibility or anything about a
 * restriction. read_only is true for Deactivated, Suspended and ineligible Coaches, and then revision is omitted. A
 * Suspended Coach receives exactly this allowlist plus the generic status_explanation, with lifecycle_status
 * "suspended" and never the underlying participation status (FR-090, CR-1). The account name is the personal
 * profile's first and last name, read-only here (FR-005, TD-13).
 *
 * @property CoachStanding $resource
 */
class CoachProfileResource extends JsonResource
{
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
        $readOnly = ! in_array($standing->state, [CoachState::Active, CoachState::Paused], true);

        $data = [
            'profile' => [
                'headline' => $profile->headline,
                'introduction' => $profile->introduction,
                'languages' => $profile->languages->pluck('language')->values()->all(),
                'learning_areas' => $profile->learningAreas->pluck('learning_area')->values()->all(),
                'skills' => $profile->skills->pluck('name')->values()->all(),
                'experience' => $profile->experience,
                'education' => $profile->education,
                'certifications' => $profile->certifications,
                'portfolio_links' => array_values((array) $profile->portfolio_links),
                'photo' => CoachPhotoResource::ref($photo),
            ],
            'account_name' => [
                'first_name' => $account?->first_name,
                'last_name' => $account?->last_name,
            ],
            'lifecycle_status' => $profile->lifecycleStatus()?->value,
            'read_only' => $readOnly,
        ];

        if (! $readOnly) {
            $data['revision'] = $profile->revision;
        }

        if ($standing->state === CoachState::Suspended) {
            $data['status_explanation'] = CoachStatusResource::SUSPENDED_EXPLANATION;
        }

        return $data;
    }
}
