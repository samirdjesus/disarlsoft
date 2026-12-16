<?php

namespace App\Services;

/**
 * Cruce entre pagos por transferencia que esperan validación y notificaciones del banco
 * (cálculo puro; probado en tests/Unit). Nunca adivina: ante cualquier ambigüedad, "dudoso".
 *
 * Una notificación sirve a un pago si es por el MISMO valor y la transferencia se hizo dentro de su
 * ventana: desde N minutos antes de registrar el pago (el cliente pudo transferir primero) hasta su
 * vencimiento.
 *  - validado: una sola notificación firmada del valor exacto, y ningún otro pago pendiente la puede usar.
 *  - dudoso:   varias notificaciones posibles; otra venta espera el mismo valor a la misma hora;
 *              solo llegó una notificación sin firma válida; o llegó una por un valor parecido pero distinto.
 *  - pendiente: todavía no hay nada.
 */
final class CruceTransferencias
{
    /** Diferencia máxima (proporción) para avisar que llegó un valor parecido */
    private const PARECIDO = 0.05;

    /**
     * @param  list<array{id: int, valor: float, registrado: int, vence: int}>  $pagos  (marcas de tiempo Unix)
     * @param  list<array{id: int, valor: float, transferencia: int, firma_valida: bool}>  $notificaciones  disponibles o sospechosas
     * @return array<int, array{estado: string, id_notificacion?: int, motivo?: string}> por id de pago
     */
    public static function cruzar(array $pagos, array $notificaciones, int $minutosAntes): array
    {
        $enVentana = fn (array $p, array $n) => $n['transferencia'] >= $p['registrado'] - $minutosAntes * 60
            && $n['transferencia'] <= $p['vence'];
        $mismoValor = fn (array $p, array $n) => round($p['valor'], 2) === round($n['valor'], 2);

        $resultado = [];
        foreach ($pagos as $p) {
            $exactas = array_values(array_filter($notificaciones, fn ($n) => $mismoValor($p, $n) && $enVentana($p, $n)));
            $firmadas = array_values(array_filter($exactas, fn ($n) => $n['firma_valida']));

            if (count($firmadas) > 1) {
                $resultado[$p['id']] = ['estado' => 'dudoso', 'motivo' => sprintf(
                    'Llegaron %d transferencias de %s en el mismo lapso: hay que revisar cuál corresponde.',
                    count($firmadas), self::pesos($p['valor']))];

                continue;
            }

            if (count($firmadas) === 1) {
                $n = $firmadas[0];
                $competidores = array_filter($pagos, fn ($otro) => $otro['id'] !== $p['id'] && $mismoValor($otro, $n) && $enVentana($otro, $n));
                $resultado[$p['id']] = $competidores
                    ? ['estado' => 'dudoso', 'motivo' => 'Otra venta espera una transferencia del mismo valor a la misma hora: hay que revisar a cuál corresponde.']
                    : ['estado' => 'validado', 'id_notificacion' => $n['id']];

                continue;
            }

            if ($exactas) {
                $resultado[$p['id']] = ['estado' => 'dudoso', 'motivo' => 'Llegó una notificación por este valor, pero sin la firma digital del banco: puede ser falsa.'];

                continue;
            }

            $parecidas = array_filter($notificaciones, fn ($n) => $n['firma_valida'] && $enVentana($p, $n)
                && abs($n['valor'] - $p['valor']) <= $p['valor'] * self::PARECIDO);
            if ($parecidas) {
                $valores = implode(', ', array_map(fn ($n) => self::pesos($n['valor']), $parecidas));
                $resultado[$p['id']] = ['estado' => 'dudoso', 'motivo' => "Llegó una transferencia por un valor distinto al esperado ({$valores}): hay que revisarla."];

                continue;
            }

            $resultado[$p['id']] = ['estado' => 'pendiente'];
        }

        return $resultado;
    }

    private static function pesos(float $valor): string
    {
        return '$'.number_format($valor, $valor == floor($valor) ? 0 : 2, ',', '.');
    }
}
