<?php

namespace App\Http\Requests\Coach;

use App\Coach\Actions\UpdateCoachProfile;
use App\Coach\CoachAccess;
use App\Coach\Support\CoachInput;
use App\Enums\CoachCapability;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * PATCH /api/v1/coach/profile (contracts §4.2, §9; FR-045 to FR-052).
 *
 * In the contracts §0.3 order: authorize() is the unlocked fast path (404 without a profile, then 403 without
 * EditProfile), then validation (422): the envelope, unknown and protected keys, and the strict rules of every sent
 * field, through the same UpdateCoachProfile::validateInput() the action re-runs. The account always comes from the
 * session; the action decides again from the locked rows.
 */
class UpdateCoachProfileRequest extends FormRequest
{
    public function authorize(CoachAccess $access): bool
    {
        $standing = $access->state($this->user());
        $access->require($standing, CoachCapability::ViewProfile);
        $access->require($standing, CoachCapability::EditProfile);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            fn (Validator $validator) => CoachInput::collect($validator, fn () => UpdateCoachProfile::validateInput($this->payload())),
        ];
    }

    /**
     * The JSON body only; query parameters are never Coach input.
     *
     * @return array<array-key, mixed>
     */
    public function payload(): array
    {
        return $this->request->all();
    }
}
