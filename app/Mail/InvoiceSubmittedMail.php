<?php

namespace App\Mail;

use App\Filament\Resources\InvoiceSubmissionResource;
use App\Models\InvoiceSubmission;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Facades\Storage;

/**
 * Aviso inmediato de factura subida desde campo. A propósito NO es ShouldQueue:
 * serializar adjuntos grandes a la cola no aporta nada (QUEUE_CONNECTION=sync
 * en producción) y el Notifier ya atrapa los fallos de envío.
 */
class InvoiceSubmittedMail extends Mailable
{
    public function __construct(public InvoiceSubmission $submission, public bool $attachFiles = true) {}

    public function build(): self
    {
        $submission = $this->submission;

        $this->subject(__('invoices.mail_subject', ['machine' => $submission->machine?->id_code ?? '—']))
            ->view('mail.invoice-submitted')
            ->with([
                'submission' => $submission,
                'attachFiles' => $this->attachFiles,
                'panelUrl' => InvoiceSubmissionResource::getUrl('view', ['record' => $submission]),
            ]);

        if ($this->attachFiles) {
            foreach ($submission->files as $file) {
                if (! $file->path || ! Storage::disk('local')->exists($file->path)) {
                    continue;
                }

                $this->attach(
                    Attachment::fromStorageDisk('local', $file->path)
                        ->as($file->original_name ?: basename($file->path))
                        ->withMime($file->mime ?: 'application/octet-stream')
                );
            }
        }

        return $this;
    }
}
