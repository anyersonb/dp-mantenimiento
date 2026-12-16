"""PM Service Report CORREGIDO 12/09/26 (Darwin, correo 9-dic 15:32 UTC) vs el del 12/04 ya aplicado.
Cambios:
 - Intercambio de CODIGOS entre las bombas (los datos de cada bomba fisica no cambian, su historial la sigue):
     id 54 (Pioneer MTG030-006 S/N 1114517, Atlantic Yd.)  PW012 -> PW010
     id 52 (Mersino ST6-11801 VIN ...4794, WPB Yd.)        PW010 -> PW012
   id_code es UNIQUE -> paso intermedio PW012-TMP.
 - GEN-001 (id 80, Terex T50P) -> GEN001 (como figura en el chart).
Uso: igual que machine_update_1209.py (dry-run por defecto, --apply). Estado en runs/2026-12-09/state.json.
"""
import os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import machine_update_1209 as mu
from playwright.sync_api import sync_playwright

SRC = "9/12/26 PM chart CORREGIDO 12/09/26 (Darwin)"
STEPS = [
    dict(key="b_PW010_a_tmp", id=52, code="PW010", fields={"!id_code": "PW012-TMP"},
         note=f"{SRC}: esta bomba (Mersino ST6-11801 VIN 1T9PH1414PP634794) pasa a ser PW012. Antes PW010."),
    dict(key="b_PW012_a_PW010", id=54, code="PW012", fields={"!id_code": "PW010"},
         note=f"{SRC}: esta bomba (Pioneer 6in VAC MTG030-006 S/N 1114517) pasa a ser PW010. Antes PW012."),
    dict(key="b_tmp_a_PW012", id=52, code="PW012-TMP", fields={"!id_code": "PW012"},
         note=f"{SRC}: codigo final PW012."),
    dict(key="b_GEN-001_a_GEN001", id=80, code="GEN-001", fields={"!id_code": "GEN001"},
         note=f"{SRC}: ID oficial GEN001 (Terex T50P S/N GSG-22953). Antes GEN-001."),
]


def main():
    st = mu.load_state()
    with sync_playwright() as p:
        b = p.chromium.launch(channel="chrome", headless=True)
        try:
            pg = b.new_page(viewport={"width": 1600, "height": 1000})
            mu.login(pg)
            print("MODO:", "DRY-RUN (solo lectura)" if mu.DRY else "APPLY")
            mu.INSPECT = [52, 54, 80]
            mu.inspect(pg)  # codigo, serial, horas y OT de cada ficha ANTES de tocar
            for s in STEPS:
                if mu.ONLY and s["key"] not in mu.ONLY:
                    continue
                if mu.DRY and s["key"] == "b_tmp_a_PW012":
                    print(f"[{s['key']}] id=52 PW012-TMP -> PW012 (depende del paso 1; en seco no se puede leer)")
                    continue
                try:
                    mu.apply_step(pg, s, st)
                except Exception as e:
                    print(f"   ERROR {s['key']}: {e}")
                    if not mu.DRY:
                        print("   ALTO: no sigo para no dejar los codigos a medias"); break
        finally:
            b.close()
    print("FIN")


if __name__ == "__main__":
    main()
