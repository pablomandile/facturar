<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // La factura que anula una nota de crédito (va a ARCA en CbtesAsoc).
        // Restrict: una factura con notas de crédito no se borra, aunque una
        // autorizada tampoco podría.
        Schema::table('comprobantes', function (Blueprint $table): void {
            $table->foreignId('comprobante_asociado_id')
                ->nullable()
                ->after('cliente_id')
                ->constrained('comprobantes')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('comprobantes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('comprobante_asociado_id');
        });
    }
};
