<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps sessions that were restored from a Remember Me cookie within the server-side bound (OD-1, R19).
 *
 * Runs before authentication on every auth endpoint (it is placed ahead of AuthenticatesRequests in the
 * middleware priority list). It acts only on remember-derived sessions:
 *
 * - When the current request restored the user from the recaller cookie, the bound
 *   (users.remember_expires_at) is copied into the session as "auth.remembered_until".
 * - When the session carries that marker and the marker or the account's current bound is missing or past
 *   (expired, signed out elsewhere, or revoked), every remembered sign-in is revoked, the session is ended,
 *   and the request continues as a guest. Protected routes then answer 401; guest routes proceed normally.
 *
 * Sessions created by a password Sign In carry no marker and are never affected; they follow the
 * ordinary session lifetime.
 */
class EnsureRememberedLoginIsCurrent
{
    public const SESSION_KEY = 'auth.remembered_until';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }

        $guard = Auth::guard('web');
        $session = $request->session();
        $user = $guard->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        if ($guard->viaRemember()) {
            $session->put(self::SESSION_KEY, $user->remember_expires_at?->getTimestamp());
        }

        if (! $session->has(self::SESSION_KEY)) {
            return $next($request);
        }

        $until = $session->get(self::SESSION_KEY);

        if (! is_int($until) || $until <= now()->getTimestamp() || ! $user->hasCurrentRememberedLogin()) {
            $user->revokeRememberedLogins();
            $guard->logout();
            $session->invalidate();
            $session->regenerateToken();
        }

        return $next($request);
    }
}
