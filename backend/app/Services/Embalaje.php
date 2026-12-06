<?php

namespace App\Services;

/**
 * Cambio de embalaje (cálculo puro, sin base de datos; probado en tests/Unit).
 *
 * Una relación dice cuántas unidades del producto "hijo" salen de una del "padre"
 * (factor; por ejemplo, 1 caja = 12 unidades). La persona siempre escribe cuántos padres:
 *  - desarmar: salen N padres y entran N × factor hijos.
 *  - armar:    salen N × factor hijos y entran N padres.
 * frontend/src/modules/embalajes/embalajes.js repite este cálculo solo para mostrarlo.
 */
final class Embalaje
{
    public const SENTIDOS = ['desarmar', 'armar'];

    /**
     * @return array{cantidad_padre: float, cantidad_hijo: float, delta_padre: float, delta_hijo: float}
     */
    public static function calcular(string $sentido, float $factor, float $cantidadPadre): array
    {
        if (! in_array($sentido, self::SENTIDOS, true)) {
            throw new \InvalidArgumentException("Sentido de conversión desconocido: {$sentido}");
        }
        if ($factor <= 0 || $cantidadPadre <= 0) {
            throw new \InvalidArgumentException('El factor y la cantidad deben ser mayores que cero.');
        }

        $padre = round($cantidadPadre, 2);
        $hijo = round($padre * $factor, 2);
        $signo = $sentido === 'desarmar' ? 1 : -1;

        return [
            'cantidad_padre' => $padre,
            'cantidad_hijo' => $hijo,
            'delta_padre' => -$signo * $padre,
            'delta_hijo' => $signo * $hijo,
        ];
    }
}
