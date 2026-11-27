<?php

namespace App\Console\Commands;

use App\Mail\ServiceAlertMail;
use App\Models\Alert;
use App\Models\Machine;
use App\Models\User;
use App\Services\ServiceAlertDigest;
use App\Services\ServiceAlertEngine;
use App\Support\AccessControl;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ScanServiceAlerts extends Command
{
    protected $signature = 'alerts:scan
        {--dry : Muestra el resumen del correo diario sin enviar nada ni tocar la base}
        {--to= : Envía el correo SOLO a este correo (prueba); no marca alertas como notificadas}';

    protected $description = 'Re-evaluate service alerts with the final values (create/resolve) and email the daily fleet service snapshot (upcoming / overdue within tolerance / out of tolerance).';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry');
        $to = trim((string) $this->option('to'));

        if ($to !== '' && ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->error("--to no es un correo válido: {$to}");

            return self::INVALID;
        }

        $created = 0;
        $resolved = 0;

        // 1) Re-evaluación con los valores FINALES de cada máquina activa: crea
        //    la alerta que falte y RESUELVE las que quedaron abiertas con
        //    valores transitorios (p. ej. durante el import del PM report).
        //    En --dry no se toca la base.
        if (! $dry) {
            Machine::query()
                ->where('status', 'active')
                ->chunkById(100, function ($machines) use (&$created, &$resolved) {
                    foreach ($machines as $machine) {
                        $resolved += ServiceAlertEngine::resolveIfAboveThreshold($machine);

                        if (ServiceAlertEngine::evaluate($machine)) {
                            $created++;
                        }
                    }
                });
        }

        // 2) Foto completa del día para el correo.
        $sections = ServiceAlertDigest::build();
        $total = ServiceAlertDigest::total($sections);

        $this->printSummary($sections);

        if (ServiceAlertDigest::isEmpty($sections)) {
            Log::info('alerts:scan finished', ['created' => $created, 'resolved' => $resolved, 'sent' => 0, 'reason' => 'empty']);
            $this->info("Alerts created: {$created}. Resolved: {$resolved}. Nothing to report: email not sent.");

            return self::SUCCESS;
        }

        // 3) Destinatarios: --to (solo ese) o permiso + lista extra de config.
        $recipients = $to !== '' ? $this->recipientsForTest($to) : $this->recipients();

        if ($recipients === []) {
            Log::warning('alerts:scan.no_recipients');
            $this->warn('No recipients: nobody has receive_alerts_digest and ALERTS_DIGEST_TO is empty.');

            return self::SUCCESS;
        }

        if ($dry) {
            $this->line('');
            $this->line('Recipients (dry, nothing sent):');
            foreach ($recipients as $email => $locale) {
                $this->line("  - {$email} [{$locale}]");
            }
            $this->info("DRY: {$total} machine(s) in the snapshot.");

            return self::SUCCESS;
        }

        $sent = 0;
        $failed = 0;

        foreach ($recipients as $email => $locale) {
            try {
                Mail::to($email)->locale($locale)->send(new ServiceAlertMail($sections));
                $sent++;
            } catch (Throwable $e) {
                $failed++;
                Log::error('alerts:scan.mail_failed', ['to' => $email, 'error' => $e->getMessage()]);
                $this->error("Could not send to {$email}.");
            }
        }

        // Las alertas abiertas se dan por notificadas solo en el envío real
        // (no en una prueba con --to) y si al menos un correo salió.
        if ($to === '' && $sent > 0) {
            Alert::query()
                ->where('type', 'service')
                ->where('status', 'open')
                ->whereNull('notified_at')
                ->update(['notified_at' => now()]);
        }

        Log::info('alerts:scan finished', ['created' => $created, 'resolved' => $resolved, 'sent' => $sent, 'failed' => $failed, 'machines' => $total]);
        $this->info("Alerts created: {$created}. Resolved: {$resolved}. Emails sent: {$sent}. Failed: {$failed}.");

        return $failed > 0 && $sent === 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Usuarios con `receive_alerts_digest` (en su idioma) + lista extra de
     * config (idioma `alerts.digest_locale`). Sin duplicados por correo; si un
     * correo extra es también un usuario, manda el idioma del usuario.
     *
     * @return array<string, string> correo => idioma
     */
    protected function recipients(): array
    {
        $recipients = [];

        foreach (AccessControl::activeUsersWith('receive_alerts_digest') as $user) {
            if (filled($user->email)) {
                $recipients[strtolower($user->email)] = $this->localeFor($user->locale);
            }
        }

        foreach ((array) config('alerts.digest_extra_recipients', []) as $email) {
            $email = strtolower(trim((string) $email));

            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                if ($email !== '') {
                    Log::warning('alerts:scan.invalid_extra_recipient', ['email' => $email]);
                }

                continue;
            }

            $recipients[$email] ??= $this->localeFor(User::query()->where('email', $email)->value('locale'));
        }

        return $recipients;
    }

    /** @return array<string, string> */
    protected function recipientsForTest(string $email): array
    {
        $email = strtolower($email);

        return [$email => $this->localeFor(User::query()->where('email', $email)->value('locale'))];
    }

    protected function localeFor(?string $userLocale): string
    {
        foreach ([$userLocale, config('alerts.digest_locale'), 'es'] as $candidate) {
            if (in_array($candidate, ['es', 'en'], true)) {
                return $candidate;
            }
        }

        return 'es';
    }

    /**
     * @param  array<string, array<int, array<string, mixed>>>  $sections
     */
    protected function printSummary(array $sections): void
    {
        foreach (ServiceAlertDigest::SECTIONS as $key) {
            $rows = $sections[$key] ?? [];
            $this->line(sprintf('[%s] %d', $key, count($rows)));

            foreach ($rows as $row) {
                /** @var Machine $machine */
                $machine = $row['machine'];
                $this->line(sprintf('  %-12s %s', $machine->id_code, $machine->formatMeter($row['remaining'])));
            }
        }
    }
}
