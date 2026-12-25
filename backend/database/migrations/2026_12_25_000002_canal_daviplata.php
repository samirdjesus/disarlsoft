<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Agrega Daviplata a los canales de transferencia (PagoTransferencia::CANALES).
 * Como todos, paga a la llave de la cuenta Bancolombia y se valida con su notificación.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE pagos_transferencia DROP CONSTRAINT IF EXISTS pagos_transferencia_banco_check');
        DB::statement("ALTER TABLE pagos_transferencia ADD CONSTRAINT pagos_transferencia_banco_check
            CHECK (banco IN ('addi', 'bold', 'bancolombia', 'nequi', 'davivienda', 'daviplata'))");
    }

    public function down(): void
    {
        // Solo si no hay pagos por Daviplata: si los hay, la restricción anterior falla y no se revierte
        DB::statement('ALTER TABLE pagos_transferencia DROP CONSTRAINT IF EXISTS pagos_transferencia_banco_check');
        DB::statement("ALTER TABLE pagos_transferencia ADD CONSTRAINT pagos_transferencia_banco_check
            CHECK (banco IN ('addi', 'bold', 'bancolombia', 'nequi', 'davivienda'))");
    }
};
