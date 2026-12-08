<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(\App\Http\Middleware\MeasureRequestPerformance::class);
        $middleware->web(prepend: [\App\Http\Middleware\ResolveSchoolContext::class], append: [\App\Http\Middleware\ResolveCentralSchoolContext::class, \App\Http\Middleware\VerifySchoolSession::class, \App\Http\Middleware\PortalPreview::class, \App\Http\Middleware\ExternalPortalBoundary::class]);
        $middleware->prependToPriorityList(\Illuminate\Routing\Middleware\SubstituteBindings::class,\App\Http\Middleware\ResolveCentralSchoolContext::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
