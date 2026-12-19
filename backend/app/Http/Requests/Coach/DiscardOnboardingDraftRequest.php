<?php

namespace App\Http\Requests\Coach;

use App\Coach\CoachAccess;
use App\Coach\Support\CoachInput;
use App\Enums\CoachCapability;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * POST /api/v1/coach/onboarding-draft/discard (contracts §2.4; FR-036). Body: exactly {draft_id, revision}.
 *
 * authorize() is the unlocked fast path (404 without a draft, 409 with a profile); validation then accepts only the
 * two tokens ("Reload the page and try again." when missing or malformed, "This field can't be changed here." for
 * any other key). The action re-checks everything from the locked rows.
 */
class DiscardOnboardingDraftRequest extends FormRequest
{
    public function authorize(CoachAccess $access): bool
    {
        $access->require($access->state($this->user()), CoachCapability::DiscardDraft);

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
