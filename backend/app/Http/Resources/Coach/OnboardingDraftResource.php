<?php

namespace App\Http\Resources\Coach;

use App\Coach\CoachProfileCompleteness;
use App\Coach\Support\CoachRules;
use App\Enums\CoachPhotoState;
use App\Models\CoachOnboardingDraft;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The onboarding draft of contracts §2.1 (FR-026 to FR-037, FR-070): an explicit allowlist.
 *
 * draft_id is the generation ULID and revision the save token. Never serialized: the internal draft or photo IDs,
 * the owner, timestamps, schema_version or any storage path. fields always carries every key of the data document,
 * in data-model §4 order. photo is the draft's attached photo only (a staged upload is not part of the draft).
 * progress is the backend's draft progress with the FR-064 weights; resume_step follows the draft-validity rule.
 * account_name is the session owner's personal-profile name, read-only here (FR-005).
 *
 * @property CoachOnboardingDraft $resource
 */
class OnboardingDraftResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $draft = $this->resource;
        $data = (array) $draft->data;

        $fields = [];
        foreach (CoachRules::KEYS as $key) {
            $fields[$key] = $data[$key] ?? CoachOnboardingDraft::emptyData()[$key];
        }

        $profile = $request->user()?->profile;
        $photo = $draft->photo?->state === CoachPhotoState::Attached ? $draft->photo : null;

        return [
            'draft' => [
                'draft_id' => $draft->public_id,
                'revision' => $draft->revision,
                'current_step' => $draft->current_step,
                'resume_step' => CoachRules::resumeStep((int) $draft->current_step, $data),
                'fields' => $fields,
                'photo' => CoachPhotoResource::ref($photo),
                'progress' => app(CoachProfileCompleteness::class)->draftProgress($draft),
            ],
            'account_name' => [
                'first_name' => $profile?->first_name,
                'last_name' => $profile?->last_name,
            ],
        ];
    }
}
