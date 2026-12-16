<?php

namespace App\Console\Commands;

use App\Services\LectorCorreoBanco;
use App\Services\ValidadorTransferencias;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Lee el buzón de notificaciones del banco y cruza los pagos por transferencia pendientes.
 * Programado cada minuto (routes/console.php). Si el buzón no está configurado o falla, igual vence
 * los pagos con más de 24 horas y cruza lo que ya se había leído.
 */
#[Signature('transferencias:revisar')]
#[Description('Lee las notificaciones del banco y valida los pagos por transferencia pendientes')]
class RevisarTransferencias extends Command
{
    public function handle(): int
    {
        $estado = self::SUCCESS;

        try {
            $nuevas = LectorCorreoBanco::leer();
            $this->line("Notificaciones nuevas: {$nuevas}");
        } catch (\Throwable $e) {
            $this->error('No se pudo leer el buzón: '.$e->getMessage());
            logger()->warning('[Transferencias] No se pudo leer el buzón', ['error' => $e->getMessage()]);
            $estado = self::FAILURE;
        }

        $r = ValidadorTransferencias::procesar();
        $this->info("Validados: {$r['validados']} · dudosos: {$r['dudosos']} · vencidos: {$r['vencidos']}");

        return $estado;
    }
}
