<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Comparación factura / orden de compra (cálculo puro, sin base de datos; probado en tests/Unit).
 *
 * La usan tanto la pantalla del comparativo como el proceso que ingresa la mercancía, así lo que
 * se ve antes de procesar es exactamente lo que se aplica.
 *
 * Por producto:
 *  - a_ingresar: lo que entra al inventario. Con orden, lo que coincide (mínimo entre pedido y
 *    facturado); en compra directa, todo lo facturado.
 *  - sobrante:   facturado de más (o no pedido). Queda como novedad pendiente.
 *  - faltante:   pedido y no facturado. Queda como novedad pendiente.
 */
final class ComparadorCompra
{
    /**
     * @param  array<int, array{nombre: string, cantidad: float, precio: float}>|null  $pedido
     *                                                                                          id_producto => renglón de la orden; null en compra directa
     * @param  array<int, array{nombre: string, cantidad: float, precio: float}>  $facturado
     *                                                                                        id_producto => renglón de la factura
     * @return list<array<string, mixed>>
     */
    public static function comparar(?array $pedido, array $facturado): array
    {
        $directa = $pedido === null;
        $pedido ??= [];
        $filas = [];

        // Primero el orden de la orden, luego lo que solo trae la factura
        foreach (array_keys($pedido + $facturado) as $idProducto) {
            $p = $pedido[$idProducto] ?? null;
            $f = $facturado[$idProducto] ?? null;

            $pedida = round((float) ($p['cantidad'] ?? 0), 2);
            $facturada = round((float) ($f['cantidad'] ?? 0), 2);
            $aIngresar = $directa ? $facturada : min($pedida, $facturada);

            $precioCotizado = $p === null ? null : round((float) $p['precio'], 2);
            $precioCompra = $f === null ? null : round((float) $f['precio'], 2);

            $filas[] = [
                'id_producto' => (int) $idProducto,
                'nombre_producto' => $f['nombre'] ?? $p['nombre'] ?? '',
                'pedida' => $directa ? null : $pedida,
                'facturada' => $facturada,
                'a_ingresar' => $aIngresar,
                'sobrante' => $directa ? 0.0 : max(0.0, Inventario::sumar($facturada, -$pedida)),
                'faltante' => $directa ? 0.0 : max(0.0, Inventario::sumar($pedida, -$facturada)),
                'precio_cotizado' => $precioCotizado,
                'precio_compra' => $precioCompra,
                // Positivo: la factura cobra más caro de lo cotizado
                'diferencia_precio' => $precioCotizado === null || $precioCompra === null
                    ? null
                    : Inventario::sumar($precioCompra, -$precioCotizado),
            ];
        }

        return $filas;
    }

    /** Totales del comparativo para el encabezado de la pantalla y la respuesta de procesar. */
    public static function resumen(array $filas): array
    {
        $r = [
            'productos' => count($filas),
            'coinciden' => 0,
            'con_sobrante' => 0,
            'con_faltante' => 0,
            'con_cambio_precio' => 0,
            'unidades_a_ingresar' => 0.0,
            'unidades_sobrantes' => 0.0,
            'unidades_faltantes' => 0.0,
        ];

        foreach ($filas as $f) {
            if ($f['sobrante'] > 0) {
                $r['con_sobrante']++;
            }
            if ($f['faltante'] > 0) {
                $r['con_faltante']++;
            }
            if ($f['sobrante'] == 0 && $f['faltante'] == 0) {
                $r['coinciden']++;
            }
            if (($f['diferencia_precio'] ?? 0) != 0) {
                $r['con_cambio_precio']++;
            }
            $r['unidades_a_ingresar'] = Inventario::sumar($r['unidades_a_ingresar'], $f['a_ingresar']);
            $r['unidades_sobrantes'] = Inventario::sumar($r['unidades_sobrantes'], $f['sobrante']);
            $r['unidades_faltantes'] = Inventario::sumar($r['unidades_faltantes'], $f['faltante']);
        }

        return $r;
    }

    /** Total de un renglón: precio × cantidad, a dos decimales. */
    public static function totalLinea(float $precio, float $cantidad): float
    {
        return round($precio * $cantidad, 2);
    }

    /** Siguiente consecutivo dado el último número usado con el mismo prefijo ("OC-DIS-20261204-0007" → 8). */
    public static function siguienteConsecutivo(?string $ultimoNumero): int
    {
        if ($ultimoNumero === null || ! preg_match('/(\d+)$/', $ultimoNumero, $m)) {
            return 1;
        }

        return (int) $m[1] + 1;
    }

    /** Código corto del almacén para el número de la orden: "Almacén Principal" → "ALM". */
    public static function codigoAlmacen(string $nombre): string
    {
        $letras = preg_replace('/[^A-Za-z]/', '', Str::ascii($nombre));

        return strtoupper(substr($letras ?: 'ALM', 0, 3));
    }
}
