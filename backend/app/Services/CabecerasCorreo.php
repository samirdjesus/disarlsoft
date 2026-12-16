<?php

namespace App\Services;

/**
 * Lee cabeceras de un correo en bruto (cálculo puro; probado en tests/Unit).
 * Una cabecera puede ocupar varias líneas: las que siguen empiezan con espacio o tabulador.
 * Devuelve los valores en el orden del correo (el primero es el más reciente, el que agregó el
 * último servidor por el que pasó).
 */
final class CabecerasCorreo
{
    /** @return list<string> */
    public static function valores(string $crudo, string $nombre): array
    {
        $desplegado = preg_replace("/\r?\n[ \t]+/", ' ', $crudo);
        $valores = [];

        foreach (preg_split("/\r?\n/", (string) $desplegado) as $linea) {
            $dos = strpos($linea, ':');
            if ($dos !== false && strcasecmp(trim(substr($linea, 0, $dos)), $nombre) === 0) {
                $valores[] = trim(substr($linea, $dos + 1));
            }
        }

        return $valores;
    }

    public static function primero(string $crudo, string $nombre): ?string
    {
        return self::valores($crudo, $nombre)[0] ?? null;
    }
}
