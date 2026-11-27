<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * Factura subida por un mecanico desde /field/invoice, pendiente de que un
 * administrador la convierta en orden de trabajo (o la descarte).
 *
 * Los archivos (fotos/PDF) estan en `invoice_submission_files` y viven en el
 * disco local PRIVADO; se sirven solo por la ruta autenticada
 * `invoice-files.download`.
 */
class InvoiceSubmission extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSED = 'processed';

    public const STATUS_DISCARDED = 'discarded';

    protected $guarded = [];

    protected $casts = [
        'invoice_date' => 'date',
        'total' => 'decimal:2',
        'processed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Los archivos fisicos se borran junto con la fila (la cascada de la
        // base borra las filas hijas pero no toca el disco).
        static::deleting(function (InvoiceSubmission $submission) {
            $submission->purgeFiles();
        });
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class)->withTrashed();
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class)->withTrashed();
    }

    public function files(): HasMany
    {
        return $this->hasMany(InvoiceSubmissionFile::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /** Borra del disco los archivos de esta factura (no las filas). */
    public function purgeFiles(): void
    {
        foreach ($this->files()->get() as $file) {
            if ($file->path && Storage::disk('local')->exists($file->path)) {
                Storage::disk('local')->delete($file->path);
            }
        }
    }
}
