# Carga de facturas a DP Fleet (herramientas internas)

Scripts usados para pasar las facturas que llegan por correo a órdenes de trabajo en producción, por la UI del panel (Playwright, sin tocar la BD).

- `fetch_darwin_invoices.py --sender X --since DD-Mon-YYYY --out DIR`: baja adjuntos por IMAP (solo lectura). Credenciales en `~/.webtilia-credentials/gmail-imap.env`.
- `build.py`: arma `data.json` (una OT por documento) con chequeo de sumas.
- `loader.py data.json [--only KEY] [--probe]`: crea la OT, sus repuestos y adjuntos. Guarda progreso en `loaded.json` (reanuda sin duplicar). Env: `DP_USER`, `DP_PASS`.
- `verify.py [KEY...]`: relee cada OT (costo, líneas, adjuntos) → `verify_out.json`.

Python: `C:/laragon/bin/python/python-3.13/python.exe -I`. Las corridas (`runs/`) y las capturas no se versionan: contienen facturas del cliente.

Desde el 27-nov-2026 los mecánicos pueden subir las facturas directo desde la app de campo ("Subir factura"), así que estos scripts quedan para cargas masivas.
