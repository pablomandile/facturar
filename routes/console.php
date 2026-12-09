<?php

use App\Console\Commands\Arca\ReconciliarPendientesCommand;
use App\Console\Commands\Arca\VencerCertificadosCommand;
use App\Console\Commands\DemoReset;
use App\Models\LlamadaArca;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
 * En Hostinger lo dispara un cron de hPanel cada minuto con
 * `php artisan schedule:run` (sin `cd ... &&`: el ejecutor de hPanel no lo
 * soporta; ver la skill deploy-hostinger).
 *
 * Todo con `Schedule::call` y no `Schedule::command`: `command` lanza otro PHP
 * con `proc_open`, y en Hostinger ese lanzamiento lo rechaza cada tanto el
 * límite de procesos (`posix_spawn() failed: Operation not permitted`). El log
 * dice que la tarea falló, pero nunca arrancó: le pasaba a la reconciliación
 * varias veces por día. Con `call` corre en el mismo proceso. El nombre es
 * obligatorio para `withoutOverlapping` y es lo que muestra `schedule:list`.
 */

/** Corre el comando en este proceso; false marca la tarea como fallida. */
$correr = fn (string $comando, array $parametros = []): Closure => fn (): bool => Artisan::call($comando, $parametros) === Command::SUCCESS;

Schedule::call($correr(VencerCertificadosCommand::class))
    ->name('arca:vencer-certificados')
    ->dailyAt('03:00');

// Las facturas que quedaron sin respuesta de ARCA bloquean su punto de venta:
// se resuelven seguido.
Schedule::call($correr(ReconciliarPendientesCommand::class))
    ->name('arca:reconciliar-pendientes')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// El registro de llamadas a ARCA se guarda 90 días (config/arca.php).
Schedule::call($correr('model:prune', ['--model' => [LlamadaArca::class]]))
    ->name('model:prune')
    ->dailyAt('03:30');

// Solo en la demo (APP_DEMO=true): la deja como nueva todas las noches, a las
// 04:00 de Argentina (la app corre en UTC).
Schedule::call($correr(DemoReset::class))
    ->name('demo:reset')
    ->dailyAt('07:00')
    ->when(fn (): bool => (bool) config('demo.enabled'));
