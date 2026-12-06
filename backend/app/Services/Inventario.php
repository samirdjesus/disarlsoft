<?php

namespace App\Services;

use App\Exceptions\StockInsuficienteException;
use App\Models\InventarioAlmacen;
use App\Models\InventarioMovimiento;
use Illuminate\Support\Facades\DB;

/**
 * Único punto por donde el módulo de Inventario cambia existencias.
 *
 * Cada cambio bloquea la fila de inventario_almacen (lockForUpdate) y deja su movimiento en
 * inventario_movimientos con el stock anterior y el nuevo. Debe llamarse dentro de una
 * transacción (DB::transaction); si no la hay, se rechaza para no soltar el bloqueo antes de tiempo.
 *
 * Los cálculos puros (sin base de datos) son estáticos para poder probarlos en tests/Unit.
 */
class Inventario
{
    // Motivos admitidos para un ajuste manual: código => texto que ve el usuario
    public const MOTIVOS_AJUSTE = [
        'danado' => 'Producto dañado',
        'vencido' => 'Producto vencido',
        'perdida' => 'Pérdida o hurto',
        'consumo_interno' => 'Consumo interno',
        'sobrante' => 'Sobrante encontrado',
        'error_registro' => 'Corrección de un error de registro',
        'otro' => 'Otro',
    ];

    public const TIPOS_MOVIMIENTO = [
        'entrada', 'salida', 'traslado_entrada', 'traslado_salida', 'ajuste_positivo', 'ajuste_negativo',
        'embalaje_salida', 'embalaje_entrada',
    ];

    /**
     * Suma (delta > 0) o resta (delta < 0) existencias y registra el movimiento.
     * Solo las ventas pueden dejar existencias negativas ($permitirNegativo); todo lo demás se rechaza.
     *
     * @throws StockInsuficienteException si el resultado queda negativo y no se permite
     */
    public static function mover(
        int $idAlmacen,
        int $idProducto,
        float $delta,
        string $tipo,
        int $idUsuario,
        ?string $referencia = null,
        ?string $nota = null,
        bool $permitirNegativo = false,
    ): InventarioMovimiento {
        $stock = self::bloquear($idAlmacen, $idProducto);
        $anterior = (float) $stock->stock_actual;
        $nuevo = self::sumar($anterior, $delta);

        if ($nuevo < 0 && ! $permitirNegativo) {
            throw new StockInsuficienteException(sprintf(
                'Existencias insuficientes: hay %s y se intenta descontar %s.',
                self::texto($anterior),
                self::texto(abs($delta)),
            ));
        }

        return self::registrar($stock, $anterior, $nuevo, $tipo, $idUsuario, $referencia, $nota);
    }

    /**
     * Bloquea (y crea en cero si no existe) la fila de existencias de un producto en un almacén.
     * insertOrIgnore evita el choque de dos firstOrCreate simultáneos sobre el índice único.
     */
    public static function bloquear(int $idAlmacen, int $idProducto): InventarioAlmacen
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Inventario::bloquear debe llamarse dentro de una transacción.');
        }

        DB::table('inventario_almacen')->insertOrIgnore([
            'id_almacen' => $idAlmacen,
            'id_producto' => $idProducto,
            'stock_actual' => 0,
            'stock_minimo' => 0,
            'updated_at' => now(),
        ]);

        return InventarioAlmacen::where('id_almacen', $idAlmacen)
            ->where('id_producto', $idProducto)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /** Guarda el nuevo stock de una fila ya bloqueada y crea su movimiento. */
    public static function registrar(
        InventarioAlmacen $stock,
        float $anterior,
        float $nuevo,
        string $tipo,
        int $idUsuario,
        ?string $referencia = null,
        ?string $nota = null,
    ): InventarioMovimiento {
        $stock->update(['stock_actual' => $nuevo]);

        return InventarioMovimiento::create([
            'id_almacen' => $stock->id_almacen,
            'id_producto' => $stock->id_producto,
            'tipo' => $tipo,
            'cantidad' => abs(self::sumar($nuevo, -$anterior)),
            'stock_anterior' => $anterior,
            'stock_nuevo' => $nuevo,
            'referencia' => $referencia,
            'nota' => $nota === null ? null : mb_substr($nota, 0, 200),
            'id_usuario' => $idUsuario,
        ]);
    }

    // ── Cálculos puros ───────────────────────────────────────────────

    /** Suma con dos decimales exactos (las columnas son decimal(12,2)). */
    public static function sumar(float $a, float $b): float
    {
        return round($a + $b, 2);
    }

    public static function tipoAjuste(float $delta): string
    {
        return $delta >= 0 ? 'ajuste_positivo' : 'ajuste_negativo';
    }

    /**
     * Existencias finales al cerrar una toma.
     *
     * La diferencia se mide contra lo que el sistema tenía en el momento de contar, y se aplica
     * sobre el stock al cierre: así las ventas, compras o traslados que ocurran mientras la toma
     * sigue abierta no se pierden. Si el resultado diera negativo (se vendió más de lo contado),
     * queda en cero y se avisa en el movimiento.
     *
     * @return array{nuevo: float, recortado: bool}
     */
    public static function stockAlCerrarToma(float $stockAlCierre, float $stockAlContar, float $contado): array
    {
        $nuevo = self::sumar($stockAlCierre, self::sumar($contado, -$stockAlContar));

        return $nuevo < 0
            ? ['nuevo' => 0.0, 'recortado' => true]
            : ['nuevo' => $nuevo, 'recortado' => false];
    }

    /** Conteo nuevo de un producto: en modo "sumar" se acumula (cada lectura del escáner suma). */
    public static function conteo(?float $contadoActual, float $cantidad, bool $sumar): float
    {
        return $sumar ? self::sumar($contadoActual ?? 0, $cantidad) : round($cantidad, 2);
    }

    private static function texto(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',');
    }
}
