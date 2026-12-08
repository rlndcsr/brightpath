<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces the account status on every authenticated request (FR-060, OD-2).
 *
 * A non-active account (suspended, or any unknown value: fail closed) loses its session and every
 * remembered sign-in immediately, and the request is refused with 403.
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->isActive()) {
            self::endAuthentication($request, $user);

            return response()->json(['message' => "This account can't be used right now."], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }

    /**
     * Ends the request's authentication for a non-active account: every remembered sign-in is revoked, the guard
     * is logged out, and the session is invalidated with a new CSRF token.
     */
    public static function endAuthentication(Request $request, User $user): void
    {
        $user->revokeRememberedLogins();

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }
}
