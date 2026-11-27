<?php

namespace App\Services;

use App\Models\Machine;
use App\Models\MachinePart;
use App\Models\User;
use App\Support\LocalizedText;
use Illuminate\Support\Facades\DB;

/**
 * Reemplazo físico de horómetro (regla-horometro.md, sec. 2.2). No es una
 * lectura: el contador vuelve a empezar en una escala que no es comparable
 * con la anterior. Este servicio registra el evento, re-ancla el seguimiento
 * de servicio a la escala nueva y deja todo en un evento propio de la
 * bitácora (no un "updated" más).
 *
 * También es el ÚNICO camino para cambiar la unidad del medidor de una máquina
 * que ya tiene historial (horas <-> millas): el instrumento nuevo arranca una
 * escala nueva, así que el cambio de unidad entra con las mismas garantías
 * (frontera `hours_scale_since`, ancla nueva, evento propio en la bitácora) y
 * nunca reinterpreta lecturas viejas en la unidad nueva.
 */
class HourmeterReplacementService
{
    public function replace(
        Machine $machine,
        int $oldFinalHours,
        int $newInitialHours,
        ?string $note,
        ?User $causer,
        ?string $newUnit = null,
        ?int $newServiceInterval = null,
        ?int $newAlertThreshold = null,
    ): Machine {
        $unitChanges = $newUnit !== null && $newUnit !== $machine->meterUnit();

        if ($unitChanges) {
            // Misma exigencia que el formulario: el intervalo y el aviso del
            // medidor nuevo no se heredan de la unidad vieja.
            if ($newUnit === Machine::UNIT_MILES && ($newServiceInterval === null || $newServiceInterval < 1 || $newAlertThreshold === null || $newAlertThreshold < 1)) {
                throw new \InvalidArgumentException('A miles meter needs its own service interval and alert threshold.');
            }
            if (! in_array($newUnit, Machine::METER_UNITS, true)) {
                throw new \InvalidArgumentException("Unknown meter unit [{$newUnit}].");
            }

            $effectiveInterval = $newServiceInterval ?? $machine->service_interval_hours;
            if ($newAlertThreshold !== null && $effectiveInterval !== null && $newAlertThreshold >= $effectiveInterval) {
                throw new \InvalidArgumentException('The alert threshold must be lower than the service interval.');
            }
        }

        return DB::transaction(function () use ($machine, $oldFinalHours, $newInitialHours, $note, $causer, $unitChanges, $newUnit, $newServiceInterval, $newAlertThreshold) {
            $oldUnit = $machine->meterUnit();
            $clearedParts = [];

            if ($unitChanges) {
                $machine->allowMeterUnitChange = true;
                $machine->meter_unit = $newUnit;
                $machine->service_interval_hours = $newServiceInterval ?? $machine->service_interval_hours;
                $machine->alert_threshold = $newAlertThreshold;

                // El intervalo de cambio de las partes (`change_interval_hours`)
                // está en la escala vieja ("250 h" pasaría a leerse "250 mi").
                // NO se convierte (no hay equivalencia honesta entre horas y
                // millas) ni se deja con la unidad nueva puesta: se vacía y los
                // valores viejos quedan en la bitácora de este evento para que
                // se carguen de nuevo en la unidad nueva.
                $clearedParts = MachinePart::query()->where('machine_id', $machine->id)
                    ->whereNotNull('change_interval_hours')
                    ->pluck('change_interval_hours', 'id')
                    ->all();

                if ($clearedParts !== []) {
                    MachinePart::query()->where('machine_id', $machine->id)->whereNotNull('change_interval_hours')->update(['change_interval_hours' => null]);
                }
            }

            // "hours_adjustment" sigue significando "súmale esto a current_hours
            // para saber las horas reales acumuladas" (valor de reventa,
            // garantías, informes — sec. 2.1). Se recalcula para que ese total
            // no se pierda al reiniciar el contador en la escala nueva.
            // Con cambio de unidad el "total acumulado" viejo no se puede
            // sumar en la unidad nueva: el ajuste arranca en 0.
            $machine->hours_adjustment = $unitChanges
                ? 0
                : $oldFinalHours + $machine->hours_adjustment - $newInitialHours;

            $machine->hourmeter_status = 'replaced';
            $machine->current_hours = $newInitialHours;
            $machine->current_hours_date = now();

            // Hallazgo E6-13 (lo encontró el centinela de caminos de horómetro,
            // y era un hueco propio). La columna `hours_scale_since` se agregó
            // con E6-01..04 justamente para esto y **nadie la escribía**:
            //
            // Sin frontera de escala, las lecturas de la escala vieja siguen en
            // el historial sin marca. La primera lectura nueva dispara el
            // recálculo completo, éste se queda con la lectura más alta —que es
            // la de la escala vieja— y la máquina vuelve de 20 h a 180 h. El
            // recálculo estaba bien; le faltaba el dato.
            //
            // Granularidad: la columna es una fecha, así que una lectura de la
            // escala vieja tomada HOY, antes del reemplazo, quedaría del lado
            // nuevo. Se acepta a cambio de que una lectura del mismo día
            // posterior al reemplazo sí cuente, que es el caso frecuente.
            $machine->hours_scale_since = now()->toDateString();

            // Re-ancla el seguimiento de servicio en la escala nueva: a partir
            // de aquí last_service_hours se expresa en la lectura del
            // horómetro nuevo, y el ancla de remaining_hours arranca en el
            // intervalo completo (no hay forma honesta de heredar el
            // remaining anterior a través de un cambio de escala).
            $machine->last_service_hours = $newInitialHours;
            $machine->last_service_date = now();
            $machine->remaining_anchor_hours = $machine->service_interval_hours;
            $machine->remaining_anchor_at_hours = $newInitialHours;
            $machine->remaining_hours = $machine->service_interval_hours;

            // El reemplazo debe quedar como su propio evento en la bitácora,
            // no como un "updated" genérico más (sec. 2.2): se suprime el log
            // automático de Machine (LogsActivity) para este guardado puntual
            // y se deja únicamente el evento manual de abajo.
            $machine->disableLogging()->save();
            $machine->enableLogging();
            $machine->allowMeterUnitChange = false;

            activity()
                ->performedOn($machine)
                ->causedBy($causer)
                ->event('hourmeter_replaced')
                ->withProperties([
                    'old_final_hours' => $oldFinalHours,
                    'new_initial_hours' => $newInitialHours,
                    'old_unit' => $oldUnit,
                    'new_unit' => $machine->meterUnit(),
                    // part id => intervalo anterior (en la unidad vieja), solo si cambió la unidad.
                    'cleared_part_intervals' => $clearedParts,
                    'note' => $note,
                ])
                ->log(LocalizedText::of($this->logKey($oldUnit, $machine->meterUnit()), [
                    'machine' => $machine->id_code,
                    'old' => $oldFinalHours,
                    'new' => $newInitialHours,
                ])->encode());

            return $machine;
        });
    }

    /**
     * Clave de la bitácora. Las claves ya persistidas (horas -> horas) no
     * cambian; el cambio de unidad tiene la suya.
     */
    private function logKey(string $oldUnit, string $newUnit): string
    {
        if ($oldUnit === $newUnit) {
            return $newUnit === Machine::UNIT_MILES
                ? 'mgmt.odometer_replaced_log'
                : 'mgmt.hourmeter_replaced_log';
        }

        return $newUnit === Machine::UNIT_MILES
            ? 'mgmt.meter_replaced_hours_to_miles_log'
            : 'mgmt.meter_replaced_miles_to_hours_log';
    }
}
