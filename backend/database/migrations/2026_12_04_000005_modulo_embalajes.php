<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cambio de embalaje:
 * - Movimientos propios (embalaje_salida / embalaje_entrada), distintos de los ajustes manuales.
 * - La relación padre → hijo: factor mayor que cero, productos distintos y sin la relación inversa
 *   (con armar y desarmar, una sola relación basta para los dos sentidos).
 * - conversiones_embalaje: cada conversión hecha, con el factor que se usó (si después cambia, el
 *   historial no se altera), quién y dónde. Sus movimientos llevan la referencia EMB-<id_conversion>.
 */
return new class extends Migration
{
    private const TIPOS = ['entrada', 'salida', 'traslado_entrada', 'traslado_salida', 'ajuste_positivo', 'ajuste_negativo'];

    public function up(): void
    {
        $this->tipos([...self::TIPOS, 'embalaje_salida', 'embalaje_entrada']);

        DB::statement('ALTER TABLE embalajes ADD CONSTRAINT embalajes_factor_positivo CHECK (factor_conversion > 0)');
        DB::statement('ALTER TABLE embalajes ADD CONSTRAINT embalajes_productos_distintos CHECK (id_producto_padre <> id_producto_hijo)');
        // La pareja sin importar el orden: impide A→B y B→A a la vez
        DB::statement('CREATE UNIQUE INDEX embalajes_pareja ON embalajes (LEAST(id_producto_padre, id_producto_hijo), GREATEST(id_producto_padre, id_producto_hijo))');

        Schema::create('conversiones_embalaje', function (Blueprint $table) {
            $table->id('id_conversion');
            $table->foreignId('id_embalaje')->constrained('embalajes', 'id_embalaje');
            $table->foreignId('id_almacen')->constrained('almacenes', 'id_almacen');
            $table->string('sentido', 10); // desarmar | armar
            $table->foreignId('id_producto_padre')->constrained('productos', 'id_producto');
            $table->foreignId('id_producto_hijo')->constrained('productos', 'id_producto');
            $table->decimal('factor_conversion', 10, 2);
            $table->decimal('cantidad_padre', 12, 2);
            $table->decimal('cantidad_hijo', 12, 2);
            $table->foreignId('id_usuario')->constrained('usuario', 'id_usuario');
            $table->string('observaciones', 300)->nullable();
            $table->timestamps();

            $table->index(['id_almacen', 'created_at']);
        });

        DB::statement("ALTER TABLE conversiones_embalaje ADD CONSTRAINT conversiones_embalaje_sentido CHECK (sentido IN ('desarmar', 'armar'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('conversiones_embalaje');
        DB::statement('DROP INDEX IF EXISTS embalajes_pareja');
        DB::statement('ALTER TABLE embalajes DROP CONSTRAINT IF EXISTS embalajes_productos_distintos');
        DB::statement('ALTER TABLE embalajes DROP CONSTRAINT IF EXISTS embalajes_factor_positivo');
        DB::statement("UPDATE inventario_movimientos SET tipo = 'ajuste_negativo' WHERE tipo = 'embalaje_salida'");
        DB::statement("UPDATE inventario_movimientos SET tipo = 'ajuste_positivo' WHERE tipo = 'embalaje_entrada'");
        $this->tipos(self::TIPOS);
    }

    private function tipos(array $tipos): void
    {
        $lista = implode(', ', array_map(fn ($t) => "'{$t}'", $tipos));
        DB::statement('ALTER TABLE inventario_movimientos DROP CONSTRAINT inventario_movimientos_tipo_check');
        DB::statement("ALTER TABLE inventario_movimientos ADD CONSTRAINT inventario_movimientos_tipo_check CHECK (tipo IN ({$lista}))");
    }
};
