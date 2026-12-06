<?php

namespace App\Services;

/**
 * Valores de una devolución de cliente (cálculo puro, sin base de datos; probado en tests/Unit).
 *
 * - Lo devuelto vale lo que el cliente pagó por unidad (total de la línea, con todos sus descuentos,
 *   entre la cantidad vendida). Si con esta devolución se completa lo vendido de la línea, se usa el
 *   saldo exacto (total − lo ya devuelto) para que no queden centavos sueltos.
 * - La compensación se deduce de los valores, no la elige el navegador:
 *     sin productos de cambio  → dinero  (se entrega todo lo devuelto)
 *     cambio igual             → cambio
 *     cambio menor             → combinado (mixto: producto + dinero por la diferencia)
 *     cambio mayor             → cambio, y el cliente paga la diferencia
 */
final class DevolucionCliente
{
    public static function valorLinea(float $totalLinea, float $cantidadVendida, float $yaDevuelta, float $valorYaDevuelto, float $cantidad): float
    {
        if ($cantidadVendida <= 0 || $cantidad <= 0) {
            throw new \InvalidArgumentException('Cantidades inválidas.');
        }

        $restante = Inventario::sumar($cantidadVendida, -$yaDevuelta);
        if ($cantidad > $restante) {
            throw new \InvalidArgumentException("Solo quedan {$restante} por devolver.");
        }

        if ($cantidad == $restante) {
            return max(0.0, round($totalLinea - $valorYaDevuelto, 2));
        }

        return round($totalLinea / $cantidadVendida * $cantidad, 2);
    }

    /**
     * @return array{tipo_compensacion: string, valor_devuelto: float, valor_cambio: float, valor_dinero_entregado: float, valor_cobrado: float}
     */
    public static function compensacion(float $valorDevuelto, float $valorCambio): array
    {
        $devuelto = round($valorDevuelto, 2);
        $cambio = round($valorCambio, 2);
        $diferencia = round($devuelto - $cambio, 2);

        $tipo = match (true) {
            $cambio <= 0 => 'dinero',
            $diferencia > 0 => 'combinado',
            default => 'cambio',
        };

        return [
            'tipo_compensacion' => $tipo,
            'valor_devuelto' => $devuelto,
            'valor_cambio' => $cambio,
            'valor_dinero_entregado' => max(0.0, $diferencia),
            'valor_cobrado' => max(0.0, -$diferencia),
        ];
    }
}
