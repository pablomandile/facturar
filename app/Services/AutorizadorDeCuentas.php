<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Notifications\CuentaAutorizada;
use App\Notifications\CuentaNuevaPendiente;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * El único que cambia si una cuenta puede usar la app, y el que avisa por
 * email: a los administradores cuando se registra alguien, y a la persona
 * cuando la autorizan.
 *
 * Un fallo del correo **no lanza**: queda en el log. Un SMTP caído no puede
 * impedir que alguien se registre ni que el administrador lo autorice.
 */
class AutorizadorDeCuentas
{
    /** Una cuenta recién creada, por el registro o por Google. */
    public function avisarCuentaNueva(User $usuario): void
    {
        if ($usuario->estaAutorizado()) {
            return;
        }

        $admins = User::query()->where('es_admin', true)->whereNotNull('email_verified_at')->get();

        if ($admins->isEmpty()) {
            Log::warning('Se registró una cuenta y no hay ningún administrador para autorizarla.', ['usuario_id' => $usuario->id]);

            return;
        }

        $this->mandar(fn () => Notification::send($admins, new CuentaNuevaPendiente($usuario)));
    }

    /** @return bool si salió el email que le avisa */
    public function autorizar(User $usuario): bool
    {
        if ($usuario->autorizado_en !== null) {
            return true;
        }

        $usuario->forceFill(['autorizado_en' => now()])->save();

        return $this->mandar(fn () => $usuario->notify(new CuentaAutorizada));
    }

    /**
     * Le quita el acceso a la app. No se borra nada: puede seguir entrando a
     * descargar sus datos o eliminar la cuenta, y se la puede volver a
     * autorizar. Un administrador no se revoca (lo impide la Policy).
     */
    public function revocar(User $usuario): void
    {
        $usuario->forceFill(['autorizado_en' => null])->save();
    }

    /** @param  callable(): void  $envio */
    private function mandar(callable $envio): bool
    {
        try {
            $envio();

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
