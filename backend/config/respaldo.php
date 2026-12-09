<?php

/*
| Copia de seguridad de la base de datos (php artisan respaldo:crear).
| Se lee con config('respaldo.*'): env() fuera de config/ devuelve null cuando la
| configuración está en caché (config:cache), como en producción.
*/

return [
    // Ruta completa a pg_dump (misma versión del servidor PostgreSQL o más nueva).
    'pg_dump' => env('PG_DUMP_PATH', 'pg_dump'),

    // Carpeta de los respaldos.
    'carpeta' => env('RESPALDO_CARPETA', storage_path('app'.DIRECTORY_SEPARATOR.'respaldos')),

    // Días que se conservan (siempre quedan al menos los 3 más recientes).
    'dias' => max(1, (int) env('RESPALDO_DIAS', 30)),

    // Hora de la tarea programada en routes/console.php (HH:MM).
    'hora' => env('RESPALDO_HORA', '23:30'),
];
