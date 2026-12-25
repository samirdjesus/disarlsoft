<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Por dónde pagó el cliente una transferencia (columna `banco`, que ya existía con 'bancolombia' para
 * todos). Solo se aceptan los canales de PagoTransferencia::CANALES. Solo Bancolombia se valida solo
 * con la notificación del banco; los demás los valida una persona.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE pagos_transferencia ADD CONSTRAINT pagos_transferencia_banco_check
            CHECK (banco IN ('addi', 'bold', 'bancolombia', 'nequi', 'davivienda'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE pagos_transferencia DROP CONSTRAINT IF EXISTS pagos_transferencia_banco_check');
    }
};
