<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Frena a las cuentas que un administrador todavía no autorizó (o a las que
 * les quitó la autorización): ven la pantalla de cuenta pendiente.
 *
 * Como AceptoTerminos, va en todo el grupo `web` y no ruta por ruta: una ruta
 * nueva nace cubierta, y lo que se exceptúa está a la vista en una sola lista.
 * Va después de AceptoTerminos: primero se aceptan los textos.
 */
class RequiereAutorizacion
{
    /**
     * Lo que puede hacer una cuenta pendiente: todo lo que exceptúa
     * AceptoTerminos (leer los textos, salir, llevarse los datos, borrar la
     * cuenta), ver la pantalla de espera, y cuidar su cuenta (perfil,
     * contraseña, 2FA, llaves de acceso, apariencia).
     *
     * @var list<string>
     */
    public const EXENTAS = [
        ...AceptoTerminos::EXENTAS,
        'cuenta.pendiente',
        'profile.*',
        'security.edit',
        'user-password.update',
        'appearance.edit',
        'password.confirm*',
        'two-factor.*',
        'passkey.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        /*
         * Sin el email verificado no se frena acá: las rutas de la app llevan
         * `verified`, que la manda a verificarlo. Recién con el email
         * confirmado tiene sentido decirle que espere la autorización.
         */
        if (! $usuario instanceof User
            || $usuario->estaAutorizado()
            || ! $usuario->hasVerifiedEmail()
            || $this->exenta($request)) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => 'Tu cuenta todavía no está habilitada para usar FacturAR.',
            ], 403);
        }

        return redirect()->route('cuenta.pendiente');
    }

    private function exenta(Request $request): bool
    {
        $nombre = $request->route()?->getName();

        // Sin nombre: rutas de paquetes (.well-known, health), no pantallas.
        return $nombre === null || Str::is(self::EXENTAS, $nombre);
    }
}
