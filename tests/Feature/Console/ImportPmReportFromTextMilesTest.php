<?php

namespace Tests\Feature\Console;

use App\Models\Machine;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Millas de punta a punta por `pm:import-text --apply` (PDF → texto → xlsx →
 * PmServiceReportImporter). El parser ya no descarta millas; quien decide es
 * el importador según `machines.meter_unit`. Esto cierra el camino feliz que
 * faltaba: una máquina de MILLAS recibe su lectura, y una de HORAS con la
 * misma fila en millas queda intacta y con aviso.
 *
 * Se verifica en base de datos (regla N1 del proyecto), no por la salida.
 */
class ImportPmReportFromTextMilesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_millas_de_punta_a_punta_la_maquina_en_millas_recibe_su_lectura(): void
    {
        $tf005 = Machine::create([
            'id_code' => 'TF005',
            'status' => 'active',
            'meter_unit' => Machine::UNIT_MILES,
            'service_interval_hours' => 5000,
            'alert_threshold' => 1000,
            'current_hours' => 149000,
            'last_service_hours' => 146037,
        ]);

        // VAC001 viene en millas en el informe, pero esta máquina está en
        // horas: la fila se rechaza entera y no se toca nada.
        $vac = Machine::create([
            'id_code' => 'VAC001',
            'status' => 'active',
            'current_hours' => 900,
            'last_service_hours' => 500,
            'remaining_hours' => 100,
        ]);

        $this->artisan('pm:import-text', [
            'file' => __DIR__.'/../../fixtures/pm_report_defecto_b_millas.txt',
            '--apply' => true,
        ])->assertExitCode(0);

        $tf005->refresh();
        $this->assertSame(150297, (int) $tf005->current_hours, 'TF005 (millas) toma la lectura del informe');
        $this->assertSame(146037, (int) $tf005->last_service_hours);
        $this->assertDatabaseHas('horometer_readings', ['machine_id' => $tf005->id, 'hours' => 150297]);

        $vac->refresh();
        $this->assertSame(900, (int) $vac->current_hours, 'VAC001 (horas) no debe recibir millas');
        $this->assertSame(500, (int) $vac->last_service_hours);
        $this->assertDatabaseMissing('horometer_readings', ['machine_id' => $vac->id]);
    }
}
