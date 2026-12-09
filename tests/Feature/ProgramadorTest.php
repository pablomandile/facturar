<?php

use App\Console\Commands\Arca\ReconciliarPendientesCommand;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;

/*
 * Las tareas programadas corren en el mismo proceso (`Schedule::call`): en
 * Hostinger, lanzar otro PHP con `Schedule::command` falla cada tanto por el
 * límite de procesos, y la tarea no llega a arrancar.
 */

/** @return array<string, Event> */
function tareasProgramadas(): array
{
    return collect(app(Schedule::class)->events())
        ->keyBy(fn (Event $tarea): string => (string) $tarea->description)
        ->all();
}

it('ninguna tarea lanza otro proceso', function () {
    $tareas = tareasProgramadas();

    expect(array_keys($tareas))->toEqualCanonicalizing([
        'arca:vencer-certificados',
        'arca:reconciliar-pendientes',
        'model:prune',
        'demo:reset',
    ]);

    foreach ($tareas as $nombre => $tarea) {
        expect($tarea)->toBeInstanceOf(CallbackEvent::class, "{$nombre} lanzaría otro proceso");
    }
});

it('la reconciliación corre cada 5 minutos sin solaparse', function () {
    $tarea = tareasProgramadas()['arca:reconciliar-pendientes'];

    expect($tarea->expression)->toBe('*/5 * * * *')
        ->and($tarea->withoutOverlapping)->toBeTrue();
});

it('corre el comando en el mismo proceso y marca la tarea fallida si el comando falla', function (int $resultado, int $codigoDeSalida) {
    Artisan::shouldReceive('call')->once()->with(ReconciliarPendientesCommand::class, [])->andReturn($resultado);

    $tarea = tareasProgramadas()['arca:reconciliar-pendientes'];
    $tarea->run(app());

    expect($tarea->exitCode)->toBe($codigoDeSalida);
})->with([
    'sale bien' => [0, 0],
    'falla' => [1, 1],
]);

it('el reset de la demo solo corre con APP_DEMO', function () {
    $tarea = tareasProgramadas()['demo:reset'];

    config(['demo.enabled' => false]);
    expect($tarea->filtersPass(app()))->toBeFalse();

    config(['demo.enabled' => true]);
    expect($tarea->filtersPass(app()))->toBeTrue();
});
