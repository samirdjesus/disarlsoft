<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Devoluciones como documentos con varios renglones.
 *
 * - A proveedor: devoluciones_proveedor (encabezado) + devoluciones_proveedor_detalle (producto,
 *   motivo, cantidad y costo de referencia).
 * - De cliente: devoluciones_cliente (encabezado con los valores que calculó el servidor)
 *   + devoluciones_cliente_detalle (lo devuelto, ligado a la línea de la venta; si vuelve o no a
 *   la venta) + devoluciones_cliente_cambios (lo que se entregó a cambio, al precio del día).
 *
 * Los registros existentes (un producto por fila) se pasan a renglones antes de quitar las columnas viejas.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── A proveedor ──
        Schema::create('devoluciones_proveedor_detalle', function (Blueprint $table) {
            $table->id('id_detalle');
            $table->foreignId('id_devolucion')->constrained('devoluciones_proveedor', 'id_devolucion')->cascadeOnDelete();
            $table->foreignId('id_producto')->constrained('productos', 'id_producto');
            $table->string('nombre_producto', 150);
            $table->foreignId('id_motivo')->constrained('motivos_devolucion', 'id_motivo');
            $table->decimal('cantidad', 12, 2);
            $table->decimal('costo_unitario', 12, 2)->default(0); // costo de referencia sin IVA, para informes
            $table->decimal('total', 12, 2)->default(0);
            $table->unique(['id_devolucion', 'id_producto']);
        });

        Schema::table('devoluciones_proveedor', function (Blueprint $table) {
            $table->decimal('total', 12, 2)->default(0);
            $table->index(['id_almacen', 'fecha_devolucion']);
        });

        foreach (DB::table('devoluciones_proveedor')->get() as $d) {
            $nombre = DB::table('productos')->where('id_producto', $d->id_producto)->value('nombre_producto') ?? '';
            DB::table('devoluciones_proveedor_detalle')->insert([
                'id_devolucion' => $d->id_devolucion,
                'id_producto' => $d->id_producto,
                'nombre_producto' => $nombre,
                'id_motivo' => $d->id_motivo,
                'cantidad' => $d->cantidad,
            ]);
        }

        Schema::table('devoluciones_proveedor', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_producto');
            $table->dropConstrainedForeignId('id_motivo');
            $table->dropColumn('cantidad');
        });

        // ── De cliente ──
        Schema::create('devoluciones_cliente_detalle', function (Blueprint $table) {
            $table->id('id_detalle');
            $table->foreignId('id_devolucion')->constrained('devoluciones_cliente', 'id_devolucion')->cascadeOnDelete();
            $table->foreignId('id_venta_detalle')->constrained('ventas_detalle', 'id_detalle');
            $table->foreignId('id_producto')->constrained('productos', 'id_producto');
            $table->string('nombre_producto', 150);
            $table->decimal('cantidad', 12, 2);
            $table->decimal('valor_total', 12, 2); // lo que el cliente había pagado por esas unidades
            $table->boolean('reingresa')->default(true); // false: dañado, no vuelve a las existencias
            $table->unique(['id_devolucion', 'id_venta_detalle']);
        });

        Schema::create('devoluciones_cliente_cambios', function (Blueprint $table) {
            $table->id('id_cambio');
            $table->foreignId('id_devolucion')->constrained('devoluciones_cliente', 'id_devolucion')->cascadeOnDelete();
            $table->foreignId('id_producto')->constrained('productos', 'id_producto');
            $table->string('nombre_producto', 150);
            $table->decimal('cantidad', 12, 2);
            $table->decimal('precio_unitario', 12, 2);
            $table->decimal('total', 12, 2);
            $table->unique(['id_devolucion', 'id_producto']);
        });

        Schema::table('devoluciones_cliente', function (Blueprint $table) {
            $table->decimal('valor_cambio', 12, 2)->default(0);
            $table->decimal('valor_cobrado', 12, 2)->default(0); // lo que pagó el cliente si el cambio valía más
            $table->index(['id_almacen', 'fecha_devolucion']);
            $table->index('id_venta');
        });

        foreach (DB::table('devoluciones_cliente')->get() as $d) {
            $nombre = fn ($id) => DB::table('productos')->where('id_producto', $id)->value('nombre_producto') ?? '';
            DB::table('devoluciones_cliente_detalle')->insert([
                'id_devolucion' => $d->id_devolucion,
                'id_venta_detalle' => $d->id_venta_detalle,
                'id_producto' => $d->id_producto,
                'nombre_producto' => $nombre($d->id_producto),
                'cantidad' => $d->cantidad_devuelta,
                'valor_total' => $d->valor_devuelto,
                'reingresa' => true,
            ]);

            if ($d->id_producto_cambio) {
                $cantidad = max(0.01, (float) $d->cantidad_cambio);
                DB::table('devoluciones_cliente_cambios')->insert([
                    'id_devolucion' => $d->id_devolucion,
                    'id_producto' => $d->id_producto_cambio,
                    'nombre_producto' => $nombre($d->id_producto_cambio),
                    'cantidad' => $cantidad,
                    'precio_unitario' => round((float) $d->valor_producto_cambio / $cantidad, 2),
                    'total' => $d->valor_producto_cambio,
                ]);
                DB::table('devoluciones_cliente')->where('id_devolucion', $d->id_devolucion)
                    ->update(['valor_cambio' => $d->valor_producto_cambio]);
            }
        }

        Schema::table('devoluciones_cliente', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_venta_detalle');
            $table->dropConstrainedForeignId('id_producto');
            $table->dropConstrainedForeignId('id_producto_cambio');
            $table->dropColumn(['cantidad_devuelta', 'cantidad_cambio', 'valor_producto_cambio']);
        });
    }

    public function down(): void
    {
        // Volver a un producto por fila perdería renglones: solo se permite si cada documento tiene uno
        $varios = DB::table('devoluciones_cliente_detalle')->select('id_devolucion')->groupBy('id_devolucion')->havingRaw('count(*) > 1')->exists()
            || DB::table('devoluciones_cliente_cambios')->select('id_devolucion')->groupBy('id_devolucion')->havingRaw('count(*) > 1')->exists()
            || DB::table('devoluciones_proveedor_detalle')->select('id_devolucion')->groupBy('id_devolucion')->havingRaw('count(*) > 1')->exists();

        if ($varios) {
            throw new RuntimeException('Hay devoluciones con varios productos; no se puede volver al esquema de un producto por fila.');
        }

        Schema::table('devoluciones_cliente', function (Blueprint $table) {
            $table->foreignId('id_venta_detalle')->nullable()->constrained('ventas_detalle', 'id_detalle');
            $table->foreignId('id_producto')->nullable()->constrained('productos', 'id_producto');
            $table->decimal('cantidad_devuelta', 12, 2)->nullable();
            $table->foreignId('id_producto_cambio')->nullable()->constrained('productos', 'id_producto');
            $table->decimal('cantidad_cambio', 12, 2)->nullable();
            $table->decimal('valor_producto_cambio', 12, 2)->nullable();
        });

        foreach (DB::table('devoluciones_cliente_detalle')->get() as $r) {
            $cambio = DB::table('devoluciones_cliente_cambios')->where('id_devolucion', $r->id_devolucion)->first();
            DB::table('devoluciones_cliente')->where('id_devolucion', $r->id_devolucion)->update([
                'id_venta_detalle' => $r->id_venta_detalle,
                'id_producto' => $r->id_producto,
                'cantidad_devuelta' => $r->cantidad,
                'id_producto_cambio' => $cambio?->id_producto,
                'cantidad_cambio' => $cambio?->cantidad,
                'valor_producto_cambio' => $cambio?->total,
            ]);
        }

        Schema::table('devoluciones_cliente', function (Blueprint $table) {
            $table->dropIndex(['id_almacen', 'fecha_devolucion']);
            $table->dropIndex(['id_venta']);
            $table->dropColumn(['valor_cambio', 'valor_cobrado']);
        });
        Schema::dropIfExists('devoluciones_cliente_cambios');
        Schema::dropIfExists('devoluciones_cliente_detalle');

        Schema::table('devoluciones_proveedor', function (Blueprint $table) {
            $table->foreignId('id_producto')->nullable()->constrained('productos', 'id_producto');
            $table->foreignId('id_motivo')->nullable()->constrained('motivos_devolucion', 'id_motivo');
            $table->decimal('cantidad', 12, 2)->nullable();
        });

        foreach (DB::table('devoluciones_proveedor_detalle')->get() as $r) {
            DB::table('devoluciones_proveedor')->where('id_devolucion', $r->id_devolucion)
                ->update(['id_producto' => $r->id_producto, 'id_motivo' => $r->id_motivo, 'cantidad' => $r->cantidad]);
        }

        Schema::table('devoluciones_proveedor', function (Blueprint $table) {
            $table->dropIndex(['id_almacen', 'fecha_devolucion']);
            $table->dropColumn('total');
        });
        Schema::dropIfExists('devoluciones_proveedor_detalle');
    }
};
