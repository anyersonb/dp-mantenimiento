<?php

namespace App\Notifications\Invoice;

use App\Filament\Resources\InvoiceSubmissionResource;
use App\Models\InvoiceSubmission;
use App\Notifications\Contracts\BuildsNotificationPayload;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Database\Eloquent\Model;

/**
 * Payload de la campanita para una factura recién subida desde campo.
 * Lo recibe quien tenga `receive_invoice_submissions`.
 */
class SubmittedNotificationBuilder implements BuildsNotificationPayload
{
    /**
     * @param  InvoiceSubmission  $subject
     */
    public function build(Model $subject): array
    {
        $notification = FilamentNotification::make()
            ->title(__('invoices.notification_title', ['machine' => $subject->machine?->id_code ?? '—']))
            ->body(__('invoices.notification_body', ['user' => $subject->submitter?->name ?? __('invoices.unknown_user')]))
            ->icon('heroicon-o-document-text')
            ->iconColor('warning')
            ->actions([
                Action::make('view')
                    ->label(__('invoices.notification_action'))
                    ->url(InvoiceSubmissionResource::getUrl('view', ['record' => $subject]))
                    ->markAsRead(),
            ]);

        return $notification->getDatabaseMessage() + [
            'event' => 'invoice.submitted',
            'invoice_submission_id' => $subject->id,
        ];
    }
}
