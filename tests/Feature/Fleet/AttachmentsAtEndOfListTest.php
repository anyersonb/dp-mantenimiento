<?php

namespace Tests\Feature\Fleet;

use App\Exports\FleetExport;
use App\Filament\Resources\MachineCategoryResource\Pages\CreateMachineCategory;
use App\Filament\Resources\MachineCategoryResource\Pages\EditMachineCategory;
use App\Models\Machine;
use App\Models\MachineCategory;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Pedido de Darwin: los accesorios (categorías con `is_attachment`) van al
 * final de las listas de máquinas, ordenados por id_code dentro de cada grupo.
 */
class AttachmentsAtEndOfListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function machine(string $idCode, ?MachineCategory $category): Machine
    {
        return Machine::create([
            'id_code' => $idCode,
            'description' => $idCode.' TEST',
            'machine_category_id' => $category?->id,
            'status' => 'active',
            'hourmeter_status' => 'ok',
            'current_hours' => 100,
            'last_service_hours' => 0,
        ]);
    }

    private function admin(): User
    {
        $user = User::create([
            'name' => 'Admin QA',
            'email' => 'admin-acc-'.uniqid().'@dp.local',
            'password' => bcrypt('password'),
        ]);
        $user->assignRole('administrador');

        return $user;
    }

    /** @return array{0: MachineCategory, 1: MachineCategory} */
    private function categories(): array
    {
        $machineCat = MachineCategory::create(['name' => 'Excavator', 'slug' => 'excavator']);
        $attachCat = MachineCategory::create(['name' => 'Attachment', 'slug' => 'attachment', 'is_attachment' => true]);

        return [$machineCat, $attachCat];
    }

    public function test_accesorios_van_al_final_y_orden_por_id_code_dentro_de_cada_grupo(): void
    {
        [$machineCat, $attachCat] = $this->categories();

        $this->machine('LDAS05', $attachCat);
        $this->machine('EX010', $machineCat);
        $this->machine('LDAS015', $attachCat);
        $this->machine('LD032', $machineCat);
        $this->machine('ZZ-SIN-CAT', null);

        $orden = Machine::query()->orderForDisplay()->pluck('id_code')->all();

        $this->assertSame(['EX010', 'LD032', 'ZZ-SIN-CAT', 'LDAS015', 'LDAS05'], $orden);
    }

    public function test_categoria_null_cuenta_como_maquina_normal_y_no_rompe(): void
    {
        [, $attachCat] = $this->categories();

        $this->machine('B-NULL', null);
        $this->machine('A-ACC', $attachCat);

        $this->assertSame(['B-NULL', 'A-ACC'], Machine::query()->orderForDisplay()->pluck('id_code')->all());
    }

    public function test_categoria_en_papelera_no_reubica_sus_maquinas(): void
    {
        [, $attachCat] = $this->categories();
        $this->machine('A-ACC', $attachCat);
        $this->machine('B-MAQ', null);

        $attachCat->delete(); // soft delete

        $this->assertSame(['B-MAQ', 'A-ACC'], Machine::query()->orderForDisplay()->pluck('id_code')->all());
    }

    public function test_la_exportacion_de_flota_respeta_el_orden(): void
    {
        [$machineCat, $attachCat] = $this->categories();
        $this->machine('A-ACC', $attachCat);
        $this->machine('Z-MAQ', $machineCat);

        $ids = (new FleetExport(false))->collection()->pluck('id_code')->all();

        $this->assertSame(['Z-MAQ', 'A-ACC'], $ids);
    }

    public function test_el_toggle_persiste_al_crear_y_al_editar(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(CreateMachineCategory::class)
            ->fillForm(['name' => 'Implemento X', 'is_attachment' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('machine_categories', ['slug' => 'implemento-x', 'is_attachment' => true]);

        $cat = MachineCategory::where('slug', 'implemento-x')->firstOrFail();

        Livewire::test(EditMachineCategory::class, ['record' => $cat->getKey()])
            ->fillForm(['is_attachment' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('machine_categories', ['id' => $cat->id, 'is_attachment' => false]);
    }

    public function test_por_defecto_una_categoria_no_es_accesorio(): void
    {
        $cat = MachineCategory::create(['name' => 'Dozer', 'slug' => 'dozer']);

        $this->assertDatabaseHas('machine_categories', ['id' => $cat->id, 'is_attachment' => false]);
    }

    public function test_nombre_es_de_la_categoria_attachment(): void
    {
        app()->setLocale('es');
        $this->assertSame('Accesorio', (new MachineCategory(['name' => 'Attachment']))->display_name);
        $this->assertSame('Camión de servicio', (new MachineCategory(['name' => 'Service Truck']))->display_name);
    }
}
