<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comparación del comprobante (foto que manda el cliente) con la notificación del banco.
 *
 * - notificaciones_banco.texto: texto plano del correo, para buscar en él el número de comprobante o
 *   referencia que muestre el soporte. Las notificaciones anteriores quedan sin texto.
 * - pagos_transferencia: lo que se leyó del comprobante (por OCR o digitado por una persona) y cuándo.
 *   Nunca valida un pago: solo sugiere la notificación y avisa inconsistencias; siempre confirma una persona.
 *   comprobante_lectura: leido · sin_datos (se leyó pero no se reconoció nada útil) · error (no se pudo
 *   leer: OCR no instalado, PDF, archivo dañado) · manual (datos escritos por una persona).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notificaciones_banco', function (Blueprint $table) {
            $table->text('texto')->nullable();
        });

        Schema::table('pagos_transferencia', function (Blueprint $table) {
            $table->string('comprobante_lectura', 10)->nullable();
            $table->json('comprobante_datos')->nullable();      // valor, fecha, hora, referencia, cuenta_destino, app
            $table->text('comprobante_texto')->nullable();      // texto que devolvió el OCR (para revisar)
            $table->string('comprobante_detalle', 300)->nullable(); // por qué no se pudo leer
            $table->timestamp('comprobante_leido_at')->nullable();
            $table->foreignId('id_usuario_comprobante')->nullable()->constrained('usuario', 'id_usuario');
        });
    }

    public function down(): void
    {
        Schema::table('pagos_transferencia', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_usuario_comprobante');
            $table->dropColumn(['comprobante_lectura', 'comprobante_datos', 'comprobante_texto', 'comprobante_detalle', 'comprobante_leido_at']);
        });

        Schema::table('notificaciones_banco', function (Blueprint $table) {
            $table->dropColumn('texto');
        });
    }
};
