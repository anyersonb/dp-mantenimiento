<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HasPapeleraActions;
use App\Filament\Resources\MachineCategoryResource\Pages;
use App\Models\MachineCategory;
use App\Rules\UniqueSlugFrom;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class MachineCategoryResource extends Resource
{
    use HasPapeleraActions;

    protected static ?string $model = MachineCategory::class;

    protected static ?string $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?int $navigationSort = 11;

    public static function getNavigationLabel(): string
    {
        return __('nav.categories');
    }

    public static function getModelLabel(): string
    {
        return __('nav.category_singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('nav.categories');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('fleet.group_admin');
    }

    /* Solo lectura para todos los del panel (view_fleet); gestión solo con manage_machines. */
    public static function canViewAny(): bool
    {
        return Auth::user()?->can('view_fleet') ?? false;
    }

    public static function canView(Model $record): bool
    {
        return Auth::user()?->can('view_fleet') ?? false;
    }

    public static function canCreate(): bool
    {
        return Auth::user()?->can('manage_machines') ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return Auth::user()?->can('manage_machines') ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return Auth::user()?->can('manage_machines') ?? false;
    }

    public static function canDeleteAny(): bool
    {
        return Auth::user()?->can('manage_machines') ?? false;
    }

    /* --------------------- Papelera (Lote A) --------------------- */

    protected static function papeleraResourceKey(): string
    {
        return 'machine_categories';
    }

    protected static function papeleraRecordLabel(Model $record): string
    {
        /** @var MachineCategory $record */
        return (string) $record->name;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->label(__('fleet.category'))->required()
                ->live(onBlur: true)
                ->afterStateUpdated(fn ($state, Forms\Set $set) => $set('slug', Str::slug((string) $state)))
                // Hallazgo E6-07: el indice unico esta en `slug`, que es un
                // campo Hidden derivado de este. Validar aca es lo unico que
                // le muestra al usuario el motivo; antes era un 500 mudo.
                ->rule(fn (?Model $record) => new UniqueSlugFrom('machine_categories', $record?->getKey())),
            Forms\Components\Hidden::make('slug'),
            Forms\Components\TextInput::make('prefix')->label(__('nav.prefix'))->maxLength(5),
            Forms\Components\Toggle::make('is_attachment')->label(__('fleet.is_attachment'))
                ->helperText(__('fleet.is_attachment_help'))->default(false)->columnSpanFull(),
            Forms\Components\TextInput::make('default_service_interval')->label(__('fleet.service_interval'))
                ->numeric()->minValue(0)->default(500)->suffix('h'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                // Se muestra el nombre traducido (lang/{es,en}/categories.php) y
                // no el canónico en inglés: esta tabla era la única pantalla del
                // panel donde la categoría salía sin traducir, así que el cliente
                // veía "Broom Tractor" acá y "Escoba" en la máquina. Se ordena y
                // se busca por `name`, que es el valor real de la columna.
                Tables\Columns\TextColumn::make('name')->label(__('fleet.category'))->searchable()->sortable()->weight('bold')
                    ->formatStateUsing(fn ($state, MachineCategory $record) => $record->display_name ?: $state),
                Tables\Columns\TextColumn::make('prefix')->label(__('nav.prefix'))->badge(),
                Tables\Columns\TextColumn::make('default_service_interval')->label(__('fleet.service_interval'))
                    ->formatStateUsing(fn ($state) => $state.' h'),
                Tables\Columns\IconColumn::make('is_attachment')->label(__('fleet.is_attachment'))->boolean(),
                Tables\Columns\TextColumn::make('machines_count')->label(__('fleet.machines'))->counts('machines')->badge()->color('info'),
            ])
            // Orden manual (2026-09-01): pasa a mandar sort_order en vez de
            // name, para que el orden guardado sea el que se ve. Mismo
            // permiso que edita el catálogo: manage_machines.
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->authorizeReorder(fn () => Auth::user()?->can('manage_machines') ?? false)
            ->filters([
                static::papeleraTrashedFilter(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                static::papeleraRestoreAction(),
                static::papeleraForceDeleteAction(),
            ])
            ->bulkActions([Tables\Actions\BulkActionGroup::make([
                Tables\Actions\DeleteBulkAction::make(),
                static::papeleraRestoreBulkAction(),
                static::papeleraForceDeleteBulkAction(),
            ])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMachineCategories::route('/'),
            'create' => Pages\CreateMachineCategory::route('/create'),
            'edit' => Pages\EditMachineCategory::route('/{record}/edit'),
        ];
    }
}
