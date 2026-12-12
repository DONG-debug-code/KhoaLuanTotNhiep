<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'permission' => \App\Http\Middleware\CheckPermission::class,
            'check.permission' => \App\Http\Middleware\CheckPermission::class,
            'admin.access' => \App\Http\Middleware\EnsureAdminAccess::class,
            'admin.module' => \App\Http\Middleware\EnsureAdminModulePermission::class,
            'admin.2fa' => \App\Http\Middleware\EnsureAdminTwoFactor::class,
            'kho' => \App\Http\Middleware\EnsureInventoryAccess::class,
            'customer.access' => \App\Http\Middleware\EnsureCustomerAccess::class,
            'expert.access' => \App\Http\Middleware\EnsureChuyenGiaAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
