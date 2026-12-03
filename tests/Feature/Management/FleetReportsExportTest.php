<?php

namespace Tests\Feature\Management;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Exportación del reporte de estado de flota, visible solo con permiso
 * "view_reports" (gerencia, responsable_mantenimiento, administrador).
 */
class FleetReportsExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_gerencia_can_download_the_pdf_fleet_report(): void
    {
        $gerencia = User::where('email', 'gerencia@dp.local')->firstOrFail();

        $response = $this->actingAs($gerencia)->get('/reports/fleet.pdf');

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
    }

    public function test_gerencia_can_download_the_excel_fleet_report(): void
    {
        $gerencia = User::where('email', 'gerencia@dp.local')->firstOrFail();

        $response = $this->actingAs($gerencia)->get('/reports/fleet.xlsx');

        $response->assertOk();
    }

    public function test_a_user_without_view_reports_permission_is_forbidden(): void
    {
        // foreman: solo campo, sin view_reports.
        $foreman = User::where('email', 'foreman@dp.local')->firstOrFail();

        $this->actingAs($foreman)->get('/reports/fleet.pdf')->assertForbidden();
        $this->actingAs($foreman)->get('/reports/fleet.xlsx')->assertForbidden();
    }

    /**
     * Un "DUE" del PM report deja la máquina en 0 h restantes. Sin
     * WithStrictNullComparison, Laravel Excel escribe el 0 como celda vacía y
     * la máquina vencida se ve igual que una "sin dato" (LD022, 2-dic-2026).
     */
    public function test_zero_remaining_hours_is_written_as_zero_not_blank(): void
    {
        $location = \App\Models\Location::create(['name' => 'Yard', 'slug' => 'yard-'.uniqid()]);
        \App\Models\Machine::create([
            'id_code' => 'LD022',
            'status' => 'active',
            'hourmeter_status' => 'ok',
            'current_location_id' => $location->id,
            'current_hours' => 9080,
            'service_interval_hours' => 500,
            'remaining_hours' => 0,
        ]);

        $binary = \Maatwebsite\Excel\Facades\Excel::raw(new \App\Exports\FleetExport(false), \Maatwebsite\Excel\Excel::XLSX);
        $path = tempnam(sys_get_temp_dir(), 'fleet').'.xlsx';
        file_put_contents($path, $binary);
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
        @unlink($path);

        $this->assertSame('LD022', $sheet->getCell('A2')->getValue());
        $this->assertSame(0, $sheet->getCell('G2')->getValue());
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/reports/fleet.pdf')->assertRedirect('/field/login');
    }
}
