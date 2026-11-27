<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permisos de "Subir factura" (app de campo) y "Facturas recibidas" (panel).
 *
 *   - `submit_invoice`: quien puede subir una factura desde /field/invoice.
 *     Roles: administrador, taller, personal_mantenimiento (aun no se sabe el
 *     rol exacto del mecanico; se dejan los tres).
 *   - `receive_invoice_submissions`: quien recibe el aviso (correo + campanita)
 *     de cada factura subida y ve la pantalla "Facturas recibidas". Solo
 *     administrador.
 *
 * En una MIGRACION y no solo en los seeders, mismo motivo que
 * `2026_09_18_090100_add_view_field_report_location_permission.php`: el seeder
 * ya corrio en produccion y no se vuelve a disparar; el deploy es por FTP.
 *
 * Idempotente (`firstOrCreate` + `givePermissionTo`).
 */
return new class extends Migration
{
    /**
     * @return array<string, array<int, string>> permiso => roles
     */
    public static function grants(): array
    {
        return [
            'submit_invoice' => ['administrador', 'taller', 'personal_mantenimiento'],
            'receive_invoice_submissions' => ['administrador'],
        ];
    }

    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::grants() as $permission => $roleNames) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);

                foreach ($roleNames as $roleName) {
                    $role = Role::where('name', $roleName)->first();

                    if (! $role) {
                        $summary = "[invoice permissions migration] el rol '{$roleName}' no existe — "
                            ."no recibio '{$permission}'. Corre RolePermissionBaselineSeeder para reconverger.";

                        Log::warning($summary);

                        if (app()->runningInConsole()) {
                            fwrite(STDOUT, "  {$summary}\n");
                        }

                        continue;
                    }

                    $role->givePermissionTo($permission);
                }
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', array_keys(self::grants()))->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
