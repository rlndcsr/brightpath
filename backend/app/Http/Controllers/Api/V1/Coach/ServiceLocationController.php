<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Coach\CoachAccess;
use App\CoachServices\Locations\LocationReference;
use App\Enums\CoachCapability;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/coach/service-locations (Feature 004 contracts §8). An empty list means that no reference is installed.
 * A missing or damaged reference is a 503, never an empty list.
 */
class ServiceLocationController extends Controller
{
    public function __invoke(Request $request, CoachAccess $access, LocationReference $locations): JsonResponse
    {
        $access->require($access->state($request->user()), CoachCapability::ViewServices);

        if (! $locations->available) {
            return response()->json(['message' => 'Locations can\'t be loaded right now. Please try again later.'], 503);
        }

        return response()->json(['data' => ['edition' => $locations->edition, 'areas' => $locations->options()]]);
    }
}
