<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas_cabecera', function (Blueprint $table) {
            // id_vendedor = quién vendió (lo elige el cajero); id_usuario = quién registró la venta
            $table->foreignId('id_usuario')->nullable()->constrained('usuario', 'id_usuario');
            // Administrador que autorizó vender por debajo del valor mínimo
            $table->foreignId('id_usuario_autoriza')->nullable()->constrained('usuario', 'id_usuario');
        });

        // Las ventas que ya existen las registró quien figura como vendedor
        DB::statement('UPDATE ventas_cabecera SET id_usuario = id_vendedor WHERE id_usuario IS NULL');
        DB::statement('ALTER TABLE ventas_cabecera ALTER COLUMN id_usuario SET NOT NULL');

        Schema::table('ventas_detalle', function (Blueprint $table) {
            $table->decimal('descuento_porcentaje', 5, 2)->default(0);   // % de descuento de la línea
            $table->decimal('descuento_pct_valor', 12, 2)->default(0);   // pesos que quitó ese %
            $table->decimal('descuento_carrito_valor', 12, 2)->default(0); // parte del descuento del carrito (y redondeo) asignada a la línea
            $table->boolean('bajo_minimo')->default(false);              // se vendió por debajo del valor mínimo
        });
    }

    public function down(): void
    {
        Schema::table('ventas_detalle', function (Blueprint $table) {
            $table->dropColumn(['descuento_porcentaje', 'descuento_pct_valor', 'descuento_carrito_valor', 'bajo_minimo']);
        });

        Schema::table('ventas_cabecera', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_usuario_autoriza');
            $table->dropConstrainedForeignId('id_usuario');
        });
    }
};
