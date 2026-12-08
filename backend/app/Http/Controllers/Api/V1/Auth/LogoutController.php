<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * POST /api/v1/auth/logout (US7; FR-061; research R18).
 *
 * Ends the server session and revokes every remembered sign-in for the account. Because Laravel keeps one
 * remember token per account, this signs out remembered sessions on all devices (accepted limitation, OD-1).
 * It needs only an authenticated session, so a restricted (non-active) account can always sign itself out.
 */
class LogoutController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            $user->revokeRememberedLogins();
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => "You've been signed out."]);
    }
}
