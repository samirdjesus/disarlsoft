<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Copia de seguridad de la base de datos con pg_dump (formato personalizado, comprimido).
 *
 * - Se guarda en storage/app/respaldos/disarlsoft-AAAAMMDD-HHMMSS.dump (o en RESPALDO_CARPETA).
 * - Borra los respaldos con más de RESPALDO_DIAS días (por defecto 30), conservando siempre los 3 más recientes.
 * - La contraseña va por la variable PGPASSWORD del proceso, nunca en la línea de comandos.
 * - Se programa a diario en routes/console.php; también se puede correr a mano.
 *
 * Restaurar (en una base vacía):
 *   pg_restore --clean --if-exists --no-owner -h HOST -U USUARIO -d BASE archivo.dump
 */
#[Signature('respaldo:crear {--sin-limpiar : No borra respaldos antiguos}')]
#[Description('Crea una copia de seguridad de la base de datos y borra las antiguas')]
class CrearRespaldo extends Command
{
    private const MINIMO_A_CONSERVAR = 3;

    public function handle(): int
    {
        $db = config('database.connections.'.config('database.default'));
        if (($db['driver'] ?? '') !== 'pgsql') {
            $this->error('El respaldo solo está preparado para PostgreSQL.');

            return self::FAILURE;
        }

        $carpeta = env('RESPALDO_CARPETA', storage_path('app'.DIRECTORY_SEPARATOR.'respaldos'));
        File::ensureDirectoryExists($carpeta);

        $archivo = $carpeta.DIRECTORY_SEPARATOR.'disarlsoft-'.now()->format('Ymd-His').'.dump';
        $pgDump = env('PG_DUMP_PATH', 'pg_dump');

        $resultado = Process::timeout(1800)
            ->env(['PGPASSWORD' => (string) ($db['password'] ?? '')])
            ->run([
                $pgDump,
                '--format=custom',
                '--no-owner',
                '--host='.$db['host'],
                '--port='.$db['port'],
                '--username='.$db['username'],
                '--file='.$archivo,
                $db['database'],
            ]);

        if (! $resultado->successful() || ! is_file($archivo) || filesize($archivo) === 0) {
            File::delete($archivo);
            $this->error('No se pudo crear el respaldo: '.trim($resultado->errorOutput() ?: $resultado->output()));
            $this->line('Revisa PG_DUMP_PATH en .env (ruta completa a pg_dump, de la misma versión del servidor o más nueva).');

            return self::FAILURE;
        }

        $this->info(sprintf('Respaldo creado: %s (%s KB)', $archivo, number_format(filesize($archivo) / 1024, 0, ',', '.')));

        if (! $this->option('sin-limpiar')) {
            $this->limpiar($carpeta);
        }

        return self::SUCCESS;
    }

    /** Borra los respaldos más viejos que RESPALDO_DIAS, pero nunca los 3 más recientes. */
    private function limpiar(string $carpeta): void
    {
        $dias = max(1, (int) env('RESPALDO_DIAS', 30));
        $limite = now()->subDays($dias)->getTimestamp();

        $respaldos = collect(File::glob($carpeta.DIRECTORY_SEPARATOR.'disarlsoft-*.dump'))
            ->sortByDesc(fn ($f) => filemtime($f))
            ->values();

        $borrados = $respaldos->slice(self::MINIMO_A_CONSERVAR)
            ->filter(fn ($f) => filemtime($f) < $limite)
            ->each(fn ($f) => File::delete($f))
            ->count();

        if ($borrados) {
            $this->line("Se borraron {$borrados} respaldo(s) con más de {$dias} días.");
        }
    }
}
