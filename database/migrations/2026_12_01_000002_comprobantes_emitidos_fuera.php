<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Una nota de crédito hecha en la web de ARCA y registrada acá a mano:
        // la app no la emitió, no tiene su PDF y no la manda por email.
        Schema::table('comprobantes', function (Blueprint $table): void {
            $table->boolean('emitido_fuera')->default(false)->after('estado');
        });
    }

    public function down(): void
    {
        Schema::table('comprobantes', function (Blueprint $table): void {
            $table->dropColumn('emitido_fuera');
        });
    }
};
