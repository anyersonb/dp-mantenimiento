# 2026-12-09 — Respuestas de Darwin (9 preguntas) + PM Service Chart 12/04/2026

Fuentes: correo Darwin 9-dic 13:21 UTC "Revision al cuestionamiento q me enviaste." (adjunto "PM_Service Report as of 12042026.pdf", encabezado Dec. 05, 2026) + WhatsApp 9-dic.
Base PROD comparada: snapshot `tools/invoices/runs/2026-12-08/machines_ids.json` + cambios aplicados por `machine_cleanup.py` el 8-dic. Hay que releer PROD antes de aplicar.

## Cruce PM chart vs PROD
- Los ~95 códigos del PDF existen todos en PROD. SC002 está inactiva (el PDF dice "en proceso de compra", así que está bien).
- PW010 / PW011 / PW012 en PROD = PDF (PW010 Mersino ST6-11801 …4794, PW011 Mersino ST6-11436 …4538, PW012 Pioneer 6"). **El correo dice otra cosa**: PW012 = …4794 y PW010 = Pioneer. Hay que confirmarlo con Darwin.
- SC001 en PDF = COLT 600 PIN …27819 y CR001 = COBRA 230R. En el correo (pregunta 1) dice "COLT 600 tiene que aparecer como CR001", lo que contradice el PDF. Hay que confirmarlo.
- TD007 = Mack Granite VIN 1M2GR2GCXMM021450, el mismo VIN de la factura Nextran "LD007" que estaba retenida, así que se resuelve como TD007.
- Duplicado: `3038E` (id 1, Active, Tractor) y `TR001` (Unclassified, 3038E). En el PDF figura como TR001.

## Cambios propuestos (sin aplicar)
Ver la respuesta en el chat del 9-dic.

## Aplicado en PROD el 9-dic (verificado releyendo)
machine_update_1209.py --apply: marcas Bobcat/Sterling/Mack/Isuzu; PW012 Pioneer MTG030-006 S/N 1114517 + ficha técnica de INFO-TMP-02; SC001 Powerscreen Colt 600; SC002 con datos de INFO-TMP-05; bajas INFO-TMP-01/02/05; PJ002 4J-236 + medidor reemplazado (ajuste 4903); LDAS05/LDAS015; TW004, TW006, TD005-TD008, TT003, MOT02; VAC (VIN en la nota); LD010 WA320-8; GR001 685; 3038E→TR001 (dup id 73 → TR001-DUP inactiva); complemento SS001 a la papelera; SEQ de TD006/TD007 a la nota.
WO-0074 TD007 Nextran #10P220931 $368.80 (7 líneas, 2 fotos).

## Pendiente del cliente
Darwin:
1. PW010/PW012: el correo y el PM chart se contradicen (hoy está como en el chart).
2. Colt 600: ¿SC001 (chart) o CR001 (correo)? CR001 hoy = Cobra 230R.
3. PJ002: fecha y horas del último servicio; ¿le toca servicio ya?
4. Lista de service trucks (TP059 y los que haya).
5. Categoría para MOT02/MOT03 ("MOT Truck") y TF005 ("Maintenance Truck").
Xavier:
6. Factura Kelly 14S015446 receptacle $78.89 con PO LD035: la factura dice CAT 335FL S/N SGJ20466 = EX016. ¿EX016 o LD035?
