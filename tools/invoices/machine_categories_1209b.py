"""Categorias DP (9-dic-2026, 2da tanda): respuesta de Darwin por WhatsApp 11:15 -> "MOT trucks".
Crea la categoria "MOT Truck" (prefijo MOT) y mueve MOT02 y MOT03. TF005 queda esperando (Darwin lo habia
llamado "Maintenance truck"; su respuesta no lo nombra). Reusa machine_categories_1209 (mismo estado).
Uso: python machine_categories_1209b.py [--apply]
"""
import os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import machine_categories_1209 as mc

mc.NEW_CATS = [dict(name="MOT Truck", prefix="MOT")]
mc.MOVES = [("MOT02", "MOT Truck", "MOT Truck"), ("MOT03", "MOT Truck", "MOT Truck")]
_old = mc.leftovers
def leftovers(pg):
    for name in ("Unclassified", "Other", "MOT Truck"):
        print(f"[resumen] {name!r}: filas={mc.cat_rows(pg, name)}")
mc.leftovers = leftovers

if __name__ == "__main__":
    mc.main()
