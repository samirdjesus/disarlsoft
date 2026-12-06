<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo de Inventario:
 * - ajustes_inventario: solicitudes de ajuste con aprobación y rastro completo (quién pidió,
 *   quién aprobó o rechazó, cuándo, por qué y qué movimiento generó).
 * - tomas_inventario: estado "anulada" y una sola toma abierta por almacén (índice parcial).
 * - inventario_movimientos: índices para las consultas por almacén, producto y fecha.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ajustes_inventario', function (Blueprint $table) {
            $table->id('id_ajuste');
            $table->foreignId('id_almacen')->constrained('almacenes', 'id_almacen');
            $table->foreignId('id_producto')->constrained('productos', 'id_producto');
            $table->enum('tipo', ['positivo', 'negativo']);   // suma o resta existencias
            $table->decimal('cantidad', 12, 2);
            $table->string('motivo', 30);                     // ver App\Services\Inventario::MOTIVOS_AJUSTE
            $table->string('observacion', 300);
            $table->enum('estado', ['pendiente', 'aprobado', 'rechazado', 'anulado'])->default('pendiente');
            $table->decimal('stock_al_solicitar', 12, 2);     // lo que había cuando se pidió (referencia)
            $table->decimal('stock_anterior', 12, 2)->nullable(); // al aprobar
            $table->decimal('stock_nuevo', 12, 2)->nullable();    // al aprobar
            $table->foreignId('id_usuario_solicita')->constrained('usuario', 'id_usuario');
            $table->foreignId('id_usuario_resuelve')->nullable()->constrained('usuario', 'id_usuario');
            $table->timestamp('fecha_resolucion')->nullable();
            $table->string('comentario_resolucion', 300)->nullable();
            $table->foreignId('id_movimiento')->nullable()->constrained('inventario_movimientos', 'id_movimiento');
            $table->timestamps();

            $table->index(['id_almacen', 'estado']);
        });

        DB::statement('ALTER TABLE tomas_inventario DROP CONSTRAINT tomas_inventario_estado_check');
        DB::statement("ALTER TABLE tomas_inventario ADD CONSTRAINT tomas_inventario_estado_check CHECK (estado IN ('abierta', 'cerrada', 'anulada'))");

        // Respaldo en la base de datos de la regla "una toma abierta por almacén"
        DB::statement("CREATE UNIQUE INDEX tomas_inventario_una_abierta ON tomas_inventario (id_almacen) WHERE estado = 'abierta'");

        Schema::table('tomas_inventario', function (Blueprint $table) {
            $table->foreignId('id_usuario_anula')->nullable()->constrained('usuario', 'id_usuario');
            $table->string('motivo_anulacion', 300)->nullable();
        });

        Schema::table('inventario_movimientos', function (Blueprint $table) {
            $table->index(['id_almacen', 'created_at']);
            $table->index(['id_producto', 'created_at']);
            $table->index('referencia');
        });
    }

    public function down(): void
    {
        Schema::table('inventario_movimientos', function (Blueprint $table) {
            $table->dropIndex(['id_almacen', 'created_at']);
            $table->dropIndex(['id_producto', 'created_at']);
            $table->dropIndex(['referencia']);
        });

        Schema::table('tomas_inventario', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_usuario_anula');
            $table->dropColumn('motivo_anulacion');
        });

        DB::statement('DROP INDEX IF EXISTS tomas_inventario_una_abierta');
        DB::statement("UPDATE tomas_inventario SET estado = 'cerrada' WHERE estado = 'anulada'");
        DB::statement('ALTER TABLE tomas_inventario DROP CONSTRAINT tomas_inventario_estado_check');
        DB::statement("ALTER TABLE tomas_inventario ADD CONSTRAINT tomas_inventario_estado_check CHECK (estado IN ('abierta', 'cerrada'))");

        Schema::dropIfExists('ajustes_inventario');
    }
};
