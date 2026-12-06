<?php

namespace App\Services;

/**
 * Recepción de un traslado (cálculo puro, sin base de datos; probado en tests/Unit).
 *
 * Compara lo enviado con lo que el destino dice haber recibido. Lo recibido no puede ser negativo
 * ni mayor que lo enviado (lo que sobre en destino se corrige con un ajuste). Si llega menos,
 * la diferencia queda registrada en el traslado como faltante en tránsito.
 */
final class RecepcionTraslado
{
    /**
     * @param  array<int, float>  $enviado  id_producto => cantidad enviada
     * @param  array<int, float|int|string|null>  $recibido  id_producto => cantidad recibida (si falta, se asume completo)
     * @param  array<int, string>  $nombres  id_producto => nombre, para los mensajes de error
     * @return array{filas: list<array{id_producto: int, enviada: float, recibida: float, faltante: float}>, errores: list<string>, con_diferencia: int, unidades_faltantes: float}
     */
    public static function evaluar(array $enviado, array $recibido, array $nombres = []): array
    {
        $filas = [];
        $errores = [];
        $conDiferencia = 0;
        $unidadesFaltantes = 0.0;
        $nombre = fn ($id) => isset($nombres[$id]) ? "«{$nombres[$id]}»" : "el producto {$id}";

        foreach (array_diff_key($recibido, $enviado) as $idProducto => $_) {
            $errores[] = ucfirst($nombre($idProducto)).' no está en el traslado.';
        }

        foreach ($enviado as $idProducto => $cantidad) {
            $enviada = round((float) $cantidad, 2);
            $valor = $recibido[$idProducto] ?? null;
            $recibida = $valor === null || $valor === '' ? $enviada : round((float) $valor, 2);

            if (! is_numeric($valor ?? $enviada) || $recibida < 0) {
                $errores[] = "La cantidad recibida de {$nombre($idProducto)} no es válida.";

                continue;
            }
            if ($recibida > $enviada) {
                $errores[] = "De {$nombre($idProducto)} no se puede recibir más de lo enviado ({$enviada}).";

                continue;
            }

            $faltante = Inventario::sumar($enviada, -$recibida);
            if ($faltante > 0) {
                $conDiferencia++;
                $unidadesFaltantes = Inventario::sumar($unidadesFaltantes, $faltante);
            }

            $filas[] = ['id_producto' => (int) $idProducto, 'enviada' => $enviada, 'recibida' => $recibida, 'faltante' => $faltante];
        }

        return [
            'filas' => $filas,
            'errores' => $errores,
            'con_diferencia' => $conDiferencia,
            'unidades_faltantes' => $unidadesFaltantes,
        ];
    }
}
