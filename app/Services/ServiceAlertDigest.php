<?php

namespace App\Services;

use App\Models\Machine;

/**
 * Foto COMPLETA, del día, del estado de servicio de la flota para el correo
 * diario de alertas (no solo las alertas nuevas).
 *
 * Solo máquinas ACTIVAS con medidor válido: se excluyen `na` (sin medidor),
 * `broken` (roto) y `no_info` (sin información), y cualquier máquina sin
 * restantes calculables. Tres secciones, cada una ordenada por lo más urgente
 * (menos restantes) primero:
 *
 *   upcoming           0 < restantes <= umbral de ESA máquina
 *   overdue_tolerated  -tolerancia <= restantes <= 0
 *   overdue_urgent     restantes < -tolerancia
 *
 * Tolerancia por unidad: config alerts.overdue_tolerance_hours /
 * alerts.overdue_tolerance_miles. El umbral de "próximas" es el propio de la
 * máquina (Machine::alertThreshold()); una máquina en millas sin umbral
 * configurado no aparece en "próximas" pero sí en las vencidas.
 */
class ServiceAlertDigest
{
    public const SECTIONS = ['upcoming', 'overdue_tolerated', 'overdue_urgent'];

    /** Estados de medidor sin lectura confiable. */
    public const EXCLUDED_METER_STATUSES = ['na', 'broken', 'no_info'];

    /**
     * @return array{upcoming: array<int, array<string, mixed>>, overdue_tolerated: array<int, array<string, mixed>>, overdue_urgent: array<int, array<string, mixed>>}
     */
    public static function build(): array
    {
        $sections = array_fill_keys(self::SECTIONS, []);

        Machine::query()
            ->where('status', 'active')
            ->whereNotIn('hourmeter_status', self::EXCLUDED_METER_STATUSES)
            ->with(['location', 'category', 'make'])
            ->orderBy('id')
            ->chunkById(200, function ($machines) use (&$sections) {
                foreach ($machines as $machine) {
                    $section = self::classify($machine, $remaining);

                    if ($section === null) {
                        continue;
                    }

                    $sections[$section][] = [
                        'machine' => $machine,
                        'remaining' => $remaining,
                    ];
                }
            });

        foreach ($sections as $key => $rows) {
            usort($rows, fn (array $a, array $b) => [$a['remaining'], $a['machine']->id_code] <=> [$b['remaining'], $b['machine']->id_code]);
            $sections[$key] = $rows;
        }

        return $sections;
    }

    public static function isEmpty(array $sections): bool
    {
        foreach (self::SECTIONS as $key) {
            if (! empty($sections[$key])) {
                return false;
            }
        }

        return true;
    }

    public static function total(array $sections): int
    {
        return array_sum(array_map(fn (string $key) => count($sections[$key] ?? []), self::SECTIONS));
    }

    public static function tolerance(Machine $machine): int
    {
        return max(0, (int) config($machine->isMiles() ? 'alerts.overdue_tolerance_miles' : 'alerts.overdue_tolerance_hours'));
    }

    /**
     * @param  int|null  $remaining  (salida) restantes usados para clasificar.
     */
    public static function classify(Machine $machine, ?int &$remaining = null): ?string
    {
        $remaining = $machine->computed_remaining_hours;

        if ($remaining === null || in_array($machine->hourmeter_status, self::EXCLUDED_METER_STATUSES, true)) {
            return null;
        }

        if ($remaining > 0) {
            $threshold = $machine->alertThreshold();

            return $threshold !== null && $remaining <= $threshold ? 'upcoming' : null;
        }

        return $remaining >= -self::tolerance($machine) ? 'overdue_tolerated' : 'overdue_urgent';
    }
}
