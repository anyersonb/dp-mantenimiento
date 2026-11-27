<?php

namespace App\Mail;

use App\Services\ServiceAlertDigest;
use Illuminate\Mail\Mailable;

/**
 * Correo diario con la FOTO COMPLETA del estado de servicio de la flota, en
 * tres secciones (ver App\Services\ServiceAlertDigest). Reemplaza al digest
 * viejo de "solo alertas nuevas".
 *
 * A propósito NO es ShouldQueue: sale en el mismo comando (cron) y se atrapa
 * el fallo por destinatario; en hosting sin worker una cola `database` lo
 * dejaría para siempre en la tabla `jobs`.
 */
class ServiceAlertMail extends Mailable
{
    /**
     * @param  array{upcoming: array<int, array<string, mixed>>, overdue_tolerated: array<int, array<string, mixed>>, overdue_urgent: array<int, array<string, mixed>>}  $sections
     */
    public function __construct(public array $sections) {}

    public function build(): self
    {
        $count = ServiceAlertDigest::total($this->sections);
        $urgent = count($this->sections['overdue_urgent'] ?? []);

        return $this
            ->subject(__($urgent > 0 ? 'alerts.mail_subject_urgent' : 'alerts.mail_subject', [
                'count' => $count,
                'urgent' => $urgent,
            ]))
            ->view('mail.service-alert')
            ->with([
                'sections' => $this->sections,
                'count' => $count,
            ]);
    }
}
