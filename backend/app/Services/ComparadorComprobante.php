<?php

namespace App\Services;

/**
 * Compara lo que dice el comprobante (foto del cliente, leída por OCR o escrita por una persona) con una
 * notificación del banco. Cálculo puro, probado en tests/Unit/ComparadorComprobanteTest.php.
 *
 * El comprobante es una imagen que se puede editar: NUNCA valida un pago. Solo sirve para que quien
 * valida vea qué coincide, para avisar inconsistencias y para sugerir cuál notificación corresponde
 * cuando hay varias posibles. La decisión siempre la confirma una persona.
 *
 * Cada campo queda en: coincide · no_coincide · sin_dato (falta en el comprobante o en la notificación).
 * Resultado:
 *  - inconsistente: el valor, la cuenta destino o el número de comprobante no coinciden.
 *  - consistente:   el valor coincide y al menos otro dato también, sin contradicciones.
 *  - insuficiente:  no hay datos para decir nada.
 * La hora distinta NO hace inconsistente (una transferencia desde otro banco puede llegar tarde); solo avisa.
 */
final class ComparadorComprobante
{
    public const MINUTOS_COINCIDE = 10;
    public const MINUTOS_DIFIERE = 30;

    // Palabras del nombre que no identifican a nadie
    private const PALABRAS_VACIAS = ['SAS', 'LTDA', 'SA', 'DE', 'DEL', 'LA', 'LAS', 'LOS', 'EL', 'Y', 'CIA', 'EU', 'BIC', 'SOCIEDAD', 'POR', 'ACCIONES', 'SIMPLIFICADA'];

    /**
     * @param  array{valor?: ?float, fecha?: ?string, hora?: ?string, referencia?: ?string, cuenta_destino?: ?string, cuentas?: list<string>}  $comprobante
     * @param  array{valor: float|string|null, pagador: ?string, cuenta: ?string, transferencia_at: ?string, texto?: ?string}  $notificacion
     * @return array{campos: array<string, array{estado: string, detalle: string}>, resultado: string, puntaje: int, avisos: list<string>}
     */
    public static function comparar(array $comprobante, ?string $textoComprobante, array $notificacion): array
    {
        $campos = [
            'valor' => self::valor($comprobante['valor'] ?? null, $notificacion['valor'] ?? null),
            'hora' => self::hora($comprobante['fecha'] ?? null, $comprobante['hora'] ?? null, $notificacion['transferencia_at'] ?? null),
            'cuenta' => self::cuenta($comprobante['cuenta_destino'] ?? null, $comprobante['cuentas'] ?? [], $notificacion['cuenta'] ?? null),
            'referencia' => self::referencia($comprobante['referencia'] ?? null, $notificacion['texto'] ?? null),
            'pagador' => self::pagador($textoComprobante, $notificacion['pagador'] ?? null),
        ];

        $avisos = [];
        if ($campos['hora']['estado'] === 'no_coincide') {
            $avisos[] = 'La hora del comprobante y la de la notificación no coinciden. Si la transferencia vino de otro banco, puede llegar tarde: verifica en la cuenta.';
        }

        $contradice = $campos['valor']['estado'] === 'no_coincide'
            || $campos['cuenta']['estado'] === 'no_coincide'
            || $campos['referencia']['estado'] === 'no_coincide';
        $puntaje = count(array_filter(
            ['hora', 'cuenta', 'referencia', 'pagador'],
            fn ($c) => $campos[$c]['estado'] === 'coincide',
        )) + ($campos['referencia']['estado'] === 'coincide' ? 1 : 0); // el número de comprobante pesa doble

        $resultado = match (true) {
            $contradice => 'inconsistente',
            $campos['valor']['estado'] === 'coincide' && $puntaje > 0 => 'consistente',
            default => 'insuficiente',
        };

        return ['campos' => $campos, 'resultado' => $resultado, 'puntaje' => $contradice ? 0 : $puntaje, 'avisos' => $avisos];
    }

    /**
     * Cuál notificación sugerir: la única con el mejor puntaje entre las consistentes con firma válida.
     * Empate o nada consistente: ninguna (no se adivina). Una notificación sin firma nunca se sugiere.
     *
     * @param  list<array{id: int, firma_valida: bool, comparacion: array{resultado: string, puntaje: int}}>  $candidatas
     */
    public static function sugerir(array $candidatas): ?int
    {
        $validas = array_values(array_filter($candidatas, fn ($c) => $c['firma_valida'] && $c['comparacion']['resultado'] === 'consistente'));
        if (! $validas) {
            return null;
        }
        usort($validas, fn ($a, $b) => $b['comparacion']['puntaje'] <=> $a['comparacion']['puntaje']);
        if (isset($validas[1]) && $validas[1]['comparacion']['puntaje'] === $validas[0]['comparacion']['puntaje']) {
            return null;
        }

        return $validas[0]['id'];
    }

    // ── Campos ───────────────────────────────────────────────────────

    private static function valor($comprobante, $notificacion): array
    {
        if ($comprobante === null || $notificacion === null) {
            return self::campo('sin_dato', $comprobante === null ? 'El comprobante no muestra el valor (o no se pudo leer).' : 'La notificación no tiene valor.');
        }

        return abs((float) $comprobante - (float) $notificacion) < 0.5
            ? self::campo('coincide', 'Mismo valor: '.self::pesos((float) $comprobante).'.')
            : self::campo('no_coincide', 'El comprobante dice '.self::pesos((float) $comprobante).' y la notificación '.self::pesos((float) $notificacion).'.');
    }

    private static function hora(?string $fecha, ?string $hora, ?string $transferenciaAt): array
    {
        if ($transferenciaAt === null || ($fecha === null && $hora === null)) {
            return self::campo('sin_dato', 'El comprobante no muestra fecha ni hora (o no se pudo leer).');
        }
        $notif = strtotime($transferenciaAt);
        $fechaNotif = date('Y-m-d', $notif);

        if ($fecha !== null && $fecha !== $fechaNotif && $hora === null) {
            return self::campo('no_coincide', "El comprobante es del {$fecha} y la notificación del {$fechaNotif}.");
        }
        if ($hora === null) {
            return self::campo('sin_dato', 'Misma fecha; el comprobante no muestra la hora.');
        }

        $comp = strtotime(($fecha ?? $fechaNotif).' '.$hora.':00');
        $minutos = (int) round(abs($comp - $notif) / 60);
        $detalle = $minutos === 0 ? 'Misma hora.' : "Diferencia de {$minutos} min.";

        return match (true) {
            $minutos <= self::MINUTOS_COINCIDE => self::campo('coincide', $detalle),
            $minutos > self::MINUTOS_DIFIERE => self::campo('no_coincide', $minutos >= 1440 ? 'Fechas distintas.' : $detalle),
            default => self::campo('sin_dato', $detalle),
        };
    }

    /** @param list<string> $cuentas */
    private static function cuenta(?string $destino, array $cuentas, ?string $notificacion): array
    {
        if ($notificacion === null || $notificacion === '') {
            return self::campo('sin_dato', 'La notificación no indica la cuenta.');
        }
        $iguales = fn ($a) => str_ends_with($a, $notificacion) || str_ends_with($notificacion, $a);
        if ($destino !== null) {
            return $iguales($destino)
                ? self::campo('coincide', "Cuenta destino terminada en {$destino}.")
                : self::campo('no_coincide', "El comprobante muestra la cuenta destino terminada en {$destino}, pero el pago entró a la terminada en {$notificacion}.");
        }
        foreach ($cuentas as $c) {
            if ($iguales($c)) {
                return self::campo('coincide', "El comprobante muestra la cuenta terminada en {$c}.");
            }
        }

        return self::campo('sin_dato', 'No se reconoció la cuenta destino en el comprobante.');
    }

    private static function referencia(?string $referencia, ?string $textoNotificacion): array
    {
        if ($referencia === null) {
            return self::campo('sin_dato', 'El comprobante no muestra número de comprobante (o no se pudo leer).');
        }
        if ($textoNotificacion === null || $textoNotificacion === '') {
            return self::campo('sin_dato', "Comprobante N.º {$referencia}; la notificación no trae texto para buscarlo.");
        }
        $plano = preg_replace('/[^A-Z0-9]/', '', LectorComprobante::normalizar($textoNotificacion));
        if (str_contains($plano, $referencia)) {
            return self::campo('coincide', "El número {$referencia} aparece en la notificación.");
        }
        $propia = LectorComprobante::analizar($textoNotificacion)['referencia'];
        if ($propia !== null && $propia !== $referencia) {
            return self::campo('no_coincide', "El comprobante dice N.º {$referencia} y la notificación N.º {$propia}.");
        }

        return self::campo('sin_dato', "El número {$referencia} no aparece en la notificación (Bancolombia no siempre lo incluye).");
    }

    private static function pagador(?string $textoComprobante, ?string $pagador): array
    {
        if ($pagador === null || $textoComprobante === null || trim($textoComprobante) === '') {
            return self::campo('sin_dato', 'No hay texto del comprobante para buscar el nombre.');
        }
        $palabras = fn (string $t) => array_values(array_filter(
            preg_split('/[^A-Z0-9]+/', LectorComprobante::normalizar($t)),
            fn ($p) => strlen($p) >= 3 && ! in_array($p, self::PALABRAS_VACIAS, true),
        ));
        $nombre = array_unique($palabras($pagador));
        $texto = array_flip($palabras($textoComprobante));
        if (! $nombre) {
            return self::campo('sin_dato', 'La notificación no trae un nombre reconocible.');
        }
        $halladas = array_filter($nombre, fn ($p) => isset($texto[$p]));

        return count($halladas) >= min(2, count($nombre))
            ? self::campo('coincide', "El nombre «{$pagador}» aparece en el comprobante.")
            : self::campo('sin_dato', "El nombre «{$pagador}» no aparece en el comprobante (muchas apps no lo muestran).");
    }

    private static function campo(string $estado, string $detalle): array
    {
        return ['estado' => $estado, 'detalle' => $detalle];
    }

    private static function pesos(float $valor): string
    {
        return '$'.number_format($valor, $valor == floor($valor) ? 0 : 2, ',', '.');
    }
}
