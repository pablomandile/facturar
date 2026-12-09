<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La pantalla que muestra RequiereAutorizacion a una cuenta que todavía no
 * puede usar la app. Ya autorizada, no tiene nada que hacer acá.
 */
class CuentaPendienteController extends Controller
{
    public function __invoke(Request $peticion): Response|RedirectResponse
    {
        $usuario = $peticion->user();
        assert($usuario instanceof User);

        if ($usuario->estaAutorizado()) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('auth/CuentaPendiente', [
            'email' => $usuario->email,
        ]);
    }
}
