<?php

namespace Tests\Unit;

use Tests\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * En producción la configuración va en caché (php artisan config:cache) y entonces
 * env() devuelve null fuera de config/. Así falló el respaldo diario (PG_DUMP_PATH).
 * Toda lectura del .env debe ir en un archivo de config/ y leerse con config().
 */
class SinEnvFueraDeConfigTest extends TestCase
{
    public function test_no_se_usa_env_fuera_de_config(): void
    {
        $raiz = dirname(__DIR__, 2);
        $hallazgos = [];

        foreach (['app', 'routes', 'database', 'bootstrap/app.php'] as $ruta) {
            foreach ($this->archivosPhp($raiz.'/'.$ruta) as $archivo) {
                foreach (file($archivo) as $n => $linea) {
                    // env( suelto: no ->env( (Process), ni getenv( (variable del proceso, a propósito).
                    if (preg_match('/(?<![\w>$])env\(\s*[\x27"]/', $linea)) {
                        $hallazgos[] = str_replace($raiz.DIRECTORY_SEPARATOR, '', $archivo).':'.($n + 1);
                    }
                }
            }
        }

        $this->assertSame([], $hallazgos, 'Mover estas lecturas de env() a config/ y usar config().');
    }

    public function test_la_configuracion_del_respaldo_tiene_sus_claves(): void
    {
        $config = config('respaldo');

        $this->assertSame(['pg_dump', 'carpeta', 'dias', 'hora'], array_keys($config));
        $this->assertGreaterThanOrEqual(1, $config['dias']);
        $this->assertMatchesRegularExpression('/^\d{1,2}:\d{2}$/', $config['hora']);
    }

    /** @return list<string> */
    private function archivosPhp(string $ruta): array
    {
        if (is_file($ruta)) {
            return [$ruta];
        }

        $archivos = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ruta)) as $f) {
            if ($f->isFile() && $f->getExtension() === 'php') {
                $archivos[] = $f->getPathname();
            }
        }

        return $archivos;
    }
}
