<?php

namespace App\Services;

use App\Mail\InvoiceSubmittedMail;
use App\Models\InvoiceSubmission;
use App\Support\AccessControl;
use App\Support\Notifications\NotificationRegistry;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Avisa a los administradores (permiso `receive_invoice_submissions`) de una
 * factura recién subida: correo inmediato + notificación en la campanita.
 *
 * Cada canal va en su propio try/catch: un mailer caído NO debe impedir la
 * campanita ni, sobre todo, deshacer el guardado (el registro ya persistió
 * cuando se llama acá). QUEUE_CONNECTION es `sync` en producción, así que el
 * correo sale dentro de este mismo request; por eso se envía uno por uno.
 */
class InvoiceSubmissionNotifier
{
    /** Suma máxima de adjuntos por correo (15 MB). Si no cabe, solo el link. */
    public const MAX_ATTACH_BYTES = 15 * 1024 * 1024;

    public function notify(InvoiceSubmission $submission): void
    {
        $submission->loadMissing(['machine', 'submitter', 'files']);

        $this->sendMails($submission);

        try {
            NotificationRegistry::dispatch('invoice.submitted', $submission);
        } catch (Throwable $e) {
            Log::error('invoice_submission.bell_failed', ['invoice_submission_id' => $submission->id, 'error' => $e->getMessage()]);
        }
    }

    protected function sendMails(InvoiceSubmission $submission): void
    {
        try {
            $recipients = AccessControl::activeUsersWith('receive_invoice_submissions')
                ->filter(fn ($user) => filled($user->email));
        } catch (Throwable $e) {
            Log::error('invoice_submission.recipients_failed', ['invoice_submission_id' => $submission->id, 'error' => $e->getMessage()]);

            return;
        }

        if ($recipients->isEmpty()) {
            Log::warning('invoice_submission.no_mail_recipients', ['invoice_submission_id' => $submission->id]);

            return;
        }

        $attach = (int) $submission->files->sum('size') < self::MAX_ATTACH_BYTES;

        foreach ($recipients as $recipient) {
            try {
                Mail::to($recipient->email)
                    ->locale($recipient->locale ?: config('app.locale'))
                    ->send(new InvoiceSubmittedMail($submission, $attach));
            } catch (Throwable $e) {
                Log::error('invoice_submission.mail_failed', [
                    'invoice_submission_id' => $submission->id,
                    'user_id' => $recipient->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
