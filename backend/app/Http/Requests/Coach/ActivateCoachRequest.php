<?php

namespace App\Http\Requests\Coach;

use App\Coach\CoachAccess;
use App\Coach\Support\CoachInput;
use App\Enums\CoachCapability;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * POST /api/v1/coach/onboarding-draft/activate (contracts §3; FR-038 to FR-042, FR-013). Body: exactly
 * {draft_id, revision}.
 *
 * authorize() is the unlocked fast path in the contract's order (M-14): a profile → 409, no draft → 404, not
 * eligible → 403 "Coach activation isn't available yet. Your draft is saved." Validation then accepts only the two
 * tokens. ActivateCoach re-checks everything from the freshly locked rows and applies the strict rules to the SAVED
 * draft, never to request content (US2 scenario 13).
 */
class ActivateCoachRequest extends FormRequest
{
    public function authorize(CoachAccess $access): bool
    {
        $access->require($access->state($this->user()), CoachCapability::Activate);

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
            fn (Validator $validator) => CoachInput::collect($validator, fn () => CoachInput::draftTokens($this->payload())),
        ];
    }

    /**
     * @return array<array-key, mixed>
     */
    public function payload(): array
    {
        return $this->request->all();
    }
}
