<?php

namespace App\Filament\Resources;

use App\Filament\Resources\InvoiceSubmissionResource\Pages;
use App\Models\InvoiceSubmission;
use App\Models\WorkOrder;
use App\Models\WorkOrderAttachment;
use Filament\Actions\MountableAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists\Components as InfolistComponents;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Facturas recibidas": las facturas que el mecánico sube desde
 * /field/invoice. El administrador las revisa, las convierte en una OT ya
 * completada (con las fotos como adjuntos tipo `invoice`) o las descarta con
 * un motivo.
 *
 * Sin create/edit/delete genéricos: las facturas las crea el mecánico en
 * campo y nunca se editan a mano. Se ve con `receive_invoice_submissions` (o
 * `create_work_order`, que es quien las convierte); convertir exige
 * `create_work_order`; descartar exige `receive_invoice_submissions`.
 */
class InvoiceSubmissionResource extends Resource
{
    protected static ?string $model = InvoiceSubmission::class;

    protected static ?string $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?int $navigationSort = 5;

    public static function getNavigationLabel(): string
    {
        return __('invoices.nav');
    }

    public static function getModelLabel(): string
    {
        return __('invoices.model_singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('invoices.model_plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('fleet.group_operations');
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }

        $count = InvoiceSubmission::query()->where('status', InvoiceSubmission::STATUS_PENDING)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    protected static function canSee(): bool
    {
        $user = Auth::user();

        return $user !== null
            && ($user->can('receive_invoice_submissions') || $user->can('create_work_order'));
    }

    public static function canViewAny(): bool
    {
        return static::canSee();
    }

    public static function canView(Model $record): bool
    {
        return static::canSee();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function canConvert(): bool
    {
        return (bool) Auth::user()?->can('create_work_order');
    }

    public static function canDiscard(): bool
    {
        return (bool) Auth::user()?->can('receive_invoice_submissions');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([]);
    }

    protected static function statusColor(?string $state): string
    {
        return match ($state) {
            InvoiceSubmission::STATUS_PENDING => 'warning',
            InvoiceSubmission::STATUS_PROCESSED => 'success',
            InvoiceSubmission::STATUS_DISCARDED => 'gray',
            default => 'gray',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['machine', 'submitter']))
            ->columns([
                Tables\Columns\TextColumn::make('invoice_date')
                    ->label(__('invoices.date'))->date()->sortable(),
                Tables\Columns\TextColumn::make('machine.id_code')
                    ->label(__('invoices.machine'))->badge()->searchable()->sortable(),
                Tables\Columns\TextColumn::make('vendor')
                    ->label(__('invoices.vendor'))->searchable()->placeholder('—')->limit(40),
                Tables\Columns\TextColumn::make('total')
                    ->label(__('invoices.total'))->numeric(2)->placeholder('—')->sortable(),
                Tables\Columns\TextColumn::make('submitter.name')
                    ->label(__('invoices.submitted_by'))->placeholder('—'),
                Tables\Columns\TextColumn::make('status')
                    ->label(__('invoices.status'))->badge()
                    ->formatStateUsing(fn ($state) => __('invoices.status_'.$state))
                    ->color(fn ($state) => static::statusColor($state))
                    ->sortable(),
                Tables\Columns\TextColumn::make('files_count')
                    ->label(__('invoices.files_count'))->counts('files'),
                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('invoices.submitted_at'))->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label(__('invoices.status'))->options([
                    InvoiceSubmission::STATUS_PENDING => __('invoices.status_pending'),
                    InvoiceSubmission::STATUS_PROCESSED => __('invoices.status_processed'),
                    InvoiceSubmission::STATUS_DISCARDED => __('invoices.status_discarded'),
                ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                static::convertAction(Tables\Actions\Action::make('convert')),
                static::discardAction(Tables\Actions\Action::make('discard')),
            ])
            ->bulkActions([])
            ->emptyStateHeading(__('invoices.empty_heading'))
            ->emptyStateDescription(__('invoices.empty_desc'));
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            InfolistComponents\Section::make()->schema([
                InfolistComponents\TextEntry::make('machine.id_code')->label(__('invoices.machine'))->badge(),
                InfolistComponents\TextEntry::make('invoice_date')->label(__('invoices.date'))->date(),
                InfolistComponents\TextEntry::make('vendor')->label(__('invoices.vendor'))->placeholder('—'),
                InfolistComponents\TextEntry::make('total')->label(__('invoices.total'))->numeric(2)->placeholder('—'),
                InfolistComponents\TextEntry::make('submitter.name')->label(__('invoices.submitted_by'))->placeholder('—'),
                InfolistComponents\TextEntry::make('created_at')->label(__('invoices.submitted_at'))->dateTime(),
                InfolistComponents\TextEntry::make('status')->label(__('invoices.status'))->badge()
                    ->formatStateUsing(fn ($state) => __('invoices.status_'.$state))
                    ->color(fn ($state) => static::statusColor($state)),
                InfolistComponents\TextEntry::make('note')->label(__('invoices.note'))->placeholder('—')->columnSpanFull(),
            ])->columns(3),

            InfolistComponents\Section::make(__('invoices.files'))->schema([
                InfolistComponents\ViewEntry::make('files')
                    ->label('')
                    ->view('filament.infolists.invoice-files')
                    ->columnSpanFull(),
            ]),

            InfolistComponents\Section::make()->schema([
                // (c) Link a la OT creada.
                InfolistComponents\TextEntry::make('workOrder.code')->label(__('invoices.work_order'))
                    ->url(fn (InvoiceSubmission $record) => $record->work_order_id && $record->workOrder
                        && WorkOrderResource::canEdit($record->workOrder)
                        ? WorkOrderResource::getUrl('edit', ['record' => $record->work_order_id])
                        : null)
                    ->color('primary'),
                InfolistComponents\TextEntry::make('processor.name')->label(__('invoices.processed_by')),
                InfolistComponents\TextEntry::make('processed_at')->label(__('invoices.processed_at'))->dateTime(),
                InfolistComponents\TextEntry::make('discard_reason')->label(__('invoices.discard_reason'))->columnSpanFull(),
            ])->columns(3)
                ->visible(fn (InvoiceSubmission $record) => ! $record->isPending()),
        ]);
    }

    /**
     * (a) "Crear OT": modal con el tipo y creación de la OT igual que el
     * cargador manual de facturas.
     *
     * `->visible()` Y `->authorize()`: el primero oculta, el segundo vuelve a
     * exigir el permiso en el servidor al ejecutar.
     */
    public static function convertAction(MountableAction $action): MountableAction
    {
        return $action
            ->label(__('invoices.create_work_order'))
            ->icon('heroicon-o-wrench-screwdriver')
            ->color('primary')
            ->visible(fn (InvoiceSubmission $record) => $record->isPending() && static::canConvert())
            ->authorize(fn () => static::canConvert())
            ->modalHeading(__('invoices.create_work_order_heading'))
            ->modalDescription(__('invoices.create_work_order_desc'))
            ->form([
                Forms\Components\Select::make('type')
                    ->label(__('invoices.wo_type'))
                    ->options([
                        'corrective' => __('invoices.wo_type_corrective'),
                        'preventive' => __('invoices.wo_type_preventive'),
                    ])
                    ->default('corrective')
                    ->native(true)
                    ->required(),
            ])
            ->action(function (InvoiceSubmission $record, array $data, MountableAction $action) {
                if (! static::canConvert()) {
                    abort(403);
                }

                $type = in_array($data['type'] ?? null, ['corrective', 'preventive'], true) ? $data['type'] : 'corrective';

                try {
                    $workOrder = static::convertToWorkOrder($record, $type, Auth::user());
                } catch (\DomainException $e) {
                    Notification::make()->title(__('invoices.wo_already'))->warning()->send();

                    return;
                } catch (Throwable $e) {
                    Log::error('invoice_submission.convert_failed', ['invoice_submission_id' => $record->id, 'error' => $e->getMessage()]);
                    Notification::make()->title(__('invoices.wo_failed'))->danger()->send();

                    return;
                }

                Notification::make()->title(__('invoices.wo_created', ['code' => $workOrder->code]))->success()->send();

                $action->redirect(
                    WorkOrderResource::canEdit($workOrder)
                        ? WorkOrderResource::getUrl('edit', ['record' => $workOrder])
                        : WorkOrderResource::getUrl('index')
                );
            });
    }

    /** (b) "Descartar" con motivo. */
    public static function discardAction(MountableAction $action): MountableAction
    {
        return $action
            ->label(__('invoices.discard'))
            ->icon('heroicon-o-x-circle')
            ->color('gray')
            ->visible(fn (InvoiceSubmission $record) => $record->isPending() && static::canDiscard())
            ->authorize(fn () => static::canDiscard())
            ->modalHeading(__('invoices.discard_heading'))
            ->form([
                Forms\Components\Textarea::make('reason')
                    ->label(__('invoices.discard_reason_label'))
                    ->helperText(__('invoices.discard_reason_help'))
                    ->required()
                    ->maxLength(1000)
                    ->rows(3),
            ])
            ->action(function (InvoiceSubmission $record, array $data) {
                if (! static::canDiscard()) {
                    abort(403);
                }

                $changed = InvoiceSubmission::query()
                    ->whereKey($record->getKey())
                    ->where('status', InvoiceSubmission::STATUS_PENDING)
                    ->update([
                        'status' => InvoiceSubmission::STATUS_DISCARDED,
                        'discard_reason' => $data['reason'],
                        'processed_by' => Auth::id(),
                        'processed_at' => now(),
                        'updated_at' => now(),
                    ]);

                if ($changed === 0) {
                    Notification::make()->title(__('invoices.wo_already'))->warning()->send();

                    return;
                }

                Notification::make()->title(__('invoices.discarded'))->success()->send();
            });
    }

    /**
     * Crea la OT (ya completada, con la fecha de la factura), copia cada
     * archivo como WorkOrderAttachment tipo `invoice` y marca la factura como
     * procesada. Todo o nada: si algo falla se revierten las filas y se borran
     * los archivos copiados.
     *
     * No dispara efectos sobre last_service de la máquina: la OT nace ya
     * `completed` (WorkOrderCompletionService solo corre desde EditWorkOrder /
     * la acción "Completar" cuando el estado CAMBIA a completed, y WorkOrderObserver
     * solo sella completed_by/completed_at).
     *
     * @throws \DomainException si la factura ya no está pendiente.
     */
    public static function convertToWorkOrder(InvoiceSubmission $submission, string $type, ?Model $user): WorkOrder
    {
        $copied = [];

        try {
            return DB::transaction(function () use ($submission, $type, $user, &$copied) {
                /** @var InvoiceSubmission $locked */
                $locked = InvoiceSubmission::query()->whereKey($submission->getKey())->lockForUpdate()->firstOrFail();

                if (! $locked->isPending()) {
                    throw new \DomainException('already processed');
                }

                $locked->load(['files', 'machine', 'submitter']);

                $parts = [
                    'Invoice uploaded by '.($locked->submitter?->name ?? 'unknown').' on '.$locked->invoice_date->format('Y-m-d').'.',
                ];
                if (filled($locked->vendor)) {
                    $parts[] = 'Vendor: '.$locked->vendor.'.';
                }
                if ($locked->total !== null) {
                    $parts[] = 'Total: '.number_format((float) $locked->total, 2).'.';
                }
                if (filled($locked->note)) {
                    $parts[] = 'Note: '.$locked->note;
                }

                $workOrder = static::createWorkOrderWithFreeCode([
                    'machine_id' => $locked->machine_id,
                    'type' => $type,
                    'service_tier' => WorkOrder::SERVICE_TIER_DEFAULT,
                    'status' => 'completed',
                    'opened_at' => $locked->invoice_date->toDateString(),
                    'completed_at' => $locked->invoice_date->toDateString(),
                    'description' => implode(' ', $parts),
                ]);

                foreach ($locked->files as $file) {
                    if (! $file->path || ! Storage::disk('local')->exists($file->path)) {
                        throw new \RuntimeException('Falta el archivo '.$file->id.' en el disco.');
                    }

                    $name = static::safeName($file->original_name, $file->path);
                    $target = 'work-order-attachments/'.$workOrder->id.'/'.strtolower((string) Str::ulid()).'/'.$name;

                    if (! Storage::disk('local')->copy($file->path, $target)) {
                        throw new \RuntimeException('No se pudo copiar el archivo '.$file->id.'.');
                    }

                    $copied[] = $target;

                    WorkOrderAttachment::create([
                        'work_order_id' => $workOrder->id,
                        'type' => 'invoice',
                        'path' => $target,
                        'original_name' => $name,
                    ]);
                }

                $locked->forceFill([
                    'work_order_id' => $workOrder->id,
                    'processed_by' => $user?->getKey(),
                    'processed_at' => now(),
                    'status' => InvoiceSubmission::STATUS_PROCESSED,
                ])->save();

                return $workOrder;
            });
        } catch (Throwable $e) {
            foreach ($copied as $path) {
                Storage::disk('local')->delete($path);
            }

            throw $e;
        }
    }

    /** Nombre de archivo seguro (sin rutas ni caracteres de control). */
    protected static function safeName(?string $original, string $path): string
    {
        $name = basename((string) ($original ?: $path));
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\]/u', '', $name) ?: basename($path);

        return Str::limit($name, 200, '');
    }

    /**
     * Mismo patrón que AlertResource::createWithFreeCode (E6-07/E6-09): el
     * código sale de WorkOrder::nextCode() y se reintenta si alguien se quedó
     * con ese número entre el cálculo y el insert.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected static function createWorkOrderWithFreeCode(array $attributes, int $attempts = 3): WorkOrder
    {
        for ($i = 1; $i <= $attempts; $i++) {
            try {
                return WorkOrder::create(['code' => WorkOrder::nextCode()] + $attributes);
            } catch (UniqueConstraintViolationException $e) {
                if ($i === $attempts) {
                    throw $e;
                }
            }
        }

        throw new \LogicException('unreachable');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInvoiceSubmissions::route('/'),
            'view' => Pages\ViewInvoiceSubmission::route('/{record}'),
        ];
    }
}
