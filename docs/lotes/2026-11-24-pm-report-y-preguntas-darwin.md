# 2026-11-24 — Cambios de IDs, PM Service Report 25-nov y preguntas a Darwin

## Qué se hizo en PROD (verificado releyendo fichas y exportando flota)

**Cambios de IDs** (correo de Darwin "Updated Machinery list as of 11/15/26"):

| Antes | Ahora | Nota |
|---|---|---|
| PW-PIONEER (id 54) | PW013 | |
| MS-TEMP-02 (id 46) | MS012 | modelo MLT3060 + S/N |
| MS-TEMP-01 (id 45) | MS013 | modelo AL4000 + S/N |
| MS010 (id 48) | MS010 | modelo MLT3060M → MLT3060K, serial 1109482 S/N |
| PW-MERSINO-01 (id 52) | PW010 | modelo ST6-11801, VIN |
| PW011 (id 75) | PW011 | recibe VIN 1T9PH1418PP634538 (fusión con PW-MERSINO-02); conserva WO-0004 |
| PW-MERSINO-02 (id 53) | — | inactiva, needs_review, "DUPLICADO de PW011" (no borrada) |
| PW012 (id 76) | — | needs_review: parece la ficha Info Book de PW010 |

**Horas del PM Service Report al 25-nov** (botón "Import PM Service Report", xlsx generado con
`pdftotext -table` + `parse()`/`buildXlsx()` del comando `pm:import-text`):

- 37 máquinas cambiaron; 68 de 72 filas en horas coinciden con el PDF.
- EX021 corregida a mano antes de subir: el parser tomó "974 hrs 12/05/24" de la columna ubicación como último servicio.
- No entraron: EX013 (horómetro nuevo "Add 5894", sigue 5894 h / 148 h restantes), EX028 y EX029 (no existen), PJ001 (horómetro roto), camiones en millas (no soportado), RL010 y EX002 (not in service), TD007 (fecha inválida), TW004 (estimado entre paréntesis).
- Evidencia: `tools/invoices/runs/2026-11-24/pm-report/` (antes.xlsx, despues.xlsx, xlsx importado).

**Alertas:** se resolvieron (no borraron) 16 alertas obsoletas o creadas con valores intermedios de la importación.
Quedan abiertas: LD033 (32 h), LD022 (62 h), EX021 (69 h), LD030 (91 h).

## Bug encontrado en el motor de alertas

- `ServiceAlertEngine::evaluate` crea alerta durante la importación con valores transitorios (lectura nueva antes que el ancla nueva): VAC002 −288 h, LD035 2 h, EX012 18 h.
- Las alertas no se cierran solas cuando las horas restantes vuelven a superar 100.
- No hay aviso de "vencido". Hay que arreglarlo antes de mandar alertas por correo a Darwin.

## Correo enviado / a enviar a Darwin

**Asunto:** Cambios de IDs y horas cargadas + confirmaciones pendientes

Hola Darwin:

Ya hice los cambios de IDs de tu lista (PW010, PW011, PW013, MS010, MS012 y MS013) y cargué las horas del PM Service Report del 25 de noviembre.

Las máquinas que hoy están cerca del mantenimiento son estas:
- LD033: le faltan 32 h
- LD022: le faltan 62 h
- EX021: le faltan 69 h
- LD030: le faltan 91 h

Para dejar todo al día necesito que me confirmes lo siguiente:

**Horómetros**
1. En EX013 veo que le cambiaron el horómetro ("Add 5894", servicio a 157 h el 11/08). ¿Se instaló uno nuevo y ese servicio está correcto?
2. ¿Cuándo arreglan el horómetro de PJ001?
3. El sistema hoy solo controla horas, así que los camiones que se miden en millas (TW, TV, TT, TD005, VAC001, MOT) no se pueden cargar. ¿Necesitas que también controle por millas?

**Máquinas**
4. Tu reporte trae EX028, EX029, TW007, TV004, TT004, TF005, VAC001 y MOT03, que no están en el sistema. ¿Las creo con los datos de tu reporte?
5. Para no duplicar máquinas: ¿MOT02 es MOT002? ¿VAC001 es VAC-001? ¿TV004 es la que tengo registrada como INFO-TMP-06?
6. Tengo facturas para TP059, TP042, PW007 y TW009, que no aparecen en tu lista. ¿Qué equipos son?
7. PW012 parece ser la misma máquina que PW010. ¿La puedo dar de baja?

**Facturas pendientes**
8. Los equipos chicos de ERSI (bombas Wacker, Koshin y Tsurumi, compactador, sierra TS420, generador Honda y trash pump de 6"), ¿tienen código de flota o los creo?
9. Las compras de taller (Northern Tool, Grainger, compresor de aire), ¿las cargo a una máquina "SHOP" o las dejo fuera del sistema?
10. El Kenworth 2018351R, ¿es de TT004 o de TD009?
11. Me faltan estos documentos:
    - La factura original S05028558-1 de RL005.
    - La página 2 de la factura de Grainger, y saber para qué equipo fue.
    - La factura final de las órdenes de Powerscreen de julio, porque el flete vino sin precio.
12. Las facturas de AutoNation (Escalade) y Premier (pintura), ¿van al sistema o no?
13. BT002 y PJ002 tienen cada uno un Service Kit 3664622. ¿Fueron dos kits o uno solo?

**Alertas por correo**
14. Para las alertas te propongo un correo diario a las 7:00 a Darwin@dpdevelopment.com con dos listas:
    - Las máquinas a las que les faltan 100 horas o menos para el mantenimiento.
    - Las que ya se pasaron.

    Además, te llegaría un aviso aparte el día en que una máquina se vence. ¿Te sirve así o prefieres otro umbral u otro horario?

Con tus respuestas termino de cargar todo.

Saludos,
Anyerson

## Pendientes de nuestro lado

- Al responder Darwin: crear las máquinas confirmadas, cargar las 13 facturas que esperan por ellas ($2,479.06) y los 36 documentos pendientes; corregir EX013; dar de baja PW012.
- Con OK de Anyerson: correos de alertas a Darwin (arreglar antes el motor de alertas) + deploy. Sin acceso al servidor desde esta PC.
- Deploy del fix de reporte de costos `54ff12ce`.
- Seguridad: rotar `admin@dp.local` (sigue con "password") y revocar el app password de Gmail.
- Commitear `tools/` (scripts de carga de facturas, sin commitear).
