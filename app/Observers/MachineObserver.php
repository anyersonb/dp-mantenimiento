<?php

namespace App\Observers;

use App\Models\Machine;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class MachineObserver
{
    /**
     * Hallazgo A3 (QA Etapa 05): responsable_mantenimiento, que no tiene el
     * permiso verify_data, apagaba needs_review desde el formulario normal de
     * edición de la máquina. La acción "Aprobar datos" ya validaba el
     * permiso; el campo suelto del form, no.
     *
     * Machine usa $guarded = [] (ver comentario en el modelo), así que ocultar
     * o deshabilitar el campo en MachineResource::form() no alcanza como
     * defensa real: un payload manipulado igual llega a Model::save(). Este
     * observer es la única barrera que cubre TODOS los caminos de escritura
     * (panel, tinker vía request autenticado, cualquier otro form futuro),
     * revirtiendo el cambio si quien está autenticado no tiene verify_data.
     *
     * Sin usuario autenticado (seeders, importador del PM Service Report,
     * comandos artisan) se permite sin más: son procesos de confianza fuera
     * del panel, no la vía que reporta A3.
     */
    public function saving(Machine $machine): void
    {
        $this->guardMeterUnit($machine);

        if (! $machine->isDirty('needs_review')) {
            return;
        }

        $user = Auth::user();

        if (! $user) {
            return;
        }

        if ($user->can('verify_data')) {
            return;
        }

        $machine->needs_review = $machine->exists
            ? $machine->getOriginal('needs_review')
            : false;
    }

    /**
     * Barrera real de la unidad del medidor (horas / millas). Vive acá y no en
     * el formulario por lo mismo que needs_review: Machine usa $guarded = [] y
     * un campo deshabilitado no es una barrera.
     *
     * 1. La unidad NO cambia bajo un historial existente: las lecturas y los
     *    valores guardados están en la escala vieja y pasarían a leerse en la
     *    nueva (3,200 horas convertidas en 3,200 millas, sin avisar). El único
     *    camino permitido es `HourmeterReplacementService`, que inicia escala
     *    nueva (`allowMeterUnitChange`). Una máquina sin historial sí se puede
     *    configurar libremente.
     * 2. Una máquina en millas exige intervalo de servicio y aviso anticipado
     *    propios: no existe un default de millas y el default de columna del
     *    intervalo (500) sería 500 millas inventadas.
     */
    private function guardMeterUnit(Machine $machine): void
    {
        if ($machine->exists
            && $machine->isDirty('meter_unit')
            && ! $machine->allowMeterUnitChange
            && $machine->hasMeterHistory()) {
            throw ValidationException::withMessages([
                'meter_unit' => __('fleet.meter_unit_locked'),
            ]);
        }

        // El aviso anticipado tiene que ser menor que el intervalo de servicio
        // (en la unidad de la máquina): con aviso >= intervalo la máquina estaría
        // "próxima a servicio" desde el mismo día del servicio.
        $interval = $machine->getAttributes()['service_interval_hours'] ?? null;

        if ($machine->alert_threshold !== null
            && $interval !== null
            && (int) $interval > 0
            && (int) $machine->alert_threshold >= (int) $interval) {
            throw ValidationException::withMessages([
                'alert_threshold' => __('fleet.alert_threshold_lt_interval'),
            ]);
        }

        if (! $machine->isMiles()) {
            return;
        }

        $attributes = $machine->getAttributes();
        $intervalGiven = array_key_exists('service_interval_hours', $attributes)
            && $attributes['service_interval_hours'] !== null
            && (int) $attributes['service_interval_hours'] > 0;

        if ($machine->alert_threshold === null || (int) $machine->alert_threshold < 1) {
            throw ValidationException::withMessages([
                'alert_threshold' => __('fleet.miles_requires_alert_threshold'),
            ]);
        }

        if (! $intervalGiven) {
            throw ValidationException::withMessages([
                'service_interval_hours' => __('fleet.miles_requires_interval'),
            ]);
        }
    }
}
