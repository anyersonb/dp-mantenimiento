# 2026-11-30 — Reporte de costos en inglés (pedido de Carmen)

## Pedido

Carmen Cortes (Controller/CFO, carmen@dpdevelopment.com), 30-nov:

1. "I want the report in English not Spanish."
2. "What is a Taller and what is EM-002, 003, etc.?"

## Causa

- El Excel/PDF de costos sale en el idioma del **usuario que lo descarga**
  (`App\Http\Middleware\SetLocale` → `users.locale`). El admin con el que se bajó
  el reporte enviado estaba en ES.
- Además había **datos** cargados en español (25/27-nov) que no se traducen con el
  idioma: descripciones de máquinas, nombres de categorías bilingües
  ("Shop / Taller", "Small Equipment / Equipo menor") y el usuario demo
  "Taller / Técnico".

## Cambios en PROD (por UI, sin código; verificados releyendo cada ficha)

| Registro | Antes | Después |
|---|---|---|
| Máquina id 109 | `TALLER` | `SHOP` — "DP shop: general purchases and supplies not tied to one machine (hardware, small-engine oil, tools, consumables)." |
| Máquina id 110 | AC001 descripción ES | "AC001 Shop air compressor (electric)." |
| Máquina id 111 | EM-001 descripción ES | "Stihl TS420 cut-off saw (small equipment, no fleet ID number)" |
| Máquina id 112 | EM-002 descripción ES | "4045 plate compactor (small equipment, no fleet ID number)" |
| Máquina id 113 | EM-003 descripción ES | "Honda generator (small equipment, no fleet ID number)" |
| Máquina id 114 | EM-004 descripción ES | "Wacker 3\" water pump (small equipment, no fleet ID number)" |
| Máquina id 115 | EM-005 descripción ES | "Koshin 3\" trash pump (small equipment, no fleet ID number)" |
| Máquina id 116 | EM-006 descripción ES | "Tsurumi 3\" pump (small equipment, no fleet ID number)" |
| Categoría id 26 | Shop / Taller | Shop |
| Categoría id 27 | Small Equipment / Equipo menor | Small Equipment |
| Usuario id 17 (taller@dp.local, demo) | Taller / Técnico | Shop / Technician |
| Usuario admin@dp.local | locale ES | locale EN |

## Verificación

Excel `/reports/costs.xlsx?from=2026-01-01&to=2026-11-30` descargado con locale EN:
164 filas, **0 textos en español**, códigos AC001, EM-001..006, SHOP presentes.
Totales: repuestos $22,301.70 + tax 7% $1,561.12 = **$23,862.82**.

## Notas / pendientes

- Carmen **no tiene usuario propio**. Las cuentas que podría usar (Darwin, Gerencia,
  admin) están en EN. Si no tiene acceso: crearle usuario rol Management, locale EN.
- Las categorías 26/27 ahora se ven en inglés también con la UI en español. Si se
  quiere traducir: agregar `shop` y `small-equipment` en `lang/es/categories.php` y
  `lang/en/categories.php` (+ deploy).
- Seguridad: admin@dp.local sigue con clave por defecto → rotar.

## Respuesta a Carmen (enviada por Anyerson; ella descarga el reporte)

> Subject: Re: Fleet Maintenance
>
> Hi Carmen,
>
> Thank you for your feedback. The report is now available in English, and you can
> download an updated copy directly from the platform:
>
> 1. Log in to app.dpdevelopment.com
> 2. Go to Reports and select "Maintenance costs"
> 3. Choose the period you need (for example, "This year")
> 4. Click "Download Excel"
>
> If any text still appears in Spanish, you can change the language from the user
> menu in the top right corner by selecting English.
>
> Regarding your questions:
>
> The entry previously labeled "Taller" means "shop" in Spanish. We have renamed it
> to SHOP. It is used to record general shop purchases that are not related to a
> specific machine, such as hardware, oil for small engines, tools and supplies.
>
> The codes EM-001 through EM-006 correspond to small equipment that does not have a
> fleet number. We assigned these codes so their repair costs can be tracked:
>
> EM-001: Stihl TS420 cut-off saw
> EM-002: 4045 plate compactor
> EM-003: Honda generator
> EM-004: Wacker 3" water pump
> EM-005: Koshin 3" trash pump
> EM-006: Tsurumi 3" pump
>
> If Darwin would like to assign official fleet numbers to any of these items, we
> can update them in the system.
>
> Please let me know if you have any other questions.
>
> Best regards,
>
> Anyerson Blanco
