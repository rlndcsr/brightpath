<?php

namespace App\CoachServices\Actions;

use App\Coach\CoachAccess;
use App\Coach\CoachException;
use App\Coach\Support\CoachInput;
use App\CoachServices\LockedService;
use App\CoachServices\ServiceRules;
use App\Enums\CoachCapability;
use App\Enums\ServiceStatus;
use App\Models\CoachService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Save the information of an existing service (Feature 004 FR-017, FR-021 to FR-023, FR-046, FR-067). The status and any
 * restriction never change here. A Published service must stay publication-complete.
 */
final class UpdateService
{
    public function __construct(
        private readonly CoachAccess $access,
        private readonly ServiceRules $rules,
    ) {}

    /**
     * @param  array<array-key, mixed>  $input  {revision, fields}
     *
     * @throws ValidationException|CoachException
     */
    public function handle(User $user, string $publicId, array $input): CoachService
    {
        $envelope = CoachInput::envelope($input, [
            'revision' => ['required', 'integer', 'min:1'],
            'fields' => ['present', 'array'],
        ]);

        return DB::transaction(function () use ($user, $publicId, $envelope) {
            $locked = LockedService::acquire($user, $publicId, $this->access, CoachCapability::ManageServices);
            $service = $locked->service;

            if ($service->status === ServiceStatus::Archived) {
                throw CoachException::serviceArchived();
            }
            if ($service->revision !== (int) $envelope['revision']) {
                throw CoachException::stale();
            }
            $complete = match ($service->status) {
                ServiceStatus::Draft, ServiceStatus::Unpublished => false,
                ServiceStatus::Published => true,
                default => throw CoachException::serviceTransitionNotPermitted(),
            };

            ['document' => $document, 'errors' => $errors] = $this->rules->evaluate(
                $envelope['fields'], $service->information(), LockedService::declaredAreas($locked->profile), $complete,
            );
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $service->setInformation($document);
            $service->revision = $service->revision + 1;
            $service->save();

            return $service->refresh();
        });
    }
}
