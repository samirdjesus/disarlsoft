<?php

namespace App\Services;

/**
 * ¿El correo lo firmó de verdad el banco? (cálculo puro; probado en tests/Unit)
 *
 * Gmail, al recibir un correo, revisa su firma DKIM y lo anota arriba de todo en la cabecera
 * "Authentication-Results: mx.google.com; dkim=pass header.i=@dominio ...". Esa línea la escribe Google
 * y se lee directo de Gmail por conexión cifrada, así que es confiable. Las que vienen más abajo pudo
 * escribirlas cualquiera (un correo falso puede traer su propia "Authentication-Results"): solo cuenta
 * la primera de mx.google.com.
 *
 * Con reenvío automático de Gmail el correo llega intacto y la firma del banco sigue siendo válida.
 * Un reenvío manual ("Fwd:") lo firma quien reenvía, no el banco: no pasa.
 */
final class FirmaCorreo
{
    /**
     * @param  list<string>  $authenticationResults  valores de las cabeceras, en orden (la más reciente primero)
     * @param  string  $remitente  dirección del From
     * @param  list<string>  $dominios  dominios del banco aceptados (ej. notificacionesbancolombia.com)
     * @return array{valida: bool, detalle: string}
     */
    public static function evaluar(array $authenticationResults, string $remitente, array $dominios): array
    {
        $deGoogle = null;
        foreach ($authenticationResults as $cabecera) {
            if (preg_match('/^\s*mx\.google\.com\s*;/i', $cabecera)) {
                $deGoogle = $cabecera;
                break;
            }
        }

        if ($deGoogle === null) {
            return ['valida' => false, 'detalle' => 'Sin verificación de Gmail (Authentication-Results de mx.google.com).'];
        }

        $dominioRemitente = self::dominioDe($remitente);
        if (! self::perteneceA($dominioRemitente, $dominios)) {
            return ['valida' => false, 'detalle' => "El remitente ({$dominioRemitente}) no es del banco."];
        }

        preg_match_all('/dkim=(\w+)[^;]*?header\.[id]=@?([A-Za-z0-9.\-]+)/i', $deGoogle, $resultados, PREG_SET_ORDER);
        foreach ($resultados as [, $estado, $dominio]) {
            if (strtolower($estado) === 'pass' && self::perteneceA(strtolower($dominio), $dominios)) {
                return ['valida' => true, 'detalle' => "Firma DKIM válida de {$dominio}."];
            }
        }

        return ['valida' => false, 'detalle' => 'Gmail no encontró una firma DKIM válida del banco.'];
    }

    private static function dominioDe(string $direccion): string
    {
        if (preg_match('/<([^>]+)>/', $direccion, $m)) {
            $direccion = $m[1];
        }

        return strtolower(trim(substr($direccion, (int) strrpos($direccion, '@') + 1)));
    }

    /** "an.notificacionesbancolombia.com" pertenece a "notificacionesbancolombia.com"; "falsonotificacionesbancolombia.com" no. */
    private static function perteneceA(string $dominio, array $dominios): bool
    {
        foreach ($dominios as $permitido) {
            $permitido = strtolower(trim($permitido));
            if ($permitido !== '' && ($dominio === $permitido || str_ends_with($dominio, '.'.$permitido))) {
                return true;
            }
        }

        return false;
    }
}
