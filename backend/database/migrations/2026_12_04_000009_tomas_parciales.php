<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tomas parciales: una toma puede limitarse a una línea, una marca y/o un proveedor.
 * Sin ninguno de los tres, la toma es completa (todo el almacén).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tomas_inventario', function (Blueprint $table) {
            $table->foreignId('id_linea')->nullable()->constrained('linea', 'id_linea');
            $table->foreignId('id_marca')->nullable()->constrained('marcas', 'id_marcas');
            $table->foreignId('id_proveedor')->nullable()->constrained('proveedores', 'id_proveedor');
        });
    }

    public function down(): void
    {
        Schema::table('tomas_inventario', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_linea');
            $table->dropConstrainedForeignId('id_marca');
            $table->dropConstrainedForeignId('id_proveedor');
        });
    }
};
