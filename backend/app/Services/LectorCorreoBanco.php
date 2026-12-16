<?php

namespace App\Services;

use Webklex\PHPIMAP\ClientManager;

/**
 * Lee el buzón dedicado (IMAP, solo lectura, conexión cifrada) y guarda las notificaciones del banco.
 * Toda la lógica (firma, lectura del texto, cruce) está fuera de aquí, en servicios probados; esta
 * clase solo conecta, trae los correos recientes del remitente del banco y los entrega.
 */
final class LectorCorreoBanco
{
    /** @return int notificaciones nuevas guardadas */
    public static function leer(): int
    {
        $imap = config('transferencias.imap');
        if (empty($imap['usuario']) || empty($imap['contrasena'])) {
            throw new \RuntimeException('Falta configurar el buzón (TRANSFERENCIAS_IMAP_USUARIO y TRANSFERENCIAS_IMAP_CONTRASENA en .env).');
        }

        $cliente = (new ClientManager)->make([
            'host' => $imap['host'],
            'port' => $imap['puerto'],
            'encryption' => 'ssl',
            'validate_cert' => true,
            'username' => $imap['usuario'],
            'password' => $imap['contrasena'],
            'protocol' => 'imap',
        ]);

        $cliente->connect();
        try {
            $carpeta = $cliente->getFolderByPath($imap['carpeta']);
            if (! $carpeta) {
                throw new \RuntimeException("No existe la carpeta {$imap['carpeta']} en el buzón.");
            }

            // Solo lo reciente y solo del remitente del banco (lo demás ni se descarga)
            $mensajes = $carpeta->query()
                ->whereFrom((string) config('transferencias.remitente'))
                ->whereSince(now()->subDays(2))
                ->leaveUnread()
                ->get();

            $nuevas = 0;
            foreach ($mensajes as $mensaje) {
                $cabeceras = $mensaje->getHeader()?->raw ?? '';
                $messageId = CabecerasCorreo::primero($cabeceras, 'Message-ID') ?? (string) $mensaje->getMessageId();
                $cuerpo = $mensaje->getHTMLBody() ?: $mensaje->getTextBody();

                if (ValidadorTransferencias::registrarNotificacion($messageId, $cabeceras, (string) $cuerpo)) {
                    $nuevas++;
                }
            }

            return $nuevas;
        } finally {
            $cliente->disconnect();
        }
    }
}
