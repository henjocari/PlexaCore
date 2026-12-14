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
        // Excepción de seguridad para que Python pueda enviar la firma
        $middleware->validateCsrfTokens(except: [
            'guardar-firma',
            '/guardar-firma',
            '*guardar-firma*',
            // PQRS embebido en Silogtran: dentro del iframe el navegador no envía la
            // cookie de sesión, por eso no puede usar token CSRF. Lo protege el NIT
            // firmado (config/silogtran.php) y el límite de envíos por minuto.
            'silogtran/pqrs/embed',
            'silogtran/pqrs/portal',
            'cotizaciones/portal',
            'cotizaciones/embed',
            'mis-solicitudes',

        ]);

        // Alias de seguridad por módulo para sincronización Silogtran / BI
        $middleware->alias([
            'modulo.token' => \App\Http\Middleware\VerificarTokenModulo::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();