<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Coach\CoachAccess;
use App\Coach\CoachException;
use App\Coach\Photos\CoachPhotoStore;
use App\Enums\CoachCapability;
use App\Enums\CoachPhotoState;
use App\Http\Controllers\Controller;
use App\Http\Requests\Coach\UploadCoachPhotoRequest;
use App\Http\Resources\Coach\CoachPhotoResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * The session owner's professional photos (contracts §5.1, §5.2; FR-053 to FR-063).
 *
 * store: the request has run the R9 pipeline; CoachPhotoStore reserves, writes and finalizes the staged photo (S6).
 * show: an owner-scoped query on public_id and user_id with state staged or attached; never route-model binding,
 * findOrFail() or firstOrFail() (research R19, M-5). The bytes come from CoachPhotoStore with server-chosen headers,
 * and every unavailable photo answers the same 404.
 */
class CoachPhotoController extends Controller
{
    private const EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function store(UploadCoachPhotoRequest $request, CoachPhotoStore $store): JsonResponse
    {
        $prepared = $request->prepared();

        $photo = $store->store($request->user(), (string) $prepared->bytes, (string) $prepared->mime, (int) $prepared->width, (int) $prepared->height);

        return response()->json(['data' => ['photo' => CoachPhotoResource::ref($photo)]], 201);
    }

    public function show(Request $request, string $photo, CoachAccess $access, CoachPhotoStore $store): Response
    {
        $user = $request->user();
        $access->require($access->state($user), CoachCapability::ViewPhoto);

        $found = $store->findOwned($user, $photo, [CoachPhotoState::Staged, CoachPhotoState::Attached])
            ?? throw CoachException::photoNotFound();

        $extension = self::EXTENSIONS[$found->mime] ?? null;
        if ($extension === null) {
            // Fail closed on an unexpected stored type: never serve it under a guessed Content-Type.
            Log::warning('Coach photo type unsupported.', ['photo' => $found->public_id]);

            throw CoachException::photoNotFound();
        }

        $bytes = $store->contents($found) ?? throw CoachException::photoNotFound();

        return response($bytes, 200, [
            'Content-Type' => $found->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="photo.'.$extension.'"',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cross-Origin-Resource-Policy' => 'same-site',
        ]);
    }
}
