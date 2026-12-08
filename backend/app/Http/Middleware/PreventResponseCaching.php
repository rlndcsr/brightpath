<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Marks API responses as never cacheable by browsers or shared caches (FR-066).
 *
 * Applied as the outermost middleware of the "api" group, so it also covers error responses
 * (401, 403, 409, 419, 422, 429, 500). The framework's SetCacheHeaders skips non-GET requests,
 * hence this small middleware.
 */
class PreventResponseCaching
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }
}
