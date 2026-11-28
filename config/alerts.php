<?php

/**
 * Correo diario de alertas de servicio (comando `alerts:scan`, 07:00).
 *
 * Los valores van por env para poder cambiarlos en producción sin tocar
 * código. OJO: con `config:cache` activo hay que volver a correrlo
 * (`php artisan config:clear` / `config:cache`) después de editar el .env.
 */
return [
    /*
     * Tolerancia de máquinas VENCIDAS (restantes <= 0) antes de pasar a
     * "Fuera de tolerancia — urgente". Darwin tolera 100–150 h en horas.
     * Para millas se usa su propio número (las escalas no se mezclan).
     */
    'overdue_tolerance_hours' => (int) env('ALERTS_OVERDUE_TOLERANCE_HOURS', 150),

    'overdue_tolerance_miles' => (int) env('ALERTS_OVERDUE_TOLERANCE_MILES', 500),

    /*
     * Destinatarios EXTRA del correo diario (además de los usuarios con el
     * permiso `receive_alerts_digest`), separados por coma. Pueden no ser
     * usuarios del sistema. Ej.: ALERTS_DIGEST_TO="darwin@dpdevelopment.com".
     */
    'digest_extra_recipients' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('ALERTS_DIGEST_TO', ''))
    ), fn (string $email) => $email !== '')),

    /*
     * Destinatarios EXTRA del aviso de "factura subida" (además de los usuarios
     * con `receive_invoice_submissions`), separados por coma.
     * Ej.: INVOICE_NOTIFY_TO="ops@ejemplo.com".
     */
    'invoice_extra_recipients' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('INVOICE_NOTIFY_TO', ''))
    ), fn (string $email) => $email !== '')),

    /* Idioma del correo para destinatarios que no son usuarios (es|en). */
    'digest_locale' => env('ALERTS_DIGEST_LOCALE', 'es'),
];
