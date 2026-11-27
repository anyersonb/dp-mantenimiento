<?php

namespace App\Filament\Resources\MachineResource\Pages;

use App\Filament\Resources\MachineResource;
use App\Models\Machine;
use Filament\Actions;
use Filament\Infolists\Components;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;

class ViewMachine extends ViewRecord
{
    protected static string $resource = MachineResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make(),
        ];
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Components\Section::make(__('fleet.identification'))
                ->columns(3)
                ->schema([
                    Components\TextEntry::make('id_code')->label(__('fleet.id_code'))->weight('bold'),
                    Components\TextEntry::make('category.name')->label(__('fleet.category'))->badge()
                        ->formatStateUsing(fn ($state, $record) => $record->category?->display_name ?? $state),
                    Components\TextEntry::make('make.name')->label(__('fleet.make')),
                    Components\TextEntry::make('model')->label(__('fleet.model')),
                    Components\TextEntry::make('serial')->label(__('fleet.serial')),
                    Components\TextEntry::make('year')->label(__('fleet.year')),
                    Components\TextEntry::make('location.name')->label(__('fleet.location'))->badge()->color('gray')
                        ->formatStateUsing(fn ($state, $record) => $record->location?->display_name ?? $state),
                    Components\TextEntry::make('description')->label(__('fleet.description'))->columnSpan(2),
                ]),

            Components\Section::make(__('fleet.status_service'))
                ->columns(4)
                ->schema([
                    Components\TextEntry::make('status')->label(__('fleet.status'))->badge()
                        ->formatStateUsing(fn ($state) => __('fleet.status_'.$state)),
                    Components\TextEntry::make('meter_unit')->label(__('fleet.meter_unit'))
                        ->formatStateUsing(fn ($state) => __($state === Machine::UNIT_MILES ? 'fleet.meter_unit_miles' : 'fleet.meter_unit_hours')),
                    Components\TextEntry::make('current_hours')
                        ->label(fn (Machine $r) => __($r->isMiles() ? 'fleet.current_miles' : 'fleet.current_hours'))
                        ->placeholder('—')
                        ->formatStateUsing(fn ($state, Machine $r) => $r->formatMeter($state)),
                    Components\TextEntry::make('last_service_hours')
                        ->label(fn (Machine $r) => __($r->isMiles() ? 'fleet.last_service_miles' : 'fleet.last_service_hours'))
                        ->placeholder('—')
                        ->formatStateUsing(fn ($state, Machine $r) => $r->formatMeter($state)),
                    Components\TextEntry::make('computed_remaining_hours')->label(__('fleet.remaining_hours'))->badge()
                        // A null state is never formatted by Filament, so N/A must be the state itself.
                        ->getStateUsing(fn (Machine $r) => $r->hourmeter_status === 'na'
                            ? __('fleet.remaining_na')
                            : $r->computed_remaining_hours)
                        ->formatStateUsing(fn ($state, Machine $r) => $r->hourmeter_status === 'na'
                            ? __('fleet.remaining_na')
                            : $r->formatMeter($state))
                        ->color(fn (Machine $r) => match ($r->service_status) {
                            'overdue' => 'danger', 'due_soon' => 'warning', 'ok' => 'success', default => 'gray',
                        }),
                    Components\TextEntry::make('service_interval_hours')->label(__('fleet.service_interval'))
                        ->formatStateUsing(fn ($state, Machine $r) => $r->formatMeter($state)),
                    Components\TextEntry::make('alert_threshold')->label(__('fleet.alert_threshold'))
                        ->state(fn (Machine $r) => $r->formatMeter($r->alertThreshold())),
                    Components\TextEntry::make('hourmeter_status')->label(__('fleet.hourmeter_status'))->badge()
                        ->formatStateUsing(fn ($state) => match ($state) {
                            'ok' => __('fleet.hm_ok'),
                            'broken' => __('fleet.hm_broken'),
                            'no_info' => __('fleet.hm_no_info'),
                            'na' => __('fleet.hm_na'),
                            'replaced' => __('fleet.hm_replaced'),
                            default => $state,
                        })
                        ->color(fn ($state) => match ($state) { 'ok' => 'success', 'na' => 'gray', default => 'warning' }),
                    Components\TextEntry::make('last_service_date')->label(__('fleet.last_service_date'))->date(),
                    Components\TextEntry::make('current_hours_date')->label(__('fleet.current_hours_date'))->date(),
                ]),

            Components\Section::make(__('fleet.technical'))
                ->columns(3)->collapsible()
                ->schema([
                    Components\TextEntry::make('engine_model')->label(__('fleet.engine_model'))->placeholder('—'),
                    Components\TextEntry::make('battery_cca')->label('CCA')->placeholder('—'),
                    Components\TextEntry::make('tires')->label(__('fleet.tires'))->placeholder('—'),
                    Components\TextEntry::make('electrical_system')->label(__('fleet.electrical'))->placeholder('—'),
                    Components\TextEntry::make('oil_capacity')->label(__('fleet.oil_capacity'))
                        ->columnSpanFull()->placeholder('—'),
                    Components\TextEntry::make('spec_sheet')->label(__('fleet.spec_sheet'))
                        ->columnSpanFull()->prose()->markdown(false)
                        ->extraAttributes(['class' => 'whitespace-pre-wrap'])
                        ->placeholder('—'),
                ]),

            Components\Section::make(__('fleet.images'))
                ->columns(2)->collapsible()
                ->visible(fn (Machine $r) => $r->image || $r->gallery)
                ->schema([
                    Components\ImageEntry::make('image')->label(__('fleet.image')),
                    Components\ImageEntry::make('gallery')->label(__('fleet.gallery'))
                        ->columnSpanFull(),
                ]),

            Components\Section::make(__('fleet.data_control'))
                ->columns(3)->visible(fn (Machine $r) => $r->needs_review || $r->notes)
                ->schema([
                    Components\IconEntry::make('needs_review')->label(__('fleet.needs_review'))->boolean(),
                    Components\TextEntry::make('review_note')->label(__('fleet.review_note'))->columnSpan(2),
                    Components\TextEntry::make('notes')->label(__('fleet.notes'))->columnSpanFull(),
                ]),
        ]);
    }
}
