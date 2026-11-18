# Deploy 2026-11-17 — Reportes: "All machines" por defecto + "Last month" sin overflow

Commit `54ff12ce` (pusheado a origin/main). Pedido de la clienta del mismo día: "I have to choose a machine - I want all".

## Pre-deploy
- Base viva == `54ff12ce~1` en los 4 archivos (cmp byte a byte contra `git show HEAD~1:<ruta>`).
- Respaldo de los 4 archivos vivos: `docs/lotes/backup-prod-2026-11-17-reportes/` (no versionado).
- `ReportsScreenDetailTest` 8/8, `PermissionSentinelTest` + `RolePermissionMatrixSentinelTest` 6/6.
- Suite completa: 616/616 OK (1 skipped, 5 deprecaciones PHPUnit). Corrida con PHP 8.3.16 de `C:/laragon` (el 8.2 de `G:` ya no existe); tardó 22 min.

## Subida (FTPS explícito, `~/dp-app`)
```
app/Filament/Pages/Reports.php                       CMP OK
lang/en/reports.php                                  CMP OK
lang/es/reports.php                                  CMP OK
resources/views/filament/pages/reports.blade.php     CMP OK
```
Sin migraciones. Sin script con token (no hizo falta limpiar caches: Blade recompila por mtime y opcache ya sirvió el código nuevo).

## Humo en prod (Chrome DevTools, admin)
- `/admin/reports` → "Detail by machine" abre en **All machines** y el texto de ayuda dice "All machines are shown by default".
- Shortcut **Last month** → 2026-10-01 … 2026-10-31 (antes del fix, un día 29-31 caía en el mes en curso).
- **This year** → detalle de las 3 máquinas sin elegir ninguna: LD009 $3,990.75 · LD013 $255.66 · LD015 $0.00 · total $4,246.41 (+7% = $4,543.66).
- Consola: 0 errores / 0 warnings.

## Rollback
Subir los 4 archivos de `docs/lotes/backup-prod-2026-11-17-reportes/` a sus rutas en `~/dp-app/`.

## Hallazgo abierto (fuera del alcance de este deploy)
- **Producción acepta la credencial por defecto del seeder** para el usuario administrador de pruebas. Cambiarla o desactivar ese usuario. Severidad: crítica (sitio público).
