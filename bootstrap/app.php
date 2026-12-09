<?php

use App\Http\Middleware\AceptoTerminos;
use App\Http\Middleware\ConfirmarClaveSiLaTiene;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HandleTamanioTexto;
use App\Http\Middleware\ProtegerDemo;
use App\Http\Middleware\RegistrarActividad;
use App\Http\Middleware\RequiereAutorizacion;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Las rutas de 2FA y llaves de acceso de Fortify usan este alias: una
        // cuenta de Google, sin contraseña, no podría confirmarla nunca.
        $middleware->alias(['password.confirm' => ConfirmarClaveSiLaTiene::class]);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'tamanio_texto']);

        $middleware->web(append: [
            HandleAppearance::class,
            // Antes que Inertia: comparte el tamaño con la vista y las props.
            HandleTamanioTexto::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            // Al final: necesita la sesión y el usuario ya resueltos.
            AceptoTerminos::class,
            // Después de aceptar: una cuenta nueva espera que la autoricen.
            RequiereAutorizacion::class,
            // Cuándo usó la app cada cuenta, para las estadísticas del panel de administración.
            RegistrarActividad::class,
            // Solo con APP_DEMO: la cuenta compartida y lo fiscal no se cambian.
            ProtegerDemo::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
