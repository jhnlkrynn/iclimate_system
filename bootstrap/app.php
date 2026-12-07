<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\ReadPreparedPredictionsOnly;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetFarmerLanguage;
use App\Http\Middleware\TrackUserActivity;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Database\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            SecurityHeaders::class,
            // A deactivated account is signed out on its next request, not only refused at the next login.
            EnsureAccountIsActive::class,
            TrackUserActivity::class,
            // No page request trains or rebuilds a model; it reads what the scheduled jobs prepared.
            ReadPreparedPredictionsOnly::class,
            // MAO/IT – Kaye: the agricultural pages are not IT pages; an IT account that opens one goes to the IT dashboard.
            // Manuscript – Naicel (2026-10-08): Maintenance mode and Roles & Permissions (System Settings; no query).
            \App\Http\Middleware\SystemMaintenanceMode::class,
            \App\Http\Middleware\CheckModuleAccess::class,
            // Panel revision 4.4 A: an account on the default MAO password chooses its own first.
            \App\Http\Middleware\EnsurePasswordChanged::class,
            \App\Http\Middleware\EnsurePrivacyAgreed::class,
            SetFarmerLanguage::class,
        ]);

        $middleware->api(append: [
            EnsureAccountIsActive::class,
            ReadPreparedPredictionsOnly::class,
        ]);

        // A signed-in user who opens a guest-only page (register, the login form post, forgot password) goes to their
        // own role dashboard, as after logging in (AuthenticatedSessionController::store()).
        $middleware->redirectUsersTo(fn (\Illuminate\Http\Request $request) => route($request->user()->dashboardRoute()));

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'farmer.language' => SetFarmerLanguage::class,
            'farmer.redirect' => \App\Http\Middleware\RedirectFarmers::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request, Throwable $exception): bool => $request->is('api/*') || $request->expectsJson());
        // Every reported error says where it happened and for which role (a fatal timeout otherwise logs only the
        // user id). No input, headers, cookies or tokens: only the request line and the route.
        $exceptions->context(function (): array {
            $request = app()->bound('request') ? request() : null;
            if ($request === null || $request->route() === null) {                 // commands and queue jobs
                return [];
            }

            return array_filter([
                'path' => '/'.ltrim($request->path(), '/'),
                'method' => $request->method(),
                'route' => $request->route()?->getName(),
                'role' => rescue(fn () => $request->user()?->role, null, false),
                'request_id' => $request->headers->get('X-Request-Id'),
            ], fn ($value) => $value !== null && $value !== '');
        });

        $exceptions->render(function (Throwable $exception, Request $request) {
            // A whole request over post_max_size: say what the limit is instead of a bare 413 (the form's own
            // size rules can't run, because PHP dropped the body).
            if ($exception instanceof \Illuminate\Http\Exceptions\PostTooLargeException) {
                $limit = \App\Support\UploadSizeMessage::humanSize((int) floor(\App\Support\UploadSizeMessage::serverLimitBytes() / 1024));
                $message = __('The file is too large. Uploads must not be greater than :size in total. Choose a smaller file and try again.', ['size' => $limit]);
                // TC-FED-005 (2026-12-07): on the feed and in messages the only thing that big is an attachment.
                if ($request->is('community-feed*', 'messages*', 'farmer/announcements*')) {
                    $message = \App\Support\UploadSizeMessage::attachmentMessage();
                }

                if ($request->is('api/*') || $request->expectsJson()) {
                    return response()->json(['message' => $message, 'errors' => ['file' => [$message]]], 413);
                }

                return response()->view('errors.413', ['message' => $message], 413);
            }

            // A database outage must not turn every database-backed page into the generic 500 screen.
            // Only an unreachable or dropped connection counts as an outage: any other database error
            // (bad SQL, missing table) is a bug and goes through the normal 500 path, so it is not
            // disguised as "Data Service Unavailable". With APP_DEBUG on, Laravel shows the real exception.
            if (config('app.debug')) {
                return null;
            }

            $lostConnection = app(\Illuminate\Contracts\Database\LostConnectionDetector::class);

            // Walk the exception chain because Laravel commonly wraps PDOException in QueryException.
            for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
                $unavailable = $current instanceof ConnectionException
                    || $current instanceof \Illuminate\Database\LostConnectionException
                    // SQLSTATE class 08 = connection exception (e.g. 08006 could not connect). A failed connect
                    // carries the driver's code (7), so the state is read from the message as well: a connect
                    // that timed out or was refused is not in Laravel's lost-connection list. 2002 is MySQL's
                    // "can not connect to the server".
                    || ($current instanceof \PDOException && (str_starts_with((string) $current->getCode(), '08') || str_contains($current->getMessage(), 'SQLSTATE[08') || str_contains($current->getMessage(), 'SQLSTATE[HY000] [2002]') || $lostConnection->causedByLostConnection($current)));

                if (! $unavailable) {
                    continue;
                }

                Log::error('Database unavailable while handling a request.', [
                    'url' => $request->fullUrl(),
                    'method' => $request->method(),
                    'exception' => $exception::class,
                    'message' => \App\Support\LogScrubber::scrub($exception->getMessage()),
                ]);

                if ($request->is('api/*') || $request->expectsJson()) {
                    return response()->json([
                        'message' => 'The data service is temporarily unavailable. Please try again shortly.',
                    ], 503);
                }

                return response()->view('errors.503', [
                    'exception' => $exception,
                    'title' => 'Data Service Unavailable',
                    'message' => 'The data service is temporarily unavailable. Please try again shortly.',
                ], 503);
            }

            if (! $exception instanceof HttpExceptionInterface || $exception->getStatusCode() !== 505) {
                return null;
            }

            Log::warning('HTTP 505 intercepted before response rendering.', [
                'url' => $request->fullUrl(),
                'method' => $request->method(),
                'ip' => $request->ip(),
                'user_id' => $request->user()?->id,
                'message' => \App\Support\LogScrubber::scrub($exception->getMessage()),
            ]);

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'The request could not be processed because of an unsupported HTTP version.',
                ], 400);
            }

            return response()->view('errors.500', [
                'exception' => $exception,
            ], 500);
        });
    })->create();
