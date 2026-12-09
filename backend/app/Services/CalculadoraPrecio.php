<?php

namespace App\Services;

/**
 * Fórmula del precio de venta de Disarlsoft.
 *
 * Es la ÚNICA fuente de verdad: el servidor recalcula cada venta con esta clase y no confía
 * en los precios que envíe el navegador. frontend/src/modules/ventas/precios.js es una copia
 * para mostrar totales mientras se arma la venta; ambas se comprueban con los mismos casos de
 * tests/fixtures/precios.json.
 *
 * Reglas:
 *  - El precio de venta INCLUYE el IVA: costo sin IVA × (1 + utilidad).
 *  - valor_descuento del producto y los descuentos "en valor" son en pesos y NO incluyen IVA
 *    (el del producto se resta del costo sin IVA).
 *  - Los descuentos en porcentaje multiplican por (1 − %).
 *  - Con cualquier descuento en la línea, el total de la línea se redondea a la centena.
 *  - El total del carrito se redondea al peso.
 *  - La utilidad se calcula sobre la venta SIN IVA.
 */
final class CalculadoraPrecio
{
    // Porcentajes que la pantalla ofrece; el servidor no acepta otros
    public const DESCUENTOS_LINEA = [3, 5, 8, 10, 12, 15, 20, 25, 30];

    public const DESCUENTOS_CARRITO = [3, 5, 8, 10, 12, 15, 20];

    /** Costo de una unidad sin IVA: lista × (12 ÷ docena) × (1 − pie de factura) − descuento en valor. */
    public static function costoNeto(array $producto): float
    {
        $docena = max(1.0, (float) ($producto['docena'] ?? 12)); // admite decimales (bonificaciones)
        $base = (float) $producto['precio_lista']
            * (12 / $docena)
            * (1 - (float) ($producto['descuentopf'] ?? 0));

        return max(0.0, $base - (float) ($producto['valor_descuento'] ?? 0));
    }

    /** Precio de venta de una unidad, IVA incluido y sin descuentos. */
    public static function precioUnitario(array $producto): float
    {
        return self::costoNeto($producto) * (1 + (float) ($producto['utilidad'] ?? 0));
    }

    /** Una línea de la venta, antes del descuento del carrito. */
    public static function linea(array $producto, float $cantidad, float $descuentoPct = 0, float $descuentoValor = 0): array
    {
        $precio = self::precioUnitario($producto);
        $subtotal = $precio * $cantidad;

        $trasPorcentaje = $subtotal * (1 - $descuentoPct / 100);
        // No se puede descontar en pesos más de lo que vale la línea
        $valorAplicado = min(max(0.0, $descuentoValor), $trasPorcentaje);
        $total = $trasPorcentaje - $valorAplicado;

        if ($descuentoPct > 0 || $valorAplicado > 0) {
            $total = max(0.0, round($total / 100) * 100);
        }

        return [
            'precio_unitario' => $precio,
            'subtotal' => $subtotal,
            'descuento_pct_valor' => $subtotal - $trasPorcentaje,
            'descuento_valor' => $valorAplicado,
            'total' => $total,
        ];
    }

    /**
     * Total del carrito y reparto del descuento entre sus líneas, para que la suma de las
     * líneas sea exactamente el total. La última línea absorbe la diferencia de redondeo.
     *
     * @param  array<int|string, float>  $totalesLinea
     */
    public static function carrito(array $totalesLinea, float $descuentoPct = 0, float $descuentoValor = 0): array
    {
        $subtotal = array_sum($totalesLinea);

        $crudo = $descuentoPct > 0 ? $subtotal * (1 - $descuentoPct / 100) : $subtotal;
        $crudo -= max(0.0, $descuentoValor);
        $total = max(0.0, round($crudo));

        $descuentoTotal = $subtotal - $total;
        $reparto = [];
        $acumulado = 0.0;
        $pendientes = count($totalesLinea);

        foreach ($totalesLinea as $clave => $totalLinea) {
            $pendientes--;
            if ($pendientes === 0) {
                $parte = round($descuentoTotal - $acumulado, 2);
            } else {
                $parte = $subtotal > 0 ? round($descuentoTotal * ($totalLinea / $subtotal), 2) : 0.0;
            }
            $acumulado += $parte;
            $reparto[$clave] = $parte;
        }

        return [
            'subtotal' => $subtotal,
            'total' => $total,
            'descuento_total' => $descuentoTotal,
            'reparto' => $reparto,
        ];
    }

    /** ¿El precio unitario final (IVA incluido) queda por debajo del valor mínimo del producto? */
    public static function bajoMinimo(array $producto, float $totalFinalLinea, float $cantidad): bool
    {
        $minimo = (float) ($producto['val_min'] ?? 0);

        return $minimo > 0 && $cantidad > 0 && round($totalFinalLinea / $cantidad, 2) < $minimo;
    }

    /** IVA contenido en el total, venta sin IVA y utilidad (venta sin IVA − costo sin IVA). */
    public static function desglose(array $producto, float $totalFinalLinea, float $cantidad): array
    {
        $neto = $totalFinalLinea / (1 + (float) ($producto['impuesto'] ?? 0));

        return [
            'iva' => round($totalFinalLinea - $neto, 2),
            'venta_neta' => round($neto, 2),
            'utilidad' => round($neto - self::costoNeto($producto) * $cantidad, 2),
        ];
    }

    /**
     * Calcula una venta completa.
     *
     * @param  array<int, array{producto: array, cantidad: float, descuento_pct?: float, descuento_valor?: float}>  $items
     */
    public static function venta(array $items, float $descuentoPctCarrito = 0, float $descuentoValorCarrito = 0): array
    {
        $lineas = [];
        $totales = [];

        foreach ($items as $i => $item) {
            $lineas[$i] = self::linea(
                $item['producto'],
                (float) $item['cantidad'],
                (float) ($item['descuento_pct'] ?? 0),
                (float) ($item['descuento_valor'] ?? 0),
            );
            $totales[$i] = $lineas[$i]['total'];
        }

        $carrito = self::carrito($totales, $descuentoPctCarrito, $descuentoValorCarrito);

        foreach ($lineas as $i => $linea) {
            $producto = $items[$i]['producto'];
            $cantidad = (float) $items[$i]['cantidad'];

            $descuentoCarrito = $carrito['reparto'][$i];
            $totalFinal = round($linea['total'] - $descuentoCarrito, 2);

            $lineas[$i] = $linea + [
                'costo_neto_unitario' => self::costoNeto($producto),
                'descuento_carrito' => $descuentoCarrito,
                'total_final' => $totalFinal,
                'bajo_minimo' => self::bajoMinimo($producto, $totalFinal, $cantidad),
            ] + self::desglose($producto, $totalFinal, $cantidad);
        }

        return [
            'lineas' => $lineas,
            'subtotal' => round($carrito['subtotal'], 2),
            'descuento_carrito' => round($carrito['descuento_total'], 2),
            'total' => $carrito['total'],
        ];
    }
}
