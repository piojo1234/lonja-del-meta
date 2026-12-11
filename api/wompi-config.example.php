<?php
// COPIA ESTE ARCHIVO FUERA DE public_html EN HOSTINGER:
// Ruta recomendada: /home/uXXXXXXXX/domains/lonjadeavaluos.com/config/wompi.php
// NUNCA subas el archivo real con secretos a Git ni dentro de public_html.

return [
    // Secreto de Integridad de Wompi (prod_integrity_... o test_integrity_...)
    'integrity_secret' => 'REEMPLAZAR_CON_TU_INTEGRITY_SECRET',

    // Secreto de Eventos de Wompi (prod_events_... para validar webhooks y enviar el correo automático)
    'events_secret'    => 'REEMPLAZAR_CON_TU_EVENTS_SECRET',

    // URL pública de tu sitio y correos para envío automático de descargas
    'site_url'         => 'https://lonjadeavaluos.com',
    'from_email'       => 'noreply@lonjadeavaluos.com',
    'admin_email'      => '', // Opcional: tu correo para recibir copia de cada venta

    // Dominios autorizados para CORS (opcional si el frontend corre en el mismo dominio)
    'allowed_origins'  => [
        'https://lonjadeavaluos.com',
        'https://www.lonjadeavaluos.com',
    ],
];
