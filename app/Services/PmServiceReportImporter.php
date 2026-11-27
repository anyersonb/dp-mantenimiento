<?php

namespace App\Services;

use App\Models\HorometerReading;
use App\Models\Machine;
use App\Models\User;
use App\Rules\CoherentHorometerReading;
use App\Support\LocalizedText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Importa el "PM Service Report" (.xlsx) que el cliente genera cada cierto
 * tiempo y actualiza horas/lecturas de máquinas que YA existen en el sistema.
 *
 * Decisión de negocio confirmada: este importador NUNCA crea máquinas nuevas.
 * Los id_code del reporte que no coincidan con ninguna máquina existente se
 * reportan como "unmatched" para que el responsable de mantenimiento decida
 * si se dan de alta manualmente.
 *
 * Formato del reporte (hoja "Sheet1", 2 filas por máquina):
 *   Fila impar: columna A = "<ID> <DESCRIPCION> <MAKE MODEL> S/N: <serie>"
 *   Fila par:   columna A = ubicación/nota (puede traer "(Add N to current hrs)")
 *               columna E = "<hrs> Hrs <M/D/YY>"  -> último servicio
 *               columna G = "<hrs> Hrs <M/D/YY>"  -> última lectura
 *               columna J = "<hrs> Hrs" | "<n> Mi" | "DUE" -> restantes
 *
 * UNIDAD (horas / millas). Cada máquina se mide en UNA unidad
 * (`machines.meter_unit`) y las columnas `*_hours` guardan "unidades del
 * medidor de esa máquina". Las celdas del reporte pueden venir en horas
 * ("Hrs") o en millas ("Mi", "Mi.", "Mls", "Ml", "Miles": el encabezado del
 * reporte abrevia la columna como "Mls"), a veces con el equivalente en la
 * otra unidad entre paréntesis ("17309 Mi (2730 Hrs) 4/15/26"). El parser
 * extrae lo que hay en cada unidad SIN decidir; la decisión se toma con la
 * máquina delante (`projectToMachineUnit()`):
 *   - se usa el valor que está en la unidad de la máquina;
 *   - si una celda con dato no trae esa unidad (millas en una máquina de horas,
 *     horas en una de millas), la FILA SE RECHAZA entera con motivo y no se
 *     convierte nada. Esa es la garantía del hallazgo de seguridad "Mls entraba
 *     como horas": una cifra en millas nunca puede quedar guardada como horas
 *     (ni al revés). El equivalente entre paréntesis solo se usa si está
 *     rotulado con la unidad de la máquina, nunca como conversión.
 *               columna M = combustible agregado (opcional)
 *
 * El reporte trae encabezados "MACHINE DESCRIPTION" repetidos por cada salto
 * de página impreso; se ignoran y no rompen el conteo de pares de filas.
 *
 * Regla de negocio (misma que database/seeders/FleetSeeder.php, que cargó la
 * flota originalmente desde este mismo tipo de reporte):
 *   - El "remaining_hours" del reporte es la fuente de verdad (snapshot). Solo
 *     se recalcula en vivo (Machine::getComputedRemainingHoursAttribute) cuando
 *     el reporte no trae el dato.
 *   - "hours_adjustment" corrige horómetros reemplazados (ej. EX013 "Add 5714
 *     to current hrs"): se detecta con la misma expresión regular del seeder.
 *
 * A diferencia del seeder (que hace una carga completa y autoritativa), este
 * importador es incremental: si un campo del reporte no se pudo leer para una
 * fila, se deja el valor existente de la máquina sin tocar (se registra un
 * warning) en lugar de sobrescribirlo con null.
 */
class PmServiceReportImporter
{
    private const HEADER_TEXT = 'MACHINE DESCRIPTION';

    /**
     * @return array{updated: array<int, array{id_code: string, current_hours: ?int, remaining_hours: ?int}>, unmatched: array<int, array{id_code: string, row: int}>, warnings: array<int, string>}
     */
    public function import(string $filePath, ?User $causer = null, ?string $originalFilename = null): array
    {
        $rows = $this->parseRows($filePath);

        $updated = [];
        $unmatched = [];
        $warnings = $rows['warnings'];

        // Hallazgo E6-13. Antes, con el mismo id_code repetido "ganaba la última
        // ocurrencia del archivo", asumiendo que las correcciones van al final.
        // El reporte real del 24/07/2026 demuestra que eso es falso y peligroso:
        //
        //   EX027 → #1 400 h del 22/jul (resta 100) · #2 275 h del 17/jun (resta 304)
        //   RL016 → #1  26 h del 28/may (resta 475) · #2 3564 h del 18/mar (resta 500)
        //
        // Con la regla vieja ganaban las #2, o sea la lectura MÁS VIEJA en los
        // dos casos: EX027 retrocedía 125 h y RL016 volvía a la escala anterior
        // de su horómetro reemplazado. Ahora gana la de **fecha de lectura más
        // nueva** y el duplicado se declara como warning para que un humano lo
        // vea, porque un mismo archivo con dos lecturas distintas para la misma
        // máquina es un problema del reporte, no un detalle de implementación.
        $byIdCode = [];
        foreach ($rows['records'] as $record) {
            $anterior = $byIdCode[$record['id_code']] ?? null;

            if ($anterior === null) {
                $byIdCode[$record['id_code']] = $record;

                continue;
            }

            $gana = $this->readingIsNewer($record, $anterior) ? $record : $anterior;
            $pierde = $gana === $record ? $anterior : $record;

            $warnings[] = __('mgmt.import_duplicate_row', [
                'machine' => $record['id_code'],
                'kept_hours' => $this->anyReadingValue($gana) ?? '—',
                'kept_date' => $gana['latest_reading']['date'] ?? '—',
                'dropped_hours' => $this->anyReadingValue($pierde) ?? '—',
                'dropped_date' => $pierde['latest_reading']['date'] ?? '—',
                'unit' => $this->anyReadingUnit($gana),
            ]);

            $byIdCode[$record['id_code']] = $gana;
        }

        $machines = Machine::query()
            ->whereIn('id_code', array_keys($byIdCode))
            ->get()
            ->keyBy('id_code');

        foreach ($byIdCode as $idCode => $record) {
            $machine = $machines->get($idCode);

            if (! $machine) {
                $unmatched[] = ['id_code' => $idCode, 'row' => $record['row']];

                continue;
            }

            try {
                // Los avisos de la aplicación (E6-13: filas que contradicen el
                // historial) salen por referencia: son del import, no del parseo.
                // OJO: `fn () =>` captura por VALOR, así que con una arrow
                // function los avisos por referencia se perdían en silencio y el
                // import informaba cero warnings teniendo warnings.
                $avisosDeLaFila = [];
                $result = DB::transaction(function () use ($machine, $record, $causer, $originalFilename, &$avisosDeLaFila) {
                    return $this->applyToMachine($machine, $record, $causer, $originalFilename, $avisosDeLaFila);
                });
                $warnings = array_merge($warnings, $record['row_warnings'], $avisosDeLaFila);

                if ($result !== null) {
                    $updated[] = $result;
                } else {
                    $warnings[] = __('mgmt.import_warn_no_reading', [
                        'machine' => $idCode,
                        'row' => $record['row'],
                    ]);
                }
            } catch (\Throwable $e) {
                Log::error('pm_report_import.machine_update_failed', [
                    'id_code' => $idCode,
                    'row' => $record['row'],
                    'error' => $e->getMessage(),
                ]);
                $warnings[] = __('mgmt.import_warn_update_failed', [
                    'machine' => $idCode,
                    'row' => $record['row'],
                    'error' => $e->getMessage(),
                ]);
            }
        }

        activity()
            ->causedBy($causer)
            ->event('imported')
            ->withProperties([
                'file' => $originalFilename,
                'updated' => array_column($updated, 'id_code'),
                'unmatched' => array_column($unmatched, 'id_code'),
                'warnings' => $warnings,
            ])
            ->log(LocalizedText::of('mgmt.import_pm_report_log', [
                'updated' => count($updated),
                'unmatched' => count($unmatched),
            ])->encode());

        return [
            'updated' => $updated,
            'unmatched' => $unmatched,
            'warnings' => $warnings,
        ];
    }

    /**
     * ¿La lectura de $a es más nueva que la de $b? Sin fecha legible, la que
     * tenga fecha gana; si ninguna tiene, gana el valor de horas más alto, que
     * es la única pista de orden que queda cuando el reporte no trae fechas.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private function readingIsNewer(array $a, array $b): bool
    {
        $fechaA = $a['latest_reading']['date'] ?? null;
        $fechaB = $b['latest_reading']['date'] ?? null;

        if ($fechaA !== null && $fechaB !== null) {
            return strtotime((string) $fechaA) > strtotime((string) $fechaB);
        }

        if ($fechaA !== $fechaB) {
            return $fechaA !== null;
        }

        return (int) ($this->anyReadingValue($a) ?? 0) > (int) ($this->anyReadingValue($b) ?? 0);
    }

    /** Valor de la lectura del registro en la unidad que traiga (para ordenar y para avisos antes de conocer la máquina). */
    private function anyReadingValue(array $record): ?int
    {
        return $record['latest_reading']['hours'] ?? $record['latest_reading']['miles'] ?? null;
    }

    private function anyReadingUnit(array $record): string
    {
        return ($record['latest_reading']['hours'] ?? null) === null && ($record['latest_reading']['miles'] ?? null) !== null
            ? Machine::suffixFor(Machine::UNIT_MILES)
            : Machine::suffixFor(Machine::UNIT_HOURS);
    }

    /**
     * Proyecta un registro parseado a la unidad de LA MÁQUINA y devuelve el
     * registro en la forma de siempre (`hours` = valor en la unidad del
     * medidor), o null si la fila no es de esta máquina por unidad.
     *
     * Es el único lugar donde se decide la unidad de una fila. Rechaza ENTERA
     * ante cualquier celda con dato que no traiga la unidad de la máquina
     * (misma lógica que la coherencia: aplicar la fila por partes mezcla
     * escalas). "DUE" no tiene unidad y sirve para ambas.
     *
     * @param  array<int, string>  $avisos
     * @return array<string, mixed>|null
     */
    private function projectToMachineUnit(Machine $machine, array $record, array &$avisos): ?array
    {
        $unit = $machine->meterUnit();

        foreach (['last_service', 'latest_reading', 'remaining'] as $cellName) {
            $cell = $record[$cellName];
            $hasData = ($cell['hours'] ?? null) !== null || ($cell['miles'] ?? null) !== null;

            if ($hasData && ($cell[$unit] ?? null) === null) {
                $found = ($cell['hours'] ?? null) !== null ? Machine::UNIT_HOURS : Machine::UNIT_MILES;

                $avisos[] = __('mgmt.import_unit_mismatch', [
                    'machine' => $machine->id_code,
                    'row' => $record['row'],
                    'raw' => $cell['raw'],
                    'found' => __('mgmt.import_unit_name_'.$found),
                    'expected' => __('mgmt.import_unit_name_'.$unit),
                ]);

                return null;
            }
        }

        $projected = $record;
        $projected['last_service']['hours'] = $record['last_service'][$unit] ?? null;
        $projected['latest_reading']['hours'] = $record['latest_reading'][$unit] ?? null;
        $projected['remaining_hours'] = $record['remaining'][$unit] ?? null;

        return $projected;
    }

    /**
     * Aplica un registro parseado del reporte a una máquina existente.
     * Solo pisa los campos para los que el reporte trajo un valor legible.
     *
     * @return ?array{id_code: string, current_hours: ?int, remaining_hours: ?int} null si la fila coincidió con la máquina pero no traía ningún dato legible (nada que actualizar).
     */
    private function applyToMachine(Machine $machine, array $record, ?User $causer, ?string $originalFilename, array &$avisos = []): ?array
    {
        // La unidad manda antes que cualquier otra regla: una fila que no viene
        // en la unidad de esta máquina no se aplica (ni en parte). Ver el
        // docblock de la clase.
        $record = $this->projectToMachineUnit($machine, $record, $avisos);

        if ($record === null) {
            return null;
        }

        // Fase 1: campos que no disparan el observer de HorometerReading pero
        // que su cálculo en vivo SÍ usa (last_service_hours, hours_adjustment).
        // Se aplican antes de crear la lectura para que, si el observer
        // recalcula remaining_hours, lo haga con los datos correctos.
        // Hallazgo E6-13, segunda vuelta. La coherencia se evalúa ANTES de aplicar
        // cualquier campo, porque una fila incoherente no es "una lectura que
        // sobra": es una fila que **no corresponde a esta máquina tal como está
        // hoy**, y aplicarla por partes mezcla escalas.
        //
        // Lo encontré en la corrida real, no razonándolo. RL016 llega con la fila
        // entera en la escala NUEVA del horómetro (último servicio 0 h, lectura
        // 26 h, restantes 475 h) mientras el sistema todavía tiene la escala vieja
        // (3564 h). Rechazando solo la lectura pero aplicando el resto, las
        // restantes quedaron en **−3064 h** = 475 − (3564 − 0): la máquina
        // declarada pasada de servicio por una cuenta entre dos escalas distintas.
        //
        // Se rechaza la fila completa y se declara. El caso real detrás de esto es
        // un reemplazo de horómetro sin registrar, y quien lo registra es una
        // persona con la acción del panel, no un importador adivinando.
        if ($record['latest_reading']['hours'] !== null) {
            $readAtCoherencia = $record['latest_reading']['date'] ?? now()->toDateString();

            $problema = CoherentHorometerReading::problem(
                $machine,
                (int) $record['latest_reading']['hours'],
                (string) $readAtCoherencia,
            );

            if ($problema !== null) {
                $avisos[] = __('mgmt.import_incoherent_reading', [
                    'machine' => $machine->id_code,
                    'hours' => $record['latest_reading']['hours'],
                    'unit' => $machine->meterSuffix(),
                    'date' => $readAtCoherencia,
                    'reason' => __($problema['key'], $problema['params']),
                ]);

                return null;
            }
        }

        $preAttrs = [];
        if ($record['last_service']['hours'] !== null) {
            $preAttrs['last_service_hours'] = $record['last_service']['hours'];
        }
        if ($record['last_service']['date'] !== null) {
            $preAttrs['last_service_date'] = $record['last_service']['date'];
        }
        if ($record['hours_adjustment'] !== null) {
            $preAttrs['hours_adjustment'] = $record['hours_adjustment'];
        }
        if ($preAttrs !== []) {
            $machine->update($preAttrs);
        }

        // Lectura de horómetro para historial (solo si se pudo leer un valor
        // de horas). Se evita duplicar si se reimporta el mismo reporte
        // (misma máquina + misma fecha + fuente "import"): se usa whereDate()
        // en lugar de un firstOrCreate() con match exacto porque el cast
        // "date" del modelo puede persistir con componente de hora según el
        // driver (ej. SQLite en tests), lo que rompería la igualdad exacta.
        // Dispara HorometerReadingObserver, que actualiza current_hours y
        // hace un primer cálculo de remaining_hours.
        // La coherencia ya se validó arriba: acá la fila es aplicable.
        $lecturaAceptada = true;

        if ($record['latest_reading']['hours'] !== null) {
            $readAt = $record['latest_reading']['date'] ?? now()->toDateString();

            $exists = HorometerReading::query()
                ->where('machine_id', $machine->id)
                ->where('source', 'import')
                ->whereDate('read_at', $readAt)
                ->exists();

            if (! $exists) {
                HorometerReading::create([
                    'machine_id' => $machine->id,
                    'read_at' => $readAt,
                    'source' => 'import',
                    'hours' => $record['latest_reading']['hours'],
                    'recorded_by' => $causer?->id,
                    // E6-10: clave + parámetros. El nombre del archivo es un
                    // dato, no texto traducible, y va como parámetro.
                    'note' => $originalFilename
                        ? LocalizedText::of('fleet.imported_reading_from_file_note', ['file' => $originalFilename])
                        : LocalizedText::of('fleet.imported_reading_note'),
                    'gallons' => $record['fuel_added'],
                    'verified' => true,
                ]);
            }
        }

        // Fase 2: el ancla verificada del reporte (regla-horometro.md, sec. 2.1 y
        // 5). El par (horas del reporte, restantes del reporte) es la referencia
        // desde la cual se descuenta, y **no depende de fechas**: sirve igual si
        // después aparece una lectura más alta.
        //
        // Hallazgo E6-13: acá estaba el defecto. Se forzaba
        // `current_hours = <horas del reporte>` "por si el observer no los tocó
        // (ej. lectura no estrictamente mayor a la actual)" — o sea que una fila
        // con una lectura MÁS VIEJA hacía retroceder el horómetro de la máquina,
        // en silencio. Es lo que le pasó a EX027: quedó en 275 h del 17/jun
        // teniendo una lectura de 341 h del 2/jul, y el reporte del 24/07 la
        // pone en 400 h del 22/jul.
        //
        // Ahora `current_hours` y `remaining_hours` los decide el recálculo
        // completo con `allowLowering: false`: la lectura del reporte es
        // evidencia que se agrega, no una orden de bajar.
        $postAttrs = [];

        // El ancla y la lectura son **el mismo dato visto de dos maneras**: si la
        // lectura se rechazó por incoherente, el ancla de esa misma fila tampoco
        // se puede aplicar. Costó verlo en la corrida real: RL016 rechazó su
        // lectura de 26 h (tenía 3564 h de la escala vieja registradas) pero el
        // ancla 475@26 se aplicó igual, y las restantes quedaron en −3063 h, o sea
        // la máquina declarada "pasada de servicio" por un dato que el propio
        // importador había desechado.
        if ($record['remaining_hours'] !== null && $lecturaAceptada) {
            $postAttrs['remaining_anchor_hours'] = $record['remaining_hours'];
            $postAttrs['remaining_anchor_at_hours'] = $record['latest_reading']['hours']
                ?? $machine->current_hours;

            // Sin lectura y sin horas previas no hay ancla que sostenga el
            // número, pero el dato del cliente no se pierde: se guarda tal cual
            // (es el caso de RL017, que el reporte declara con 500 h restantes y
            // ninguna lectura).
            if ($postAttrs['remaining_anchor_at_hours'] === null) {
                $postAttrs['remaining_hours'] = $record['remaining_hours'];
            }
        }

        if ($postAttrs !== []) {
            $machine->refresh();
            $machine->update($postAttrs);
        }

        $machine->refresh();

        $horasAntes = $machine->current_hours;
        $machine->recalculateHoursFromReadings(allowLowering: false);

        // Hallazgo E6-15: el ancla del reporte puede cruzar el umbral de servicio
        // sin que haya un evento de lectura después, y entonces la alerta no se
        // levantaba. Le pasó a EX027 en la corrida real: quedó con 100 h justas
        // —el umbral— y sin alerta, porque cuando nació la lectura de 400 h el
        // ancla todavía era la vieja y daba 179 h.
        ServiceAlertEngine::evaluate($machine);

        // Si el reporte trae una lectura y el recálculo NO la tomó como valor
        // actual, es porque la máquina ya tenía evidencia más alta: se declara,
        // porque significa que el reporte del cliente está desactualizado para
        // esa máquina y alguien tiene que decidir cuál vale.
        if ($lecturaAceptada
            && $record['latest_reading']['hours'] !== null
            && $machine->current_hours !== null
            && (int) $record['latest_reading']['hours'] < (int) $machine->current_hours) {
            $avisos[] = __('mgmt.import_stale_reading', [
                'machine' => $machine->id_code,
                'report_hours' => $record['latest_reading']['hours'],
                'report_date' => $record['latest_reading']['date'] ?? '—',
                'unit' => $machine->meterSuffix(),
                'kept_hours' => $machine->current_hours,
            ]);
        }

        $huboRecalculo = $horasAntes !== $machine->current_hours;

        if ($preAttrs === [] && $postAttrs === [] && ! $huboRecalculo) {
            // La fila coincidió con una máquina existente pero no traía
            // ningún dato legible (ej. "NOT IN SERVICE" sin lecturas, o
            // "No Info Available" en las 3 columnas): no hay nada que
            // actualizar, se reporta como warning en vez de "actualizada".
            return null;
        }

        $machine->refresh();

        return [
            'id_code' => $machine->id_code,
            'current_hours' => $machine->current_hours,
            'remaining_hours' => $machine->remaining_hours,
        ];
    }

    /**
     * @return array{records: array<int, array>, warnings: array<int, string>}
     */
    private function parseRows(string $filePath): array
    {
        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getSheetByName('Sheet1') ?? $spreadsheet->getActiveSheet();

        $records = [];
        $warnings = [];

        $highestRow = $sheet->getHighestRow();
        $pendingDescription = null; // ['id_code' => ..., 'row' => n]
        $seenHeader = false; // filas 1-5 (título/fecha) también vienen "en blanco"

        for ($r = 1; $r <= $highestRow; $r++) {
            $a = $this->cell($sheet, "A{$r}");

            if ($this->isHeaderRow($a)) {
                // Encabezado (el primero, o repetido por salto de página
                // impreso): se ignora sin consumir un "slot" de descripción/dato.
                $seenHeader = true;

                continue;
            }

            if (! $seenHeader) {
                // Aún en el bloque de título (filas 1-5 antes del encabezado
                // "MACHINE DESCRIPTION"): se ignora, no es fin de archivo.
                continue;
            }

            $isBlankRow = $a === null
                && $this->cell($sheet, "E{$r}") === null
                && $this->cell($sheet, "G{$r}") === null
                && $this->cell($sheet, "J{$r}") === null
                && $this->cell($sheet, "M{$r}") === null;

            if ($pendingDescription === null) {
                if ($isBlankRow) {
                    // Fin de los datos (relleno de filas vacías al final del sheet).
                    break;
                }

                $idCode = $this->extractIdCode($a);
                if ($idCode === null) {
                    $warnings[] = __('mgmt.import_warn_no_id', ['row' => $r, 'text' => $a]);

                    continue;
                }

                $pendingDescription = ['id_code' => $idCode, 'row' => $r];

                continue;
            }

            // Fila de datos (segunda del par).
            $rowWarnings = [];
            $idCode = $pendingDescription['id_code'];
            $descRow = $pendingDescription['row'];
            $pendingDescription = null;

            $lastService = $this->parseHoursDate($this->cell($sheet, "E{$r}"));
            $latestReading = $this->parseHoursDate($this->cell($sheet, "G{$r}"));
            $remaining = $this->parseRemaining($this->cell($sheet, "J{$r}"));
            // Los tres traen `hours` y `miles` (lo que haya en cada unidad); la
            // máquina decide cuál vale en projectToMachineUnit().
            $fuel = $this->parseFuel($this->cell($sheet, "M{$r}"));

            if ($lastService['unparseable']) {
                $rowWarnings[] = __('mgmt.import_warn_unreadable_last_service', [
                    'machine' => $idCode, 'row' => $r, 'raw' => $lastService['raw'],
                ]);
            }
            if ($latestReading['unparseable']) {
                $rowWarnings[] = __('mgmt.import_warn_unreadable_latest_reading', [
                    'machine' => $idCode, 'row' => $r, 'raw' => $latestReading['raw'],
                ]);
            }
            if ($remaining['unparseable']) {
                $rowWarnings[] = __('mgmt.import_warn_unreadable_remaining', [
                    'machine' => $idCode, 'row' => $r, 'raw' => $remaining['raw'],
                ]);
            }

            $hoursAdjustment = $this->extractHoursAdjustment($a);

            $records[] = [
                'id_code' => $idCode,
                'row' => $descRow,
                'last_service' => ['hours' => $lastService['hours'], 'miles' => $lastService['miles'], 'date' => $lastService['date'], 'raw' => $lastService['raw']],
                'latest_reading' => ['hours' => $latestReading['hours'], 'miles' => $latestReading['miles'], 'date' => $latestReading['date'], 'raw' => $latestReading['raw']],
                'remaining' => ['hours' => $remaining['hours'], 'miles' => $remaining['miles'], 'raw' => $remaining['raw']],
                'hours_adjustment' => $hoursAdjustment,
                'fuel_added' => $fuel,
                'row_warnings' => $rowWarnings,
            ];
        }

        if ($pendingDescription !== null) {
            $warnings[] = __('mgmt.import_warn_orphan_description', [
                'row' => $pendingDescription['row'],
                'machine' => $pendingDescription['id_code'],
            ]);
        }

        return ['records' => $records, 'warnings' => $warnings];
    }

    private function isHeaderRow(?string $value): bool
    {
        return $value !== null && strcasecmp(trim($value), self::HEADER_TEXT) === 0;
    }

    /** Primer token de la descripción, ej. "EX010 EXCAVATOR CAT..." -> "EX010". */
    private function extractIdCode(?string $description): ?string
    {
        if ($description === null || trim($description) === '') {
            return null;
        }

        $parts = preg_split('/\s+/', trim($description), 2);

        return $parts[0] !== '' ? $parts[0] : null;
    }

    /** Misma regla que FleetSeeder::hoursAdjustment(), aplicada a la nota de la fila de datos. */
    private function extractHoursAdjustment(?string $noteRaw): ?int
    {
        if ($noteRaw === null) {
            return null;
        }
        if (preg_match('/add\s+([\d,]+)\s+to\s+current/i', $noteRaw, $m)) {
            return (int) str_replace(',', '', $m[1]);
        }

        return null;
    }

    /** Unidad de una grafía del reporte: Hrs/Hr -> horas; Mi, Mi., Mls, Ml, Miles -> millas. */
    private function unitOfToken(string $token): string
    {
        return preg_match('/^hrs?$/i', $token) === 1 ? Machine::UNIT_HOURS : Machine::UNIT_MILES;
    }

    /** Alternancia de grafías de unidad (horas y millas). "Miles" va antes que "Mi" para que no se corte. */
    private const UNIT_TOKEN = 'Hrs?|Miles|Mls?|Mi';

    /**
     * Parsea celdas tipo "12055 Hrs 3/28/24", "0079 Hrs 3/12/2026", "007 Hrs"
     * (sin fecha), "3395 Hrs. 6/15/26", "150297 Mi 8/21/26" y las que traen el
     * equivalente en la otra unidad entre paréntesis ("17309 Mi (2730 Hrs)
     * 4/15/26", "5700 Hrs (79637Mi.) 8/14/26"). Celdas vacías, textuales
     * ("No Info Available") o con formato inesperado (ej. números crudos de
     * Excel) se marcan como "unparseable" sin lanzar excepción.
     *
     * Devuelve el valor en cada unidad que la celda traiga (`hours`, `miles`,
     * null si no está) y NO decide cuál usar: eso lo hace la máquina
     * (`projectToMachineUnit()`). Nunca convierte entre unidades.
     *
     * @return array{hours: ?int, miles: ?int, date: ?string, unparseable: bool, raw: string}
     */
    private function parseHoursDate(?string $raw): array
    {
        $empty = ['hours' => null, 'miles' => null, 'date' => null, 'unparseable' => false, 'raw' => (string) $raw];

        if ($raw === null || trim($raw) === '') {
            return $empty;
        }

        $raw = trim($raw);
        $unit = self::UNIT_TOKEN;

        if (! preg_match('/^([\d,]+)\s*('.$unit.')\.?\s*(?:\(\s*([\d,]+)\s*('.$unit.')\.?\s*\)\s*)?(\d{1,2}\/\d{1,2}\/\d{2,4})?$/i', $raw, $m)) {
            return ['hours' => null, 'miles' => null, 'date' => null, 'unparseable' => true, 'raw' => $raw];
        }

        $values = [$this->unitOfToken($m[2]) => (int) str_replace(',', '', $m[1])];

        // Equivalente entre paréntesis: solo si está rotulado con la OTRA unidad.
        // "100 Hrs (200 Hrs)" no tiene un significado: se rechaza.
        if (($m[3] ?? '') !== '') {
            $altUnit = $this->unitOfToken($m[4]);

            if (isset($values[$altUnit])) {
                return ['hours' => null, 'miles' => null, 'date' => null, 'unparseable' => true, 'raw' => $raw];
            }

            $values[$altUnit] = (int) str_replace(',', '', $m[3]);
        }

        $date = isset($m[5]) && $m[5] !== '' ? $this->normalizeDate($m[5]) : null;

        return [
            'hours' => $values[Machine::UNIT_HOURS] ?? null,
            'miles' => $values[Machine::UNIT_MILES] ?? null,
            'date' => $date,
            'unparseable' => false,
            'raw' => $raw,
        ];
    }

    /**
     * Parsea la columna "Remaining Hrs/Mls" (ej. "415 Hrs", "740 Mi", "DUE",
     * "N/A"). Mismo criterio que `parseHoursDate()`: trae el valor en la
     * unidad rotulada y la máquina decide. "DUE" vale 0 en cualquier unidad.
     *
     * @return array{hours: ?int, miles: ?int, unparseable: bool, raw: string}
     */
    private function parseRemaining(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return ['hours' => null, 'miles' => null, 'unparseable' => false, 'raw' => (string) $raw];
        }

        $raw = trim($raw);

        if (strcasecmp($raw, 'DUE') === 0) {
            return ['hours' => 0, 'miles' => 0, 'unparseable' => false, 'raw' => $raw];
        }

        if (! preg_match('/^([\d,]+)\s*('.self::UNIT_TOKEN.')\.?$/i', $raw, $m)) {
            return ['hours' => null, 'miles' => null, 'unparseable' => true, 'raw' => $raw];
        }

        $value = (int) str_replace(',', '', $m[1]);

        return $this->unitOfToken($m[2]) === Machine::UNIT_MILES
            ? ['hours' => null, 'miles' => $value, 'unparseable' => false, 'raw' => $raw]
            : ['hours' => $value, 'miles' => null, 'unparseable' => false, 'raw' => $raw];
    }

    private function parseFuel(?string $raw): ?float
    {
        if ($raw === null || trim($raw) === '' || ! is_numeric(trim($raw))) {
            return null;
        }

        return (float) trim($raw);
    }

    /** Misma regla que FleetSeeder::date(): M/D/YY o M/D/YYYY -> Y-m-d. */
    private function normalizeDate(string $raw): ?string
    {
        if (! preg_match('#^(\d{1,2})/(\d{1,2})/(\d{2,4})$#', trim($raw), $m)) {
            return null;
        }
        [, $mo, $da, $yr] = $m;
        $yr = (int) $yr;
        if ($yr < 100) {
            $yr += 2000;
        }
        if ((int) $mo < 1 || (int) $mo > 12 || (int) $da < 1 || (int) $da > 31) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $yr, (int) $mo, (int) $da);
    }

    /** Devuelve el valor de una celda como string trim, resolviendo RichText. */
    private function cell(Worksheet $sheet, string $coordinate): ?string
    {
        $value = $sheet->getCell($coordinate)->getValue();

        if ($value instanceof RichText) {
            $value = $value->getPlainText();
        }

        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            // Valor numérico crudo (ej. Excel guardó un serial de fecha en una
            // celda donde se esperaba texto "N Hrs fecha"): no es un formato
            // que podamos leer con confianza, se trata como vacío/ilegible
            // más arriba según el contexto (parseHoursDate/parseRemaining).
            return (string) $value;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
