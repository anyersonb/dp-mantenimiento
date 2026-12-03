# 2026-12-02 — PM report 25-nov (v2), facturas de Xavier y consultas pendientes

Fuente: Gmail anyersonblancoj (IMAP, solo lectura), correos de Darwin y Xavier del
28-nov al 2-dic, y la bandeja "Facturas recibidas" de la app.

## 1. PM Service Report "as of 11/25/2026" (versión actualizada)

- Darwin lo reenvió el 2-dic junto con el Repair LOG del 23 al 25-nov. Tiene el mismo
  encabezado que el importado el 24-nov, pero con lecturas nuevas.
- Se pasó por el parser de `pm:import-text` y se corrigieron dos filas a mano:
  - **EX021**: el parser toma "974 hrs 12/05/24" como último servicio (mismo error que
    el 24-nov). Lo correcto: último servicio 1485 h el 5/02/26, lectura 1945 h el
    11/24/26, faltan 40 h.
  - **LD022**: dice "DUE", que el importador interpreta como 0 h restantes.
- Descartados por el parser: RL010 y EX002 (fuera de servicio), TW004 (estimación entre
  paréntesis), TD007 (fecha 8/21/22 con error).
- Importado a PROD el 2-dic (~02:39 UTC) con el botón "Import PM Service Report".
- Verificado comparando el Excel de flota antes y después: **cambiaron 26 máquinas y
  todas coinciden con el PDF**, incluidas las millas de MOT03 (146,139 mi, faltan 541).
- **CR001** quedó en 1611 h. El motor nuevo (11/11/26, 004 h) está solo como nota en el
  PDF, así que **falta "Reemplazar medidor"**, igual que se hizo con EX013.

## 2. Facturas cargadas (PROD, verificadas releyendo costo, líneas y adjuntos)

| OT | Máquina | Documento | Costo sin tax |
|---|---|---|---|
| WO-0061 | TD007 | FleetPride #139682755 menos la nota de crédito #139721083 (tapas de cubo devueltas): solo queda el aceite de cubo | $27.54 |
| WO-0062 | BOBCAT 60 SWEEPER as an attachment | Bobcat of Broward #P01245 (2-dic): rodamientos, cerdas, cepillos, pernos y tuercas | $1,411.82 |
| WO-0063 | TD007 | Total Truck Parts #07P100633: 2 tapas de cubo 300-4009 | $38.74 |
| WO-0064 | TF006 | Ritz Safety #7508379 | $29.99 |

Total **$1,508.09**. Total de OT cargadas: 61.

- Bobcat P01245 **no es un duplicado**: las anteriores son P00341 (06-oct) y P00761
  (29-oct). Es una compra nueva que repite las cerdas.
- El asunto "Invoice TP007" del correo de Xavier es un error de tipeo: se refiere a TD007.
- Ya estaban cargadas y no se duplicaron: RL005 Linder (WO-0055) y FleetPride
  139652265 / 139670072 de TP059 (WO-0058 y WO-0059).
- En la bandeja "Facturas recibidas", las dos de FleetPride para TP059 ($175.49 y
  $93.39) quedaron **Discarded** como duplicadas.

## 3. Arreglo: el Excel de flota escribía el 0 como celda vacía

- `FleetExport` no tenía `WithStrictNullComparison`, así que Laravel Excel escribía un 0
  como celda vacía. LD022 (DUE) se veía igual que una máquina sin dato.
- Commit `af74ccaa` con el test `test_zero_remaining_hours_is_written_as_zero_not_blank`.
  Desplegado por FTPS (e4b4dc30 → af74ccaa, hash verificado, respaldo en
  `C:/laragon/www/_rollbacks/dp-fleetexport-20261202`). El Excel de PROD ya muestra LD022 = 0.

## 4. Contexto con Carmen

Carmen comentó el 1-dic que la app todavía no da "resultados automáticos". Darwin le
respondió el 2-dic: la etapa actual es de carga de datos, y los reportes del taller
siguen haciéndose a mano mientras tanto. También le pidió a Anyerson acelerar el trabajo
("pongámonos las pilas").

## 5. Consultas pendientes para Xavier (texto enviado por Anyerson)

> Hola Xavier, gracias por las facturas que enviaste. Ya cargamos las de TD007, TF006 y la del Bobcat 60. Nos faltan dos montos para terminar. De Broward Bolt (orden #174840, para el BT001: 4 tornillos M12 x 1.25 x 65 grado 10.9 y 4 tuercas) solo tenemos la orden escrita a mano, sin precios, así que te pedimos la factura final o, si no hay, cuánto se pagó con impuestos incluidos. De Ritz Safety para la TP059 (las etiquetas de bloqueo "Do Not Operate"), lo que nos llegó es la lista de empaque, que no trae precio, así que necesitamos la factura #7508441. También queremos confirmar el cambio de motor del CR001 (Cobra 230R): según el reporte se instaló el 11/11/26 con 4 horas. Si nos confirmas que el horómetro arrancó de cero, lo registramos así en el sistema. Muchas gracias.

Mientras no respondan:
- **BT001**: Broward Bolt #174840 sin precio, sin cargar.
- **TP059**: Ritz #7508441 sigue "Pending" en la bandeja (lista de empaque sin monto).
- **CR001**: falta "Reemplazar medidor" por el motor nuevo.

## Gotchas de esta corrida

- El modal "Discard" de "Facturas recibidas" tiene el pie `[Submit, Cancel]` y el
  campo Reason es obligatorio. Elegir el botón por texto, nunca por posición.
- `loader.py` a veces falla al elegir la máquina en el select de Choices (se queda en
  "Searching..."). Basta con volver a correrlo: retoma desde `loaded.json` sin duplicar.
- Los scripts de Python que imprimen avisos de la app revientan en la consola de Windows
  (cp1252) por los emojis: usar `PYTHONIOENCODING=utf-8`.
- Los datos y las imágenes de esta corrida están en `tools/invoices/runs/2026-12-02/`
  (ignorado en git porque contiene facturas del cliente) y en
  `~/dp-invoices/2026-12-02/`.
