<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureGuest;
use App\Http\Middleware\EnsureRememberedLoginIsCurrent;
use App\Http\Middleware\PreventResponseCaching;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // First-party SPA authentication with Sanctum session cookies (D-AUTH.1, research R11).
        $middleware->statefulApi();

        // Outermost on every API route, so error responses (401, 419, 429, 500) are never cacheable either.
        $middleware->prependToGroup('api', PreventResponseCaching::class);

        $middleware->alias([
            'auth.no-store' => PreventResponseCaching::class,
            'guest.api' => EnsureGuest::class,
            'account.active' => EnsureAccountIsActive::class,
            'remember.current' => EnsureRememberedLoginIsCurrent::class,
        ]);

        // The remembered-login check must run before authentication (and therefore before throttling),
        // which the framework would otherwise sort ahead of non-priority middleware (research R19).
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: EnsureRememberedLoginIsCurrent::class,
        );

        // The API never redirects unauthenticated requests; it answers 401 JSON.
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Feature 003 (TC-3, research R18): the verification token is never flashed to the session with old input.
        $exceptions->dontFlash('token');

        // Database failures are reported redacted (Feature 002, TD-10, research R19, M-6). The default report would
        // log the driver message and the SQL with its bindings interpolated (emails, profile text, password hashes),
        // and driver messages can embed values themselves. Only these values are logged: the class, SQLSTATE, driver
        // code, connection name, operation category (from the first SQL keyword) and the first application frame.
        // Never the message, the SQL (raw or interpolated), bindings, or a trace with arguments. Covers
        // UniqueConstraintViolationException too; a caught exception (RegisterController's race) is not reported.
        $exceptions->report(function (QueryException $e) {
            $keyword = strtolower((string) strtok(ltrim($e->getSql()), " \t\r\n("));
            $operation = match ($keyword) {
                'select', 'insert', 'update', 'delete' => $keyword,
                'create', 'alter', 'drop', 'truncate', 'rename' => 'ddl',
                default => 'other',
            };

            $appPath = app_path().DIRECTORY_SEPARATOR;
            $frame = null;
            foreach ([['file' => $e->getFile(), 'line' => $e->getLine()], ...$e->getTrace()] as $candidate) {
                if (isset($candidate['file'], $candidate['line']) && str_starts_with($candidate['file'], $appPath)) {
                    $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($candidate['file'], strlen($appPath)));
                    $frame = 'app/'.$relative.':'.$candidate['line'];
                    break;
                }
            }

            Log::error('Database query failed.', [
                'exception' => $e::class,
                'sqlstate' => is_string($e->errorInfo[0] ?? null) ? $e->errorInfo[0] : null,
                'driver_code' => is_int($e->errorInfo[1] ?? null) || is_string($e->errorInfo[1] ?? null) ? $e->errorInfo[1] : null,
                'connection' => $e->getConnectionName(),
                'operation' => $operation,
                'frame' => $frame,
            ]);
        })->stop();

        // API error bodies never expose exception classes, traces, file paths, or SQL, even with
        // APP_DEBUG=true (FR-065). Exceptions are still reported (logged) as usual.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            if ($e instanceof AuthenticationException
                || $e instanceof ValidationException
                || $e instanceof HttpResponseException) {
                return null;
            }

            // Errors raised before the route middleware (e.g. the global post-size check's 413) never reach
            // PreventResponseCaching, so the bodies built here carry the no-store headers themselves (Feature 002
            // contracts §0.2: every response, including errors).
            $noStore = ['Cache-Control' => 'no-store, private', 'Pragma' => 'no-cache'];

            if ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500) {
                $status = $e->getStatusCode();
                $headers = array_merge($e->getHeaders(), $noStore);

                $message = match ($status) {
                    // Feature 002 contracts §0.4: an oversized body answers the framework status text.
                    413 => Response::$statusTexts[413],
                    419 => 'Your session expired. Please try again.',
                    429 => 'Too many requests. Try again in '.($headers['Retry-After'] ?? 60).' seconds.',
                    default => $e->getMessage() !== '' ? $e->getMessage() : (Response::$statusTexts[$status] ?? 'Request failed.'),
                };

                return response()->json(['message' => $message], $status, $headers);
            }

            return response()->json(['message' => 'Something went wrong. Please try again.'], 500, $noStore);
        });
    })->create();
