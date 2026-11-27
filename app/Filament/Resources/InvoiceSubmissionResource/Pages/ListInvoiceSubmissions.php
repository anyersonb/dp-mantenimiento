<?php

namespace App\Filament\Resources\InvoiceSubmissionResource\Pages;

use App\Filament\Resources\InvoiceSubmissionResource;
use Filament\Resources\Pages\ListRecords;

class ListInvoiceSubmissions extends ListRecords
{
    protected static string $resource = InvoiceSubmissionResource::class;

    protected function getHeaderActions(): array
    {
        // Las facturas las sube el mecánico desde /field/invoice; no se dan de alta aquí.
        return [];
    }
}
