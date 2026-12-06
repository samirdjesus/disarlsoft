<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo de Compras:
 * - Un producto aparece una sola vez por orden y por factura (las cantidades se suman en el mismo renglón).
 * - Nada se borra: órdenes y facturas se anulan con motivo y quién lo hizo.
 * - El número de factura no se repite por proveedor, salvo en facturas anuladas (así se puede volver a
 *   registrar una factura que se anuló por error). Sin distinguir mayúsculas.
 * - Una orden tiene a lo sumo una factura vigente (índice parcial).
 * - Se guarda quién procesó la factura, cuánto entró de cada renglón y el movimiento de cada novedad.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordenes_compra', function (Blueprint $table) {
            $table->foreignId('id_usuario_anula')->nullable()->constrained('usuario', 'id_usuario');
            $table->string('motivo_anulacion', 300)->nullable();
            $table->timestamp('fecha_anulacion')->nullable();
            $table->index(['id_almacen', 'estado']);
            $table->index('id_proveedor');
        });

        Schema::table('detalle_orden_compra', function (Blueprint $table) {
            $table->unique(['id_orden', 'id_producto']);
        });

        Schema::table('facturas', function (Blueprint $table) {
            $table->dropUnique(['id_proveedor', 'numero_factura']);
            $table->foreignId('id_usuario_procesa')->nullable()->constrained('usuario', 'id_usuario');
            $table->timestamp('fecha_procesada')->nullable();
            $table->foreignId('id_usuario_anula')->nullable()->constrained('usuario', 'id_usuario');
            $table->string('motivo_anulacion', 300)->nullable();
            $table->timestamp('fecha_anulacion')->nullable();
            $table->index(['id_almacen', 'estado']);
        });

        DB::statement("CREATE UNIQUE INDEX facturas_numero_vigente ON facturas (id_proveedor, lower(numero_factura)) WHERE estado <> 'anulada'");
        DB::statement("CREATE UNIQUE INDEX facturas_una_por_orden ON facturas (id_orden) WHERE id_orden IS NOT NULL AND estado <> 'anulada'");

        Schema::table('detalle_factura', function (Blueprint $table) {
            $table->unique(['id_factura', 'id_producto']);
            $table->decimal('cantidad_ingresada', 12, 2)->nullable(); // lo que entró al procesar (el resto quedó en novedad)
        });

        Schema::table('novedades', function (Blueprint $table) {
            $table->timestamp('fecha_resolucion')->nullable();
            $table->foreignId('id_movimiento')->nullable()->constrained('inventario_movimientos', 'id_movimiento');
            $table->index('estado');
        });
    }

    public function down(): void
    {
        Schema::table('novedades', function (Blueprint $table) {
            $table->dropIndex(['estado']);
            $table->dropConstrainedForeignId('id_movimiento');
            $table->dropColumn('fecha_resolucion');
        });

        Schema::table('detalle_factura', function (Blueprint $table) {
            $table->dropUnique(['id_factura', 'id_producto']);
            $table->dropColumn('cantidad_ingresada');
        });

        DB::statement('DROP INDEX IF EXISTS facturas_una_por_orden');
        DB::statement('DROP INDEX IF EXISTS facturas_numero_vigente');

        Schema::table('facturas', function (Blueprint $table) {
            $table->dropIndex(['id_almacen', 'estado']);
            $table->dropConstrainedForeignId('id_usuario_procesa');
            $table->dropConstrainedForeignId('id_usuario_anula');
            $table->dropColumn(['fecha_procesada', 'motivo_anulacion', 'fecha_anulacion']);
            $table->unique(['id_proveedor', 'numero_factura']);
        });

        Schema::table('detalle_orden_compra', function (Blueprint $table) {
            $table->dropUnique(['id_orden', 'id_producto']);
        });

        Schema::table('ordenes_compra', function (Blueprint $table) {
            $table->dropIndex(['id_almacen', 'estado']);
            $table->dropIndex(['id_proveedor']);
            $table->dropConstrainedForeignId('id_usuario_anula');
            $table->dropColumn(['motivo_anulacion', 'fecha_anulacion']);
        });
    }
};
