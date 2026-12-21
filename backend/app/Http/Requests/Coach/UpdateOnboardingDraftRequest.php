<?php

namespace App\Http\Requests\Coach;

use App\Coach\Actions\SaveOnboardingDraft;
use App\Coach\CoachAccess;
use App\Coach\Support\CoachInput;
use App\Enums\CoachCapability;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * PATCH /api/v1/coach/onboarding-draft (contracts §2.3, §9; FR-027 to FR-036, FR-049).
 *
 * In the contracts §0.3 order: authorize() is the unlocked fast path (404 without a draft, 409 with a profile), then
 * validation (422): the tokens and step, unknown-key rejection, normalization and the draft rules of CoachRules,
 * through the same SaveOnboardingDraft::validateInput() the action re-runs. Nothing about the account comes from the
 * body: the controller always acts for the session user, and the action decides again from the locked rows.
 */
class UpdateOnboardingDraftRequest extends FormRequest
{
    public function authorize(CoachAccess $access): bool
    {
        $access->require($access->state($this->user()), CoachCapability::SaveDraft);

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
            fn (Validator $validator) => CoachInput::collect($validator, fn () => SaveOnboardingDraft::validateInput($this->payload())),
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
