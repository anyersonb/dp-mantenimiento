<?php

namespace App\Filament\Resources\InvoiceSubmissionResource\Pages;

use App\Filament\Resources\InvoiceSubmissionResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewInvoiceSubmission extends ViewRecord
{
    protected static string $resource = InvoiceSubmissionResource::class;

    protected function getHeaderActions(): array
    {
        // Mismas acciones que la tabla; cada una trae su ->visible() y ->authorize().
        return [
            InvoiceSubmissionResource::convertAction(Action::make('convert')),
            InvoiceSubmissionResource::discardAction(Action::make('discard')),
        ];
    }
}
