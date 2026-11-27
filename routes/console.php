<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Motor de alertas: cada día re-evalúa las alertas con los valores finales (crea/resuelve)
// y manda el correo con la foto completa (próximas / vencidas en tolerancia / urgentes).
// Destinatarios: permiso receive_alerts_digest + ALERTS_DIGEST_TO (ver config/alerts.php).
Schedule::command('alerts:scan')->dailyAt('07:00');
