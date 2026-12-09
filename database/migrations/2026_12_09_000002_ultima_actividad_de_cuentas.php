<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Cuándo usó la app cada cuenta por última vez, para las estadísticas del
 * panel de administración. La escribe RegistrarActividad, como mucho una vez
 * cada 15 minutos por cuenta. Null: no volvió a entrar desde que existe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('ultima_actividad_en')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('ultima_actividad_en');
        });
    }
};
