<?php

namespace App\CoachServices\Actions;

use App\Coach\CoachAccess;
use App\Coach\CoachException;
use App\Coach\Support\CoachInput;
use App\CoachServices\LockedService;
use App\CoachServices\ServiceRules;
use App\Enums\CoachCapability;
use App\Enums\ServiceStatus;
use App\Models\CoachProfile;
use App\Models\CoachService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The first save of a service, as a Draft or published directly (Feature 004 FR-018, FR-021, FR-024, FR-032).
 *
 * The client's creation key identifies one submission. A repeat never creates a second service: it returns the existing
 * one when that still equals the submission, and otherwise reports that the service already exists, so newer input is
 * neither lost nor silently ignored (research R5).
 */
final class CreateService
{
    public const CREATED = 'created';

    public const REPEATED = 'repeated';

    public const ALREADY_CREATED = 'already_created';

    public function __construct(
        private readonly CoachAccess $access,
        private readonly ServiceRules $rules,
    ) {}

    /**
     * @param  array<array-key, mixed>  $input  {creation_key, intent, fields}
     * @return array{outcome: self::*, service: CoachService}
     *
     * @throws ValidationException|CoachException
     */
    public function handle(User $user, array $input): array
    {
        $envelope = CoachInput::envelope($input, [
            'creation_key' => ['required', 'string', 'uuid'],
            'intent' => ['required', 'string', 'in:draft,publish'],
            'fields' => ['present', 'array'],
        ]);
        $key = strtolower($envelope['creation_key']);
        $publish = $envelope['intent'] === 'publish';
        $capability = $publish ? CoachCapability::PublishServices : CoachCapability::ManageServices;

        return DB::transaction(function () use ($user, $envelope, $key, $publish, $capability) {
            $profile = LockedService::profile($user, $this->access, $capability);
            $status = $publish ? ServiceStatus::Published : ServiceStatus::Draft;
            $declared = LockedService::declaredAreas($profile);

            // A plain read is enough: the account lock above serializes this Coach's creations. A locking read would find no
            // row and take a gap lock, on which another Coach's simultaneous creation could deadlock.
            $existing = CoachService::query()->where('coach_profile_id', $profile->getKey())
                ->where('creation_key', $key)->first();
            if ($existing !== null) {
                return [
                    'outcome' => $this->equals($existing, $envelope['fields'], $status, $declared) ? self::REPEATED : self::ALREADY_CREATED,
                    'service' => $existing,
                ];
            }

            ['document' => $document, 'errors' => $errors] = $this->rules->evaluate($envelope['fields'], null, $declared, $publish);
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            return ['outcome' => self::CREATED, 'service' => $this->insert($profile, $key, $status, $document)];
        });
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function insert(CoachProfile $profile, string $key, ServiceStatus $status, array $document): CoachService
    {
        $service = new CoachService;
        $service->coach_profile_id = $profile->getKey();
        $service->creation_key = $key;
        $service->status = $status;
        $service->revision = 1;
        $service->setInformation($document);
        $service->save();

        return $service->refresh();
    }

    /**
     * @param  array<array-key, mixed>  $fields
     * @param  list<string>  $declared
     */
    private function equals(CoachService $existing, array $fields, ServiceStatus $status, array $declared): bool
    {
        $saved = $existing->information();
        // The full submission replaces every field, so absent keys count as empty here, as they did at creation.
        $submission = [...array_fill_keys(ServiceRules::KEYS, null), ...$fields];
        ['document' => $document, 'errors' => $errors] = $this->rules->evaluate($submission, $saved, $declared, false);

        return $errors === [] && $existing->status === $status && $document === $saved;
    }
}
