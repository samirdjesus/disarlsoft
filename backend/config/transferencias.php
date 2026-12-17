<?php

/*
| Validación de pagos por transferencia con las notificaciones del banco (Bancolombia).
| Las credenciales del buzón van SOLO en .env. Se leen con config('transferencias.*'):
| env() fuera de config/ devuelve null con la configuración en caché.
*/

return [
    // Buzón dedicado que recibe (por reenvío automático) las notificaciones del banco
    'imap' => [
        'host' => env('TRANSFERENCIAS_IMAP_HOST', 'imap.gmail.com'),
        'puerto' => (int) env('TRANSFERENCIAS_IMAP_PUERTO', 993),
        'usuario' => env('TRANSFERENCIAS_IMAP_USUARIO'),
        // Contraseña de aplicación de Gmail (no la contraseña de la cuenta)
        'contrasena' => env('TRANSFERENCIAS_IMAP_CONTRASENA'),
        'carpeta' => env('TRANSFERENCIAS_IMAP_CARPETA', 'INBOX'),
    ],

    // Remitente del banco y dominios cuya firma DKIM se acepta (la firma la evalúa Gmail al recibir)
    'remitente' => env('TRANSFERENCIAS_REMITENTE', 'alertasynotificaciones@an.notificacionesbancolombia.com'),
    'dominios_firma' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRANSFERENCIAS_DOMINIOS_FIRMA', 'notificacionesbancolombia.com'))))),

    // Últimos dígitos de la cuenta que recibe los pagos: transferencias a otra cuenta no validan ventas
    'cuenta' => env('TRANSFERENCIAS_CUENTA'),

    // Una transferencia cuenta si se hizo desde N minutos antes de registrar el pago hasta su vencimiento
    'minutos_antes' => (int) env('TRANSFERENCIAS_MINUTOS_ANTES', 60),

    // Horas para validar antes de que el pago quede "no validado"
    'horas_vencimiento' => (int) env('TRANSFERENCIAS_HORAS_VENCIMIENTO', 24),

    // Lectura del comprobante (Tesseract, local). Solo sugiere y avisa: siempre valida una persona.
    // En Windows: TRANSFERENCIAS_TESSERACT="C:/Program Files/Tesseract-OCR/tesseract.exe"
    'ocr' => [
        'tesseract' => env('TRANSFERENCIAS_TESSERACT', 'tesseract'),
        'idioma' => env('TRANSFERENCIAS_OCR_IDIOMA', 'spa'),
        'psm' => (int) env('TRANSFERENCIAS_OCR_PSM', 6),
    ],

    // Fotos de los comprobantes (disco privado, nunca público)
    'disco_comprobantes' => env('TRANSFERENCIAS_DISCO', 'local'),
];
