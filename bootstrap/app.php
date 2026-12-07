<?php

use App\Http\Middleware\EnsureActiveTenant;
use App\Http\Middleware\EnsureEmployeeProfileIsComplete;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogImpersonationActivity;
use App\Http\Middleware\ResolveCurrentTenant;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands()
    ->withSchedule(function (Schedule $schedule) {
        $schedule->command('policies:send-overdue-reminders')->dailyAt('08:00');
        // Hourly, because breach notifications have a deadline measured in hours.
        $schedule->command('privacy:send-deadline-reminders')->hourly()->withoutOverlapping();
    })
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->redirectUsersTo('/apps');

        $middleware->alias([
            'tenant' => ResolveCurrentTenant::class,
            'tenant.active' => EnsureActiveTenant::class,
            'impersonation.audit' => LogImpersonationActivity::class,
            'employee.profile.complete' => EnsureEmployeeProfileIsComplete::class,
        ]);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
