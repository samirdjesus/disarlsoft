<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pagos por transferencia validados con las notificaciones del banco.
 *
 * - ventas_cabecera: medio de pago (efectivo, transferencia o mixto), valor transferido y el estado
 *   "por_validar": la venta está registrada pero no tiene número ni descontó inventario hasta que el
 *   pago se valide. No se puede modificar mientras tanto.
 * - notificaciones_banco: cada correo del banco leído, con lo que dice (valor, quién, cuenta, hora) y si
 *   la firma digital del banco es válida. Un mismo correo se guarda una sola vez (message_id).
 * - pagos_transferencia: el pago que espera validación. Un pago usa a lo sumo una notificación y una
 *   notificación sirve a lo sumo a un pago (índices únicos). Una sola espera activa por venta.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE ventas_cabecera DROP CONSTRAINT ventas_cabecera_estado_check');
        DB::statement("ALTER TABLE ventas_cabecera ADD CONSTRAINT ventas_cabecera_estado_check CHECK (estado IN ('borrador', 'por_validar', 'pagada', 'anulada'))");

        Schema::table('ventas_cabecera', function (Blueprint $table) {
            $table->string('medio_pago', 15)->default('efectivo');
            $table->decimal('valor_transferencia', 12, 2)->default(0);
        });
        DB::statement("ALTER TABLE ventas_cabecera ADD CONSTRAINT ventas_cabecera_medio_pago_check CHECK (medio_pago IN ('efectivo', 'transferencia', 'mixto'))");

        Schema::create('notificaciones_banco', function (Blueprint $table) {
            $table->id('id_notificacion');
            $table->string('message_id', 255)->unique();
            $table->string('banco', 30)->default('bancolombia');
            $table->string('remitente', 255)->nullable();
            $table->timestamp('recibido_at')->nullable();   // fecha del correo
            $table->boolean('firma_valida')->default(false); // DKIM del dominio del banco, según Gmail
            $table->string('firma_detalle', 300)->nullable();
            $table->decimal('valor', 12, 2)->nullable();
            $table->string('pagador', 150)->nullable();
            $table->string('cuenta', 10)->nullable();
            $table->timestamp('transferencia_at')->nullable(); // hora de la transferencia según el texto
            // disponible: se puede cruzar · usada: ya validó un pago · sospechosa: sin firma válida ·
            // ignorada: no es una transferencia recibida en la cuenta configurada
            $table->string('estado', 15)->default('disponible');
            $table->timestamps();

            $table->index(['estado', 'valor']);
        });
        DB::statement("ALTER TABLE notificaciones_banco ADD CONSTRAINT notificaciones_banco_estado_check CHECK (estado IN ('disponible', 'usada', 'sospechosa', 'ignorada'))");

        Schema::create('pagos_transferencia', function (Blueprint $table) {
            $table->id('id_pago');
            $table->foreignId('id_venta')->constrained('ventas_cabecera', 'id_venta');
            $table->foreignId('id_almacen')->constrained('almacenes', 'id_almacen');
            $table->decimal('valor', 12, 2);
            $table->string('banco', 30)->default('bancolombia');
            $table->string('comprobante', 255)->nullable(); // ruta privada de la foto (no pública)
            // pendiente: esperando la notificación · validado · dudoso: necesita revisión manual ·
            // no_validado: vencido o rechazado · cancelado: el cajero cambió la forma de pago
            $table->string('estado', 15)->default('pendiente');
            $table->string('motivo', 300)->nullable();        // por qué quedó dudoso o no validado
            $table->string('forma_validacion', 10)->nullable(); // automatica | manual
            $table->foreignId('id_notificacion')->nullable()->unique()->constrained('notificaciones_banco', 'id_notificacion');
            $table->foreignId('id_usuario_solicita')->constrained('usuario', 'id_usuario');
            $table->foreignId('id_usuario_valida')->nullable()->constrained('usuario', 'id_usuario');
            $table->string('nota_validacion', 300)->nullable();
            $table->timestamp('fecha_validacion')->nullable();
            $table->timestamp('vence_at');
            $table->timestamps();

            $table->index(['estado', 'valor']);
            $table->index(['id_almacen', 'created_at']);
        });
        DB::statement("ALTER TABLE pagos_transferencia ADD CONSTRAINT pagos_transferencia_estado_check CHECK (estado IN ('pendiente', 'validado', 'dudoso', 'no_validado', 'cancelado'))");
        // Una sola espera activa por venta
        DB::statement("CREATE UNIQUE INDEX pagos_transferencia_uno_activo ON pagos_transferencia (id_venta) WHERE estado IN ('pendiente', 'dudoso')");
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos_transferencia');
        Schema::dropIfExists('notificaciones_banco');

        DB::statement("UPDATE ventas_cabecera SET estado = 'borrador' WHERE estado = 'por_validar'");
        DB::statement('ALTER TABLE ventas_cabecera DROP CONSTRAINT IF EXISTS ventas_cabecera_medio_pago_check');
        Schema::table('ventas_cabecera', function (Blueprint $table) {
            $table->dropColumn(['medio_pago', 'valor_transferencia']);
        });
        DB::statement('ALTER TABLE ventas_cabecera DROP CONSTRAINT ventas_cabecera_estado_check');
        DB::statement("ALTER TABLE ventas_cabecera ADD CONSTRAINT ventas_cabecera_estado_check CHECK (estado IN ('borrador', 'pagada', 'anulada'))");
    }
};
