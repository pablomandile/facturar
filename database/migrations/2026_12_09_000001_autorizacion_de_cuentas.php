<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Las cuentas nuevas nacen pendientes: no facturan hasta que un administrador
 * las autoriza (`autorizado_en`). Las que ya existían quedan autorizadas desde
 * hoy: ya estaban usando la app.
 *
 * `es_admin` no se cambia desde la web: lo da `php artisan usuarios:admin`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('es_admin')->default(false);
            $table->timestamp('autorizado_en')->nullable();
        });

        DB::table('users')->update(['autorizado_en' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['es_admin', 'autorizado_en']);
        });
    }
};
