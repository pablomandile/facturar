<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Da o quita el rol de administrador. Desde la consola y no desde la web: es
 * el que autoriza cuentas, y el primero no tendría quién se lo diera.
 */
class UsuariosAdminCommand extends Command
{
    protected $signature = 'usuarios:admin {email : El email de la cuenta} {--quitar : Le saca el rol en vez de dárselo}';

    protected $description = 'Hace administradora (o deja de serlo, con --quitar) a una cuenta, por su email';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $usuario = User::query()->where('email', $email)->first();

        if ($usuario === null) {
            $this->error("No hay una cuenta con el email {$email}.");

            return self::FAILURE;
        }

        $quitar = (bool) $this->option('quitar');

        // Al dejar de ser administradora sigue autorizada: no pierde el acceso a la app.
        $usuario->forceFill([
            'es_admin' => ! $quitar,
            'autorizado_en' => $usuario->autorizado_en ?? now(),
        ])->save();

        $this->info($quitar
            ? "{$usuario->name} ya no es administradora."
            : "{$usuario->name} es administradora: ve el panel en /admin/usuarios.");

        return self::SUCCESS;
    }
}
