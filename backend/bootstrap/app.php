<?php

use App\Helpers\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\LostConnectionDetector;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // WebSocket channel auth at POST /api/broadcasting/auth: under /api so it
    // reaches Laravel (not the SPA catch-all) and rides the dev proxy, and
    // behind the same token + subscription gates as the dashboard it feeds.
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum', 'verified.email', 'restaurant.active', 'subscribed']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Railway (and any hosting) terminates TLS at its proxy; trust it so
        // generated URLs use https and the real client IP.
        $middleware->trustProxies(at: '*');
        // ...with the visitor's address taken from Railway's X-Real-Ip.
        $middleware->prepend(\App\Http\Middleware\UseRailwayClientIp::class);

        // Answer in the visitor's language (Accept-Language: en | ru | hy).
        $middleware->api(prepend: [
            \App\Http\Middleware\SetLocale::class,
        ]);

        $middleware->alias([
            'super-admin' => \App\Http\Middleware\EnsureSuperAdmin::class,
            'subscribed' => \App\Http\Middleware\EnsureSubscribed::class,
            'verified.email' => \App\Http\Middleware\EnsureEmailVerified::class,
            'restaurant.active' => \App\Http\Middleware\EnsureRestaurantActive::class,
            'billing' => \App\Http\Middleware\EnsureBillingEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Report unhandled exceptions to Sentry (a no-op without SENTRY_LARAVEL_DSN).
        Integration::handles($exceptions);

        // While the database is unreachable every request, worker and scheduled
        // command fails the same way: one alert per 10 minutes says it all.
        $exceptions->throttle(fn (QueryException $e) => (new LostConnectionDetector)->causedByLostConnection($e)
            ? Limit::perMinutes(10, 1)->by('database-unreachable')
            : null);

        // Render every exception on API/JSON requests using the standard envelope.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null; // Fall back to default (HTML) handling for web routes.
            }

            return match (true) {
                // Rule messages come from lang/<locale>/validation.php already;
                // hand-written ones (withMessages, closures) are English text
                // looked up in lang/<locale>.json.
                $e instanceof ValidationException => ApiResponse::validationError(
                    array_map(
                        fn (array $messages) => array_map(fn (string $m) => __($m), $messages),
                        $e->errors(),
                    ),
                ),
                $e instanceof AuthenticationException => ApiResponse::unauthorized(),
                $e instanceof AuthorizationException => ApiResponse::forbidden(),
                $e instanceof ModelNotFoundException,
                $e instanceof NotFoundHttpException => ApiResponse::notFound(),
                // Rate limits (throttle:*): a readable, translated message
                // with the Retry-After header the limiter computed.
                $e instanceof ThrottleRequestsException => ApiResponse::error(
                    __('Too many attempts. Please wait a minute and try again.'),
                    [],
                    Response::HTTP_TOO_MANY_REQUESTS
                )->withHeaders($e->getHeaders()),
                $e instanceof HttpExceptionInterface => ApiResponse::error(
                    $e->getMessage() ?: 'HTTP error.',
                    [],
                    $e->getStatusCode()
                ),
                default => ApiResponse::error(
                    // Never a raw PHP message outside debug: Sentry has the details.
                    config('app.debug') ? $e->getMessage() : 'Something went wrong on our side. Please try again in a moment.',
                    [],
                    Response::HTTP_INTERNAL_SERVER_ERROR
                ),
            };
        });
    })->create();
