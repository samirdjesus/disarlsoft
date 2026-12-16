<?php

namespace App\Services;

/**
 * Lee el texto de una notificación de Bancolombia de transferencia recibida (cálculo puro, sin base de
 * datos ni correo; probado en tests/Unit). Ejemplo real:
 *
 *   "Bancolombia: Recibiste una transferencia por $299,000 de MARTHA OSORIO ESTUDIOS SAS en tu cuenta
 *    **0331, el 07/12/2026 a las 09:58. Si tienes dudas, hablemos: ..."
 *
 * Solo extrae datos: que el correo sea auténtico (firma DKIM del banco) se verifica aparte.
 * Solo acepta "Recibiste una transferencia": pagos, compras o transferencias hechas se ignoran (null).
 * Bancolombia escribe el valor con coma de miles y punto decimal ($1,250,000.50).
 */
final class NotificacionBancolombia
{
    private const PATRON = '/Recibiste\s+una\s+transferencia\s+por\s+\$\s*([\d,]+(?:\.\d{1,2})?)\s+de\s+(.+?)\s+en\s+tu\s+cuenta\s+\*+\s*(\d{3,6})\s*,\s*el\s+(\d{1,2})\/(\d{1,2})\/(\d{4})\s+a\s+las\s+(\d{1,2}):(\d{2})/iu';

    /**
     * fecha_hora queda en "AAAA-MM-DD HH:MM:00", hora de Colombia, como la escribe el banco.
     *
     * @return array{valor: float, pagador: string, cuenta: string, fecha_hora: string}|null
     */
    public static function leer(string $texto): ?array
    {
        // El correo es HTML: puede traer etiquetas, entidades y saltos de línea en medio de una frase
        $plano = html_entity_decode(strip_tags($texto), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plano = preg_replace('/\s+/u', ' ', $plano);

        if (! preg_match(self::PATRON, $plano, $m)) {
            return null;
        }

        [, $valor, $pagador, $cuenta, $dia, $mes, $anio, $hora, $minuto] = $m;

        // Coma de miles: solo se aceptan grupos de tres dígitos ("299,000"; no "29,90")
        if (! preg_match('/^\d{1,3}(,\d{3})*(\.\d{1,2})?$/', $valor)) {
            return null;
        }
        if (! checkdate((int) $mes, (int) $dia, (int) $anio) || (int) $hora > 23 || (int) $minuto > 59) {
            return null;
        }

        $numero = round((float) str_replace(',', '', $valor), 2);
        if ($numero <= 0) {
            return null;
        }

        return [
            'valor' => $numero,
            'pagador' => mb_substr(trim($pagador), 0, 150),
            'cuenta' => $cuenta,
            'fecha_hora' => sprintf('%04d-%02d-%02d %02d:%02d:00', $anio, $mes, $dia, $hora, $minuto),
        ];
    }
}
