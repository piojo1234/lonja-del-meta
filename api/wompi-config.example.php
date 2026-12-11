<?php
// COPIA ESTE ARCHIVO FUERA DE public_html EN HOSTINGER:
// Ruta recomendada: /home/uXXXXXXXX/config/wompi.php
// NUNCA subas el archivo real con secretos a Git ni dentro de public_html.

return [
    // Secreto de Integridad de Wompi (prod_integrity_... o test_integrity_...)
    'integrity_secret' => 'REEMPLAZAR_CON_TU_INTEGRITY_SECRET',

    // Secreto de Eventos de Wompi (para validar webhooks futuros)
    'events_secret'    => 'REEMPLAZAR_CON_TU_EVENTS_SECRET',

    // Dominios autorizados para CORS (opcional si el frontend corre en el mismo dominio)
    'allowed_origins'  => [
        'https://tudominio.com',
        'https://www.tudominio.com',
    ],
];
