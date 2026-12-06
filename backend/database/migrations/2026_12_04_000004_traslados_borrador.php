<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El traslado se arma como borrador en la base de datos (se guarda en cada cambio, sobrevive a un corte
 * de luz) y solo mueve existencias al despacharlo. Mientras es borrador puede no tener destino.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE traslados ALTER COLUMN id_almacen_destino DROP NOT NULL');
        DB::statement('ALTER TABLE traslados DROP CONSTRAINT traslados_estado_check');
        DB::statement("ALTER TABLE traslados ADD CONSTRAINT traslados_estado_check CHECK (estado IN ('borrador', 'en_transito', 'recibido', 'anulado'))");
        // Fuera del borrador, el destino es obligatorio
        DB::statement("ALTER TABLE traslados ADD CONSTRAINT traslados_destino_requerido CHECK (estado = 'borrador' OR id_almacen_destino IS NOT NULL)");

        Schema::table('traslados', function (Blueprint $table) {
            $table->timestamp('fecha_despacho')->nullable();
            $table->index(['id_usuario', 'estado']);
        });

        DB::statement("UPDATE traslados SET fecha_despacho = created_at WHERE estado <> 'borrador'");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM detalle_traslado WHERE id_traslado IN (SELECT id_traslado FROM traslados WHERE estado = 'borrador')");
        DB::statement("DELETE FROM traslados WHERE estado = 'borrador'");

        Schema::table('traslados', function (Blueprint $table) {
            $table->dropIndex(['id_usuario', 'estado']);
            $table->dropColumn('fecha_despacho');
        });

        DB::statement('ALTER TABLE traslados DROP CONSTRAINT traslados_destino_requerido');
        DB::statement('ALTER TABLE traslados DROP CONSTRAINT traslados_estado_check');
        DB::statement("ALTER TABLE traslados ADD CONSTRAINT traslados_estado_check CHECK (estado IN ('en_transito', 'recibido', 'anulado'))");
        DB::statement('ALTER TABLE traslados ALTER COLUMN id_almacen_destino SET NOT NULL');
    }
};
