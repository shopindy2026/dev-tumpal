<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\ConfigureSessionCookieDomain;
use App\Http\Middleware\EnsureAuthenticatedCustomerBelongsToCurrentStore;
use App\Http\Middleware\EnsureMerchantModuleAccess;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PreventSensitivePageCaching;
use App\Http\Middleware\RecordMerchantAuditLog;
use App\Http\Middleware\RecordPlatformAuditLog;
use App\Http\Middleware\RedirectIfStorefrontCustomerAuthenticated;
use App\Support\MerchantAuthRedirector;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('billing:generate-recurring-invoices')
            ->hourly()
            ->withoutOverlapping();

        $schedule->command('billing:recalculate-lifecycle')
            ->hourly()
            ->withoutOverlapping();

        $schedule->command('billing:enqueue-reminders')
            ->hourly()
            ->withoutOverlapping();

        $schedule->command('notifications:dispatch-pending')
            ->everyMinute()
            ->withoutOverlapping();

        $schedule->command('customer-exports:prune-expired')
            ->dailyAt('02:30')
            ->withoutOverlapping()
            ->onOneServer();

        $schedule->command('analytics:prune-storefront-visits')
            ->dailyAt('03:00')
            ->withoutOverlapping()
            ->onOneServer();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append([
            AddSecurityHeaders::class,
            PreventSensitivePageCaching::class,
        ]);

        $middleware->trustProxies(
            at: ['127.0.0.1', '::1'],
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_PORT,
        );

        $middleware->web(
            prepend: [
                ConfigureSessionCookieDomain::class,
            ],
            append: [
                HandleInertiaRequests::class,
            ],
        );

        $middleware->alias([
            'merchant.module' => EnsureMerchantModuleAccess::class,
            'merchant.audit' => RecordMerchantAuditLog::class,
            'platform.audit' => RecordPlatformAuditLog::class,
            'storefront.customer.auth' => EnsureAuthenticatedCustomerBelongsToCurrentStore::class,
            'storefront.customer.guest' => RedirectIfStorefrontCustomerAuthenticated::class,
            'platform.admin' => EnsurePlatformAdmin::class,
        ]);

        $middleware->redirectGuestsTo('/merchant/login');
        $middleware->redirectUsersTo(
            fn (Request $request): string => MerchantAuthRedirector::destinationFor($request->user()),
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {})
    ->create();
