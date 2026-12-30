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
 * Publish, unpublish and archive (Feature 004 FR-029 to FR-038).
 *
 * Publishing saves any submitted changes and the Published status as one write; if anything is refused, neither
 * changes. A repeated request is refused with 409 and has no effect (research R6). Unpublishing and archiving never
 * depend on completeness or a restriction (FR-035).
 */
final class ChangeServiceStatus
{
    public function __construct(
        private readonly CoachAccess $access,
        private readonly ServiceRules $rules,
    ) {}

    /**
     * @param  array<array-key, mixed>  $input  {revision, fields?}
     *
     * @throws ValidationException|CoachException
     */
    public function publish(User $user, string $publicId, array $input): CoachService
    {
        return $this->change($user, $publicId, ServiceStatus::Published, CoachCapability::PublishServices, CoachInput::envelope($input, [
            'revision' => ['required', 'integer', 'min:1'],
            'fields' => ['sometimes', 'array'],
        ]));
    }

    /**
     * @param  array<array-key, mixed>  $input  {revision}
     *
     * @throws ValidationException|CoachException
     */
    public function unpublish(User $user, string $publicId, array $input): CoachService
    {
        return $this->withdraw($user, $publicId, ServiceStatus::Unpublished, $input);
    }

    /**
     * @param  array<array-key, mixed>  $input  {revision}
     *
     * @throws ValidationException|CoachException
     */
    public function archive(User $user, string $publicId, array $input): CoachService
    {
        return $this->withdraw($user, $publicId, ServiceStatus::Archived, $input);
    }

    /**
     * @param  array<array-key, mixed>  $input
     */
    private function withdraw(User $user, string $publicId, ServiceStatus $target, array $input): CoachService
    {
        return $this->change($user, $publicId, $target, CoachCapability::ManageServices, CoachInput::envelope($input, [
            'revision' => ['required', 'integer', 'min:1'],
        ]));
    }

    /**
     * @param  array<string, mixed>  $envelope
     */
    private function change(User $user, string $publicId, ServiceStatus $target, CoachCapability $capability, array $envelope): CoachService
    {
        return DB::transaction(function () use ($user, $publicId, $target, $capability, $envelope) {
            $locked = LockedService::acquire($user, $publicId, $this->access, $capability);
            $service = $locked->service;

            if ($service->status === ServiceStatus::Archived) {
                throw CoachException::serviceArchived();
            }
            if ($service->revision !== (int) $envelope['revision']) {
                throw CoachException::stale();
            }
            if ($service->status?->canBecome($target) !== true) {
                throw match (true) {
                    $service->status === ServiceStatus::Published && $target === ServiceStatus::Archived => CoachException::unpublishBeforeArchiving(),
                    default => CoachException::serviceTransitionNotPermitted(),
                };
            }

            if ($target === ServiceStatus::Published) {
                if ($service->isRestricted()) {
                    throw CoachException::serviceRestricted();
                }

                ['document' => $document, 'errors' => $errors] = $this->rules->evaluate(
                    $envelope['fields'] ?? [], $service->information(), LockedService::declaredAreas($locked->profile), true,
                );
                if ($errors !== []) {
                    throw ValidationException::withMessages($errors);
                }
                $service->setInformation($document);
            }

            $service->status = $target;
            $service->revision = $service->revision + 1;
            $service->save();

            return $service->refresh();
        });
    }
}
