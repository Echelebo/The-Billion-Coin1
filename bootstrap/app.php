
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        then: function () {
            // User routes
            Route::middleware('web')
                ->name('user.')
                ->group(base_path('routes/user.php'));

            // Utility routes
            Route::middleware('web')
                ->prefix('utils')
                ->name('utils.')
                ->group(base_path('routes/utils.php'));

            // API v1 routes
            Route::middleware('api')
                ->prefix('api/v1')
                ->name('api.v1.')
                ->group(base_path('routes/apis/v1.php'));

            // Admin routes
            Route::middleware('web')
                ->prefix('admin')
                ->name('admin.')
                ->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {

        $middleware->trustProxies(at: '*');

        // Append custom middleware to web middleware group
        $middleware->web(append: [
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\PlatformGuardMiddleware::class,
        ]);

        // Register middleware aliases
        $middleware->alias([
            'otp.verified' => \App\Http\Middleware\OtpVerified::class,
            'admin.otp.verified' => \App\Http\Middleware\AdminOtpVerified::class,
            'user.status' => \App\Http\Middleware\CheckUserStatus::class,
            'user.kyc' => \App\Http\Middleware\KycMiddleware::class,
            'sandbox' => \App\Http\Middleware\SandBoxModeMiddleware::class,

            // Wallet ID approval middleware
            'wallet.approved' => \App\Http\Middleware\EnsureWalletApproved::class,
        ]);

        // Redirect unauthenticated visitors
        $middleware->redirectGuestsTo(function ($request) {

            // Admin routes → admin login
            // Other routes → user login
            return $request->is('admin/*') || $request->is('admin')
                ? route('admin.login')
                : route('user.login');
        });

        // Redirect authenticated visitors away from guest-only pages
        $middleware->redirectUsersTo(function ($request) {

            $isAdminRoute = $request->is('admin/*') || $request->is('admin');

            // Authenticated administrators
            if ($isAdminRoute && auth()->guard('admin')->check()) {
                return route('admin.dashboard');
            }

            // Authenticated users
            return route('user.dashboard');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {

        $exceptions->render(function (\Throwable $e, $request) {

            if (!$request->expectsJson() || $request->isMethod('get')) {

                if (
                    str_contains($e->getMessage(), 'Call to undefined method') ||
                    str_contains($e->getMessage(), 'does not exist')
                ) {

                    // Extract controller and method if possible
                    preg_match(
                        '/method\s+([^\s:]+)::([^\s(]+)/',
                        $e->getMessage(),
                        $matches
                    ) ||
                    preg_match(
                        '/Method\s+\[([^\s\]]+)\]\s+does not exist/',
                        $e->getMessage(),
                        $matches
                    );

                    $controller_method = $matches[1] ?? null;
                    $method = $matches[2] ?? null;

                    if (!$method && $controller_method) {

                        $parts = explode('::', $controller_method);

                        $controller = $parts[0] ?? null;
                        $method = $parts[1] ?? null;

                    } else {

                        $controller = $controller_method;
                    }

                    $template = config('site.template', 'york');

                    $view = view()->exists("templates.{$template}.coming-soon")
                        ? "templates.{$template}.coming-soon"
                        : (
                            view()->exists('templates.york.coming-soon')
                                ? 'templates.york.coming-soon'
                                : null
                        );

                    if ($view) {

                        return response()->view($view, [
                            'message' => $e->getMessage(),
                            'controller' => $controller,
                            'method' => $method,
                            'is_local' => app()->environment('local', 'staging'),
                        ], 500);
                    }
                }
            }
        });
    })
    ->withSchedule(function (\Illuminate\Console\Scheduling\Schedule $schedule) {
        //
    })
    ->create();
