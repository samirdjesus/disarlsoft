<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Las conversiones hechas antes del módulo dejaron dos movimientos (ajuste_negativo del padre y
 * ajuste_positivo del hijo) con la referencia EMB-<id_embalaje>, que chocaría con EMB-<id_conversion>.
 * Cada pareja se registra como conversión ("desarmar", la única que existía) y sus movimientos pasan
 * a la referencia y a los tipos nuevos. No cambia ninguna existencia.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $salidas = DB::table('inventario_movimientos')
                ->where('referencia', 'like', 'EMB-%')
                ->where('tipo', 'ajuste_negativo')
                ->orderBy('id_movimiento')
                ->get();

            foreach ($salidas as $salida) {
                $idEmbalaje = (int) substr($salida->referencia, 4);
                $embalaje = DB::table('embalajes')->where('id_embalaje', $idEmbalaje)->first();
                $entrada = DB::table('inventario_movimientos')
                    ->where('referencia', $salida->referencia)
                    ->where('tipo', 'ajuste_positivo')
                    ->where('id_almacen', $salida->id_almacen)
                    ->where('created_at', $salida->created_at)
                    ->first();

                if (! $embalaje || ! $entrada || (int) $embalaje->id_producto_padre !== (int) $salida->id_producto) {
                    continue; // no se reconoce la pareja: se deja como estaba
                }

                $idConversion = DB::table('conversiones_embalaje')->insertGetId([
                    'id_embalaje' => $idEmbalaje,
                    'id_almacen' => $salida->id_almacen,
                    'sentido' => 'desarmar',
                    'id_producto_padre' => $salida->id_producto,
                    'id_producto_hijo' => $entrada->id_producto,
                    'factor_conversion' => round((float) $entrada->cantidad / max(0.01, (float) $salida->cantidad), 2),
                    'cantidad_padre' => $salida->cantidad,
                    'cantidad_hijo' => $entrada->cantidad,
                    'id_usuario' => $salida->id_usuario,
                    'observaciones' => 'Registrada antes del módulo de embalajes',
                    'created_at' => $salida->created_at,
                    'updated_at' => $salida->created_at,
                ], 'id_conversion');

                DB::table('inventario_movimientos')->where('id_movimiento', $salida->id_movimiento)
                    ->update(['referencia' => "EMB-{$idConversion}", 'tipo' => 'embalaje_salida']);
                DB::table('inventario_movimientos')->where('id_movimiento', $entrada->id_movimiento)
                    ->update(['referencia' => "EMB-{$idConversion}", 'tipo' => 'embalaje_entrada']);
            }
        });
    }

    public function down(): void
    {
        // Las referencias vuelven a EMB-<id_embalaje>; la migración anterior restaura los tipos
        foreach (DB::table('conversiones_embalaje')->where('observaciones', 'Registrada antes del módulo de embalajes')->get() as $c) {
            DB::table('inventario_movimientos')->where('referencia', "EMB-{$c->id_conversion}")
                ->update(['referencia' => "EMB-{$c->id_embalaje}"]);
            DB::table('conversiones_embalaje')->where('id_conversion', $c->id_conversion)->delete();
        }
    }
};
