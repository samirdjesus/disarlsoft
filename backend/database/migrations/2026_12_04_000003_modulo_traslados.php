<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Traslados en dos pasos:
 * - Despachar: la mercancía sale del origen y queda "en_transito".
 * - Recibir: el destino confirma lo que llegó (cantidad_recibida por renglón); entra al destino.
 * - Anular (solo en tránsito): lo enviado vuelve al origen.
 * Los traslados anteriores a esta migración se hicieron en un solo paso: quedan "recibido" con lo enviado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('traslados', function (Blueprint $table) {
            $table->string('estado', 20)->default('en_transito');
            $table->foreignId('id_usuario_recibe')->nullable()->constrained('usuario', 'id_usuario');
            $table->timestamp('fecha_recepcion')->nullable();
            $table->string('observacion_recepcion', 300)->nullable();
            $table->foreignId('id_usuario_anula')->nullable()->constrained('usuario', 'id_usuario');
            $table->string('motivo_anulacion', 300)->nullable();
            $table->timestamp('fecha_anulacion')->nullable();
            $table->index(['id_almacen_destino', 'estado']);
            $table->index(['id_almacen_origen', 'estado']);
        });

        DB::statement("ALTER TABLE traslados ADD CONSTRAINT traslados_estado_check CHECK (estado IN ('en_transito', 'recibido', 'anulado'))");
        DB::statement('ALTER TABLE traslados ADD CONSTRAINT traslados_almacenes_distintos CHECK (id_almacen_origen <> id_almacen_destino)');

        Schema::table('detalle_traslado', function (Blueprint $table) {
            $table->decimal('cantidad_recibida', 12, 2)->nullable();
            $table->unique(['id_traslado', 'id_producto']);
        });

        DB::statement("UPDATE traslados SET estado = 'recibido', id_usuario_recibe = id_usuario, fecha_recepcion = created_at");
        DB::statement('UPDATE detalle_traslado SET cantidad_recibida = cantidad');
    }

    public function down(): void
    {
        Schema::table('detalle_traslado', function (Blueprint $table) {
            $table->dropUnique(['id_traslado', 'id_producto']);
            $table->dropColumn('cantidad_recibida');
        });

        DB::statement('ALTER TABLE traslados DROP CONSTRAINT IF EXISTS traslados_almacenes_distintos');
        DB::statement('ALTER TABLE traslados DROP CONSTRAINT IF EXISTS traslados_estado_check');

        Schema::table('traslados', function (Blueprint $table) {
            $table->dropIndex(['id_almacen_destino', 'estado']);
            $table->dropIndex(['id_almacen_origen', 'estado']);
            $table->dropConstrainedForeignId('id_usuario_recibe');
            $table->dropConstrainedForeignId('id_usuario_anula');
            $table->dropColumn(['estado', 'fecha_recepcion', 'observacion_recepcion', 'motivo_anulacion', 'fecha_anulacion']);
        });
    }
};
