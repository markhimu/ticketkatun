<?php

use App\Exceptions\ApiException;
use App\Http\Middleware;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware as MiddlewareConfig;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (MiddlewareConfig $middleware): void {
        // The API is token-only (Sanctum bearer tokens; no session cookies, so no CSRF surface).
        // Browser sessions are held by the Nuxt BFF in an HttpOnly cookie. See docs/DECISIONS.md.
        $middleware->prepend(Middleware\RequestId::class);
        $middleware->prepend(Middleware\TrustBffClientIp::class);
        $middleware->append(Middleware\SecurityHeaders::class);
        // Only trust X-Forwarded-For from known proxies (Cloudflare ranges + the Nuxt server). See docs/DEPLOY.md.
        $middleware->trustProxies(at: array_values(array_filter(explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1,::1')))));
        // Organization context must exist before route-model binding so {event} is org-scoped.
        $middleware->prependToPriorityList(SubstituteBindings::class, Middleware\ResolveOrganization::class);
        $middleware->alias([
            'account' => Middleware\EnsureAccountType::class,
            'org' => Middleware\ResolveOrganization::class,
            'platform' => Middleware\RequirePlatformRole::class,
            'password.recent' => Middleware\RequireRecentPassword::class,
            'device' => Middleware\DeviceToken::class,
            'no-store' => Middleware\NoStore::class,
            'public-cache' => Middleware\PublicCache::class,
            'session.timeouts' => Middleware\SessionTimeouts::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule): void {
        // Shared hosting: one cron line runs schedule:run every minute (docs/DEPLOY.md).
        $schedule->command('queue:work --stop-when-empty --max-time=55 --tries=3')
            ->everyMinute()->withoutOverlapping()->runInBackground()
            ->when(fn () => (bool) env('TK_QUEUE_VIA_SCHEDULER', true)); // false on a VPS with supervisor
        $schedule->command('tk:heartbeat')->everyMinute();
        $schedule->command('tk:expire-reservations')->everyMinute()->withoutOverlapping();
        $schedule->command('tk:monitor')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('tk:doctor --alert')->hourly();
        $schedule->command('tk:staff-expiry')->hourly();
        $schedule->command('tk:reminders')->hourly()->withoutOverlapping();
        $schedule->command('tk:cleanup')->dailyAt('03:30');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport([ApiException::class]);
        $exceptions->shouldRenderJsonWhen(fn (Request $r) => $r->is('api/*') || $r->expectsJson());

        $error = fn (string $code, string $message, int $status, array $details = []) => response()->json([
            'error' => ['code' => $code, 'message' => $message, 'details' => (object) $details],
        ], $status);

        $exceptions->render(function (ApiException $e) use ($error) {
            return $error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        });
        $exceptions->render(function (ValidationException $e, Request $r) use ($error) {
            return $error('VALIDATION_FAILED', $e->validator->errors()->first() ?: 'Check the form.', 422, ['fields' => $e->errors()]);
        });
        $exceptions->render(function (AuthenticationException $e, Request $r) use ($error) {
            return $error('UNAUTHENTICATED', 'Please log in.', 401);
        });
        $exceptions->render(function (AuthorizationException $e) use ($error) {
            return $error('FORBIDDEN', 'You are not allowed to do this.', 403);
        });
        $exceptions->render(function (TokenMismatchException $e) use ($error) {
            return $error('CSRF_MISMATCH', 'Your session expired. Reload the page and try again.', 419);
        });
        $exceptions->render(function (ThrottleRequestsException $e) use ($error) {
            return $error('RATE_LIMITED', 'Too many requests. Please wait a moment.', 429, ['retry_after' => (int) ($e->getHeaders()['Retry-After'] ?? 60)]);
        });
        $exceptions->render(function (NotFoundHttpException $e, Request $r) use ($error) {
            if ($r->is('api/*')) {
                return $error('NOT_FOUND', 'Not found.', 404);
            }
        });
        $exceptions->render(function (ModelNotFoundException $e) use ($error) {
            return $error('NOT_FOUND', 'Not found.', 404);
        });
        $exceptions->render(function (Throwable $e, Request $r) use ($error) {
            if (! $r->is('api/*') || config('app.debug')) {
                return null;
            }
            if ($e instanceof HttpExceptionInterface) {
                return $error('HTTP_'.$e->getStatusCode(), 'Request failed.', $e->getStatusCode());
            }

            return $error('SERVER_ERROR', 'Something went wrong. Please try again.', 500);
        });
    })->create();
