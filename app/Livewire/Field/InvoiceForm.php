<?php

namespace App\Livewire\Field;

use App\Models\InvoiceSubmission;
use App\Models\Machine;
use App\Services\InvoiceSubmissionNotifier;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

/**
 * "Subir factura" para mecánicos: reemplaza el correo con fotos de facturas.
 *
 * Mismo estilo y misma selección de máquina que ReportForm. Los archivos se
 * guardan en el disco local PRIVADO (como los adjuntos de OT) y solo se sirven
 * por la ruta autenticada `invoice-files.download`.
 */
class InvoiceForm extends Component
{
    use WithFileUploads;

    public const MAX_FILES = 10;

    /** KB (regla `max` de Laravel): 10 MB por archivo. */
    public const MAX_FILE_KB = 10240;

    public const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

    public string $search = '';

    public array $machineResults = [];

    public ?int $machineId = null;

    public ?string $machineLabel = null;

    public string $invoiceDate = '';

    /** Selección actual del input (se vacía tras pasar a $files). */
    public $newFiles = [];

    /** Archivos ya aceptados, listos para guardar. @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $files = [];

    public $total = '';

    public string $vendor = '';

    public string $note = '';

    public bool $submitted = false;

    /**
     * "Hoy" en el huso de la operación (Florida). La app corre en UTC (E6-16,
     * sistémico): de noche en Florida ya es mañana en UTC y la factura nacía con
     * fecha de mañana (visto en el humo de PROD del 27-nov).
     */
    public const BUSINESS_TZ = 'America/New_York';

    public static function localToday(): string
    {
        return now(self::BUSINESS_TZ)->toDateString();
    }

    public function mount(): void
    {
        abort_unless(Auth::user()->can('submit_invoice'), 403);

        $this->invoiceDate = self::localToday();
    }

    public function updatedSearch(): void
    {
        // Todas las máquinas ACTIVAS (incluidas TALLER, AC001, EM-00x).
        $this->machineResults = mb_strlen($this->search) < 1
            ? []
            : Machine::query()
                ->where('status', 'active')
                ->where('id_code', 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $this->search).'%')
                ->orderBy('id_code')
                ->limit(8)
                ->get(['id', 'id_code'])
                ->toArray();
    }

    public function selectMachine(int $id): void
    {
        $machine = Machine::query()->where('status', 'active')->find($id);

        if (! $machine) {
            return;
        }

        $this->machineId = $machine->id;
        $this->machineLabel = $machine->id_code;
        $this->search = '';
        $this->machineResults = [];
        // QA 27-nov: el "Elija una máquina" de un envío anterior quedaba a la vista.
        $this->resetErrorBag('machineId');
    }

    public function clearMachine(): void
    {
        $this->machineId = null;
        $this->machineLabel = null;
    }

    /**
     * Cada selección del input se valida y se SUMA a $files (así se pueden
     * tomar varias fotos una tras otra y quitar una equivocada).
     */
    public function updatedNewFiles(): void
    {
        $incoming = is_array($this->newFiles) ? $this->newFiles : [$this->newFiles];

        $this->newFiles = [];

        if (count($this->files) + count($incoming) > self::MAX_FILES) {
            $this->addError('files', __('invoices.validation_too_many_files', ['max' => self::MAX_FILES]));

            return;
        }

        $this->resetErrorBag('files');
        $this->resetErrorBag('files.*');

        foreach ($incoming as $file) {
            $validator = validator(
                ['file' => $file],
                ['file' => $this->fileRules()],
            );

            if ($validator->fails()) {
                $this->addError('files', __('invoices.validation_file_invalid', ['size' => self::MAX_FILE_KB / 1024]));

                continue;
            }

            $this->files[] = $file;
        }
    }

    public function removeFile(int $index): void
    {
        unset($this->files[$index]);
        $this->files = array_values($this->files);
    }

    /**
     * @return array<int, mixed>
     */
    protected function fileRules(): array
    {
        return [
            'required',
            'file',
            'max:'.self::MAX_FILE_KB,
            'mimes:'.implode(',', self::ALLOWED_EXTENSIONS),
        ];
    }

    protected function rules(): array
    {
        return [
            'machineId' => ['required', 'integer', Rule::exists('machines', 'id')->where('status', 'active')->whereNull('deleted_at')],
            'invoiceDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.self::localToday(), 'after:2000-01-01'],
            'files' => ['required', 'array', 'min:1', 'max:'.self::MAX_FILES],
            'files.*' => $this->fileRules(),
            // decimal(10,2): tope 99,999,999.99 (SQLite no lo haría cumplir, MySQL sí).
            'total' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'vendor' => ['nullable', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function messages(): array
    {
        return [
            'machineId.required' => __('field.validation_required_machine'),
            'machineId.exists' => __('field.validation_required_machine'),
            'invoiceDate.required' => __('invoices.validation_date'),
            'invoiceDate.date_format' => __('invoices.validation_date'),
            'invoiceDate.before_or_equal' => __('invoices.validation_date'),
            'invoiceDate.after' => __('invoices.validation_date'),
            'files.required' => __('invoices.validation_required_files'),
            'files.min' => __('invoices.validation_required_files'),
            'files.max' => __('invoices.validation_too_many_files', ['max' => self::MAX_FILES]),
            'files.*.required' => __('invoices.validation_file_invalid', ['size' => self::MAX_FILE_KB / 1024]),
            'files.*.file' => __('invoices.validation_file_invalid', ['size' => self::MAX_FILE_KB / 1024]),
            'files.*.max' => __('invoices.validation_file_invalid', ['size' => self::MAX_FILE_KB / 1024]),
            'files.*.mimes' => __('invoices.validation_file_invalid', ['size' => self::MAX_FILE_KB / 1024]),
            'total.numeric' => __('invoices.validation_total'),
            'total.min' => __('invoices.validation_total'),
            'total.max' => __('invoices.validation_total'),
        ];
    }

    public function save(): void
    {
        abort_unless(Auth::user()->can('submit_invoice'), 403);

        $this->validate();

        $stored = [];

        try {
            $submission = DB::transaction(function () use (&$stored) {
                $submission = InvoiceSubmission::create([
                    'machine_id' => $this->machineId,
                    'submitted_by' => Auth::id(),
                    'invoice_date' => $this->invoiceDate,
                    'vendor' => trim($this->vendor) !== '' ? trim($this->vendor) : null,
                    'total' => $this->total !== '' && $this->total !== null ? round((float) $this->total, 2) : null,
                    'note' => trim($this->note) !== '' ? trim($this->note) : null,
                    'status' => InvoiceSubmission::STATUS_PENDING,
                ]);

                foreach ($this->files as $file) {
                    // El nombre en disco lo decidimos nosotros (ULID + extensión
                    // validada por contenido); el nombre original del cliente
                    // solo se guarda como etiqueta, nunca como ruta.
                    $extension = strtolower($file->extension() ?: 'bin');
                    $path = $file->storeAs(
                        'invoice-submissions/'.$submission->id,
                        strtolower((string) Str::ulid()).'.'.$extension,
                        'local',
                    );

                    if ($path === false) {
                        throw new \RuntimeException('No se pudo guardar el archivo de la factura.');
                    }

                    $stored[] = $path;

                    $submission->files()->create([
                        'path' => $path,
                        'original_name' => Str::limit(preg_replace('/[\x00-\x1F\x7F]/u', '', basename((string) $file->getClientOriginalName())) ?: 'factura.'.$extension, 250, ''),
                        'mime' => Str::limit((string) $file->getMimeType(), 100, ''),
                        'size' => (int) $file->getSize(),
                    ]);
                }

                return $submission;
            });
        } catch (Throwable $e) {
            // Nada quedó a medias: la transacción revirtió las filas y se borran
            // los archivos que alcanzaron a escribirse. NO se muestra éxito.
            foreach ($stored as $path) {
                Storage::disk('local')->delete($path);
            }

            Log::error('invoice_submission.save_failed', ['user_id' => Auth::id(), 'error' => $e->getMessage()]);

            $this->addError('save', __('invoices.field_save_error'));

            return;
        }

        // Ya persistió: los avisos nunca deben tumbar el guardado.
        try {
            app(InvoiceSubmissionNotifier::class)->notify($submission);
        } catch (Throwable $e) {
            Log::error('invoice_submission.notify_failed', ['invoice_submission_id' => $submission->id, 'error' => $e->getMessage()]);
        }

        $this->submitted = true;
    }

    public function startNew(): void
    {
        $this->reset([
            'machineId', 'machineLabel', 'search', 'machineResults', 'newFiles', 'files',
            'total', 'vendor', 'note', 'submitted',
        ]);
        $this->resetErrorBag();
        $this->invoiceDate = self::localToday();
    }

    public function render()
    {
        return view('livewire.field.invoice-form')
            ->layout('components.layouts.field', ['title' => __('invoices.field_title')]);
    }
}
