<?php

/*
 * CORS: solo el frontend de Disarlsoft puede llamar a la API desde un navegador.
 *
 * Los orígenes permitidos se configuran en .env (CORS_ALLOWED_ORIGINS, separados por coma), por ejemplo:
 *   CORS_ALLOWED_ORIGINS=http://localhost:5173,https://inventarios.disarbel.com
 * La sesión va en la cabecera Authorization (JWT), no en cookies: no hacen falta credenciales.
 * Content-Disposition se expone para que el navegador lea el nombre de los archivos CSV.
 */
return [
    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values(array_filter(array_map('trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', 'http://localhost:5173'))))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Authorization', 'Content-Type', 'Accept', 'X-Requested-With'],

    'exposed_headers' => ['Content-Disposition'],

    'max_age' => 3600,

    'supports_credentials' => false,
];
