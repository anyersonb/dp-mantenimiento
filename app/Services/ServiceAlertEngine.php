<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\Machine;
use App\Support\LocalizedText;

/**
 * Motor de alerta de servicio: única implementación de "esta máquina cruzó el
 * umbral y hay que avisar".
 *
 * Hallazgo E6-15. Vivía dentro de `HorometerReadingObserver`, así que solo se
 * evaluaba cuando nacía, se editaba o se borraba una lectura. Cualquier otro
 * camino que cambiara `remaining_hours` dejaba a la máquina cruzando el umbral
 * **sin alerta**.
 *
 * Se detectó con datos reales, no razonándolo: al importar el PM report del
 * 24/07/2026, EX027 quedó con exactamente 100 h restantes —el umbral— y sin
 * alerta. El motivo es el orden: la lectura de 400 h se crea primero y dispara
 * el motor con el ancla vieja (179 h restantes, por encima del umbral), y recién
 * después el importador escribe el ancla del reporte, que la baja a 100. Nadie
 * volvía a preguntar.
 *
 * Es el mismo patrón de C3 / A4 / E6-03 / E6-13 —la regla en un solo camino—
 * aplicado ahora a las alertas en vez del horómetro.
 */
class ServiceAlertEngine
{
    /**
     * Cierra solas las alertas de servicio ABIERTAS de una máquina que ya
     * volvió a estar POR ENCIMA de su umbral (bug del 2026-11-24: el importador
     * del PM report crea alertas con valores transitorios —lectura nueva antes
     * que el ancla nueva— y nada las cerraba cuando el valor final las dejaba
     * sin motivo; VAC002 -288 h, LD035 2 h, EX012 18 h).
     *
     * NO borra: pasa la alerta a `resolved` (el modelo Alert no guarda quién ni
     * cuándo resolvió, solo `updated_at`). Solo toca `open`: una alerta
     * `acknowledged` ya tiene una persona/OT detrás y se cierra por ahí.
     * Sin valor confiable (sin medidor, restantes desconocidos, millas sin
     * umbral) no se resuelve nada: no hay evidencia de que haya mejorado.
     *
     * @return int cuántas alertas cerró.
     */
    public static function resolveIfAboveThreshold(Machine $machine): int
    {
        $remaining = $machine->computed_remaining_hours;
        $threshold = $machine->alertThreshold();

        if ($machine->hourmeter_status === 'na' || $remaining === null || $threshold === null || $remaining <= $threshold) {
            return 0;
        }

        return Alert::query()
            ->where('machine_id', $machine->id)
            ->where('type', 'service')
            ->where('status', 'open')
            ->update(['status' => 'resolved', 'updated_at' => now()]);
    }

    /**
     * @return bool true si levantó una alerta nueva.
     */
    public static function evaluate(Machine $machine): bool
    {
        // Primero cierra las que ya no corresponden (valor final por encima del
        // umbral); luego, si sigue dentro del umbral, levanta la que falte.
        self::resolveIfAboveThreshold($machine);

        // Umbral POR MÁQUINA y en la unidad de su medidor. Una máquina en millas
        // sin aviso configurado (null) no genera alerta: no hay número que cruzar.
        // Se usa el valor calculado (guardado, o recalculado si el reporte no lo
        // trajo): es el mismo que ve el panel y el correo diario.
        $threshold = $machine->alertThreshold();
        $remaining = $machine->computed_remaining_hours;

        if ($machine->hourmeter_status === 'na' || $remaining === null || $threshold === null || $remaining > $threshold) {
            return false;
        }

        $yaAbierta = Alert::query()
            ->where('machine_id', $machine->id)
            ->where('type', 'service')
            ->where('status', 'open')
            ->exists();

        if ($yaAbierta) {
            return false;
        }

        Alert::create([
            'machine_id' => $machine->id,
            'type' => 'service',
            // E6-10: clave + parámetros, se renderiza en el idioma del que lee.
            'title' => LocalizedText::of('alerts.auto_title', ['machine' => $machine->id_code]),
            // Las alertas guardan clave + parámetros (E6-10): las de horas siguen
            // con la clave de siempre para no tocar las ya persistidas; las de
            // millas tienen la suya.
            'message' => LocalizedText::of($machine->isMiles() ? 'alerts.auto_message_miles' : 'alerts.auto_message', [
                'machine' => $machine->id_code,
                'hours' => $remaining,
            ]),
            'remaining_hours' => $remaining,
            'status' => 'open',
        ]);

        return true;
    }
}
