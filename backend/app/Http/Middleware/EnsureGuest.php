<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guest-only API endpoints answer 409 when an active account is already authenticated (FR-064).
 * The framework "guest" middleware redirects instead, which is unsuitable for a JSON API.
 *
 * A non-active account is never treated as signed in here (FR-060): its session and every remembered sign-in
 * are ended first, and the request continues as a guest. Otherwise a suspended account with a live session or
 * Remember Me cookie would keep getting 409 on Sign In and Sign Up until it reached a protected endpoint.
 */
class EnsureGuest
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');

        if ($guard->check()) {
            $user = $guard->user();

            if (! $user instanceof User || $user->isActive()) {
                return response()->json(['message' => "You're already signed in."], Response::HTTP_CONFLICT);
            }

            EnsureAccountIsActive::endAuthentication($request, $user);
        }

        return $next($request);
    }
}
