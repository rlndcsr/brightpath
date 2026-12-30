<?php

namespace App\Http\Resources\Coach;

use App\Coach\CoachAccess;
use App\Coach\CoachStanding;
use App\CoachServices\Locations\LocationReference;
use App\CoachServices\LockedService;
use App\CoachServices\ServiceAvailability;
use App\CoachServices\ServicePrice;
use App\CoachServices\ServiceRules;
use App\Enums\CoachCapability;
use App\Enums\ServiceStatus;
use App\Models\CoachService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A service as its owner sees it (Feature 004 contracts §2): an explicit allowlist.
 *
 * Never serialized: internal IDs, the owner, the creation key, or anything about a restriction except the generic notice
 * and the explanation authorized for the Coach (FR-047, FR-068). `actions` is display information; every request is
 * decided again under the lock.
 *
 * @property CoachService $resource
 */
class CoachServiceResource extends JsonResource
{
    public const RESTRICTION_NOTICE = 'This service is restricted and currently unavailable.';

    /** @var list<string> */
    private readonly array $declaredAreas;

    /**
     * @param  list<string>|null  $declaredAreas  pass them when building a list, to read them once
     */
    public function __construct(
        CoachService $service,
        private readonly CoachStanding $standing,
        private readonly bool $summary = false,
        ?array $declaredAreas = null,
    ) {
        parent::__construct($service);
        $this->declaredAreas = $declaredAreas ?? LockedService::declaredAreas($standing->profile);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $service = $this->resource;
        $information = $service->information();
        $reasons = app(ServiceAvailability::class)->reasons($service, $this->standing, $this->declaredAreas);

        $fields = [
            'title' => $information['title'],
            'learning_area' => $information['learning_area'],
            'description' => $information['description'],
            'skills' => $information['skills'],
            'experience_level' => $information['experience_level'],
            'outcomes' => $information['outcomes'],
            'preparation' => $information['preparation'],
            'delivery_format' => $information['delivery_format'],
            'location' => $this->location($information),
            'duration_minutes' => $information['duration_minutes'],
            'price' => ServicePrice::format($information['price_centavos']),
        ];

        return [
            'id' => $service->public_id,
            'status' => $service->status?->value,
            'revision' => $service->revision,
            'updated_at' => $service->updated_at?->toIso8601String(),
            'fields' => $this->summary
                ? array_intersect_key($fields, array_flip(['title', 'learning_area', 'delivery_format', 'duration_minutes', 'price']))
                : $fields,
            'issues' => $service->status === ServiceStatus::Archived ? [] : app(ServiceRules::class)->issues($information, $this->declaredAreas),
            'availability' => ['ready' => $reasons === [], 'reasons' => $reasons],
            'restriction' => $service->isRestricted()
                ? ['notice' => self::RESTRICTION_NOTICE, 'explanation' => $service->restriction_explanation]
                : null,
            'actions' => $this->actions($service),
        ];
    }

    /**
     * @param  array<string, mixed>  $information
     * @return array{area: array{id: string, name: string}, city: array{id: string, name: string}|null}|null
     */
    private function location(array $information): ?array
    {
        if ($information['area_id'] === null) {
            return null;
        }

        return app(LocationReference::class)->current($information['area_id'], $information['city_id']) ?? [
            'area' => ['id' => $information['area_id'], 'name' => (string) $information['area_name']],
            'city' => $information['city_id'] === null ? null : ['id' => $information['city_id'], 'name' => (string) $information['city_name']],
        ];
    }

    /**
     * @return array{edit: bool, publish: bool, unpublish: bool, archive: bool}
     */
    private function actions(CoachService $service): array
    {
        $access = app(CoachAccess::class);
        $manage = $access->allows($this->standing, CoachCapability::ManageServices);
        $can = fn (ServiceStatus $target) => $service->status?->canBecome($target) === true;

        return [
            'edit' => $manage && $service->status !== null && $service->status !== ServiceStatus::Archived,
            'publish' => $access->allows($this->standing, CoachCapability::PublishServices) && $can(ServiceStatus::Published) && ! $service->isRestricted(),
            'unpublish' => $manage && $can(ServiceStatus::Unpublished),
            'archive' => $manage && $can(ServiceStatus::Archived),
        ];
    }
}
