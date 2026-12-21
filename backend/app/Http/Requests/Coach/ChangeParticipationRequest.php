<?php

namespace App\Http\Requests\Coach;

use App\Coach\Support\CoachInput;
use App\Enums\CoachCapability;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * POST /api/v1/coach/participation/{pause,resume,deactivate,reactivate} (contracts §7; FR-080 to FR-087).
 *
 * Pause, Resume and Reactivate accept exactly {status_revision}; Deactivate accepts {} (no token). Any other key
 * gives "This field can't be changed here."; a missing or malformed token gives "Reload the page and try again."
 * (422).
 *
 * There is deliberately no unlocked authorize() fast path: the contract's order puts a restriction (403) before a
 * stale token (409) before eligibility (403) before a non-permitted transition (409), and ChangeParticipation
 * decides all of them from the freshly locked rows. The capability is derived from the route, never from the body.
 */
class ChangeParticipationRequest extends FormRequest
{
    public function authorize(): bool
    {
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
            fn (Validator $validator) => CoachInput::collect($validator, fn () => CoachInput::envelope(
                $this->payload(),
                $this->action() === CoachCapability::Deactivate
                    ? []
                    : ['status_revision' => ['required', 'integer', 'min:1']],
            )),
        ];
    }

    /**
     * The lifecycle action named by the route.
     */
    public function action(): CoachCapability
    {
        return match ($this->route()?->getActionMethod()) {
            'pause' => CoachCapability::Pause,
            'resume' => CoachCapability::Resume,
            'deactivate' => CoachCapability::Deactivate,
            'reactivate' => CoachCapability::Reactivate,
        };
    }

    /**
     * @return array<array-key, mixed>
     */
    public function payload(): array
    {
        return $this->request->all();
    }
}
