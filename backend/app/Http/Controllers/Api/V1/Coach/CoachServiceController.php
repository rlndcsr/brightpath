<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Coach\CoachAccess;
use App\Coach\CoachStanding;
use App\CoachServices\Actions\ChangeServiceStatus;
use App\CoachServices\Actions\CreateService;
use App\CoachServices\Actions\UpdateService;
use App\CoachServices\LockedService;
use App\CoachServices\ServiceList;
use App\Enums\CoachCapability;
use App\Enums\ServiceStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Coach\CoachServiceResource;
use App\Models\CoachService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The session owner's services (Feature 004 contracts/services-api.md). Thin: an unlocked capability check as a fast path,
 * then the domain action, which decides everything again from the locked rows. Only the JSON body is Coach input.
 */
class CoachServiceController extends Controller
{
    public function __construct(private readonly CoachAccess $access) {}

    public function index(Request $request, ServiceList $list): JsonResponse
    {
        $standing = $this->standing($request, CoachCapability::ViewServices);
        $query = Validator::make($request->query(), [
            'status' => ['sometimes', 'string', Rule::in(['all', ...array_column(ServiceStatus::cases(), 'value')])],
            'search' => ['sometimes', 'nullable', 'string', 'max:80', fn (string $attribute, mixed $value, \Closure $fail) => ! is_string($value) || mb_check_encoding($value, 'UTF-8') || $fail('Search with up to 80 characters.')],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ], [
            'status.*' => 'Choose a status from the list.',
            'search.*' => 'Search with up to 80 characters.',
            'page.*' => 'Choose a page from the list.',
        ])->validate();

        $page = $list->page($standing->profile, ServiceStatus::tryFrom($query['status'] ?? 'all'), $query['search'] ?? null, (int) ($query['page'] ?? 1));
        $areas = LockedService::declaredAreas($standing->profile);

        return response()->json([
            'data' => $page['services']->map(fn (CoachService $service) => new CoachServiceResource($service, $standing, true, $areas))->values(),
            'meta' => [
                'page' => $page['page'],
                'per_page' => ServiceList::PER_PAGE,
                'total' => $page['total'],
                'last_page' => $page['last_page'],
                'counts' => $list->counts($standing->profile),
            ],
        ]);
    }

    public function store(Request $request, CreateService $create): JsonResponse
    {
        $this->standing($request, CoachCapability::ManageServices);
        ['outcome' => $outcome, 'service' => $service] = $create->handle($request->user(), $request->request->all());

        if ($outcome === CreateService::ALREADY_CREATED) {
            return response()->json([
                'message' => 'This service was already created. Your latest changes are not saved yet.',
                'code' => CreateService::ALREADY_CREATED,
                'data' => $this->resource($request, $service),
            ], 409);
        }

        return $this->saved($request, $service, $service->status === ServiceStatus::Published ? 'Service published.' : 'Draft saved.',
            $outcome === CreateService::CREATED ? 201 : 200);
    }

    public function show(Request $request, string $service): JsonResponse
    {
        $standing = $this->standing($request, CoachCapability::ViewServices);

        return response()->json(['data' => new CoachServiceResource(LockedService::find($standing->profile, $service), $standing)]);
    }

    public function update(Request $request, string $service, UpdateService $update): JsonResponse
    {
        $this->standing($request, CoachCapability::ManageServices);
        $saved = $update->handle($request->user(), $service, $request->request->all());

        return $this->saved($request, $saved, $saved->status === ServiceStatus::Draft ? 'Draft saved.' : 'Changes saved.');
    }

    public function publish(Request $request, string $service, ChangeServiceStatus $change): JsonResponse
    {
        $this->standing($request, CoachCapability::PublishServices);

        return $this->saved($request, $change->publish($request->user(), $service, $request->request->all()), 'Service published.');
    }

    public function unpublish(Request $request, string $service, ChangeServiceStatus $change): JsonResponse
    {
        $this->standing($request, CoachCapability::ManageServices);

        return $this->saved($request, $change->unpublish($request->user(), $service, $request->request->all()), 'Service unpublished.');
    }

    public function archive(Request $request, string $service, ChangeServiceStatus $change): JsonResponse
    {
        $this->standing($request, CoachCapability::ManageServices);

        return $this->saved($request, $change->archive($request->user(), $service, $request->request->all()), 'Service archived.');
    }

    private function standing(Request $request, CoachCapability $capability): CoachStanding
    {
        $standing = $this->access->state($request->user());
        $this->access->require($standing, $capability);

        return $standing;
    }

    private function saved(Request $request, CoachService $service, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['message' => $message, 'data' => $this->resource($request, $service)], $status);
    }

    /** The standing is read again, because it may have changed while the write waited for its lock. */
    private function resource(Request $request, CoachService $service): CoachServiceResource
    {
        return new CoachServiceResource($service, $this->access->state($request->user()->fresh()));
    }
}
