"""Catalogo DP (10-dic-2026): respuestas de Darwin a las 9 preguntas finales.

Uso (env DP_USER / DP_PASS):
  python machine_update_1210.py                 # DRY-RUN: SOLO LECTURA, muestra actual -> nuevo
  python machine_update_1210.py --apply         # escribe en PROD (reanudable: runs/2026-12-10/state.json)
  python machine_update_1210.py --apply --only PJ002_total

Ya estaba aplicado el 9-dic (no se repite): PW010 = Pioneer, SC001 = Colt 600, LDAS05/LDAS015 distintos.
Reusa los helpers de machine_update_1209 (login, apply_step, relectura) y machine_categories_1209.
Papelera = borrado suave (reversible). Solo se manda a la papelera una ficha SIN ordenes de trabajo;
si tiene alguna, queda inactiva y se avisa.
"""
import os, re, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))  # -I no agrega la carpeta del script
import machine_update_1209 as mu
import machine_categories_1209 as mc
from playwright.sync_api import sync_playwright

mu.RUN = os.path.join(mu.HERE, "runs", "2026-12-10")
os.makedirs(mu.RUN, exist_ok=True)
mu.STATE = os.path.join(mu.RUN, "state.json")
mc.STATE = os.path.join(mu.RUN, "categories_state.json")
DRY, ONLY = mu.DRY, mu.ONLY
SRC = "10/12/26 Darwin (respuestas a las 9 preguntas)"

STEPS = [
    # 1. SC002 = el Colt/Titan 1000 PIN ...88915: es ALQUILADO, no es de DP (ya estaba inactiva)
    dict(key="SC002_alquilada", code="SC002", status="inactive",
         note=f"{SRC}: equipo ALQUILADO (Titan/Colt 1000 PIN TRXTS012JDGN88915), no pertenece a DP. No usar."),
    # 2. Bombas Mersino: solo 2
    dict(key="PW011_datos", code="PW011",
         fields={"!make": "Mersino", "!model": "ST6-11436", "!serial": "1T9PH1418PP634538"},
         note=f"{SRC}: Mersino ST6-11436 VIN 1T9PH1418PP634538 (antes figuraba como #010)."),
    dict(key="PW012_datos", code="PW012",
         fields={"!make": "Mersino", "!model": "ST6-11801", "!serial": "1T9PH1414PP634794"},
         note=f"{SRC}: Mersino ST6-11801 VIN 1T9PH1414PP634794. DP tiene solo 2 Mersino: PW011 y PW012."),
    # 7. PJ002: lectura actual 0 h = 5300 h totales (el 9-dic se habia cargado 4903)
    dict(key="PJ002_total", code="PJ002",
         fields={"!hours_adjustment": "5300", "!last_service_date": "2026-06-20"},
         note=f"{SRC}: horometro nuevo en 0 h = 5300 h totales (ajuste 4903 -> 5300). "
              "Ultimo servicio 4901 h del medidor viejo el 6/20/26 (PM chart 12/09/26)."),
    # 8. SS001: NO es complemento; es una maquina (cortadora de concreto de calle)
    dict(key="SS001_reactivar", id=85, code="SS-001", status="active", fields={"!id_code": "SS001"},
         note=f"{SRC}: es maquina (Concrete street cutter), no complemento. Reactivada como SS001. "
              "Modelo FS400LV (Info Book) vs FS513 (ficha vieja) y serial 967796502: SIN confirmar."),
]
for s in STEPS:
    s.setdefault("note", SRC)

# 1, 3 y 6: fuera del sistema (papelera) si no tienen OT
TRASH = [dict(key="INFO-TMP-05_papelera", code="INFO-TMP-05"),
         dict(key="INFO-TMP-01_papelera", code="INFO-TMP-01"),
         dict(key="PJ001_papelera", code="PJ001")]
# 8. categoria propia para la cortadora
mc.NEW_CATS = [dict(name="Concrete Street Cutter", prefix="SS")]
mc.MOVES = [("SS001", "Concrete Street Cutter", "Concrete Street Cutter")]
mc.NOTE = "10/12/26: categoria {old} -> {new} (Darwin: SS001 es cortadora de concreto de calle)."


def work_orders(pg, mid):
    pg.goto(f"{mu.BASE}/admin/machines/{mid}")
    pg.wait_for_timeout(7000)
    return sorted(set(re.findall(r"WO-\d{4}", pg.inner_text("main"))))


def listed(pg, code):
    pg.goto(f"{mu.BASE}/admin/machines?tableSearch={code}")
    pg.wait_for_timeout(5000)
    return pg.locator("td").filter(has_text=re.compile(rf"^\s*{re.escape(code)}\s*$")).count() > 0


def trash(pg, t, st):
    if st.get(t["key"]) == "done":
        print(f"[{t['key']}] ya hecho"); return
    mid = mu.find_id(pg, t["code"])
    wos = work_orders(pg, mid)
    mu.open_edit(pg, mid)
    if mu.val(pg, "id_code") != t["code"]:
        raise RuntimeError(f"{t['key']}: id_code no coincide; ABORTO")
    print(f"[{t['key']}] id={mid} {t['code']} status={mu.val(pg, 'status')!r} OT={wos}")
    if wos:
        print("   tiene OT -> NO se manda a la papelera (queda inactiva con su historial)"); return
    print("   -> papelera")
    if DRY:
        return
    pg.locator("header button, .fi-header button").filter(has_text=re.compile(r"^\s*(Delete|Borrar|Eliminar)\s*$", re.I)).first.click()
    pg.wait_for_timeout(1500)
    modal = pg.locator('div[x-ref="modalContainer"]').filter(has=pg.locator("button")).last
    modal.get_by_role("button", name=re.compile(r"(send to trash|enviar a la papelera)", re.I)).first.click()
    pg.wait_for_timeout(4000)
    mu.find_id.__defaults__[0].pop(t["code"], None)
    if listed(pg, t["code"]):
        raise RuntimeError(f"{t['key']}: sigue en el listado de maquinas")
    st[t["key"]] = "done"; mu.save_state(st)
    print("   OK: ya no aparece en el listado")


def main():
    st = mu.load_state()
    with sync_playwright() as p:
        b = p.chromium.launch(channel="chrome", headless=True)
        try:
            pg = b.new_page(viewport={"width": 1600, "height": 1000})
            mu.login(pg)
            print("MODO:", "DRY-RUN (solo lectura)" if DRY else "APPLY")
            for s in STEPS:
                if ONLY and s["key"] not in ONLY:
                    continue
                try:
                    mu.apply_step(pg, s, st)
                except Exception as e:
                    print(f"   ERROR {s['key']}: {e}")
            for t in TRASH:
                if ONLY and t["key"] not in ONLY:
                    continue
                try:
                    trash(pg, t, st)
                except Exception as e:
                    print(f"   ERROR {t['key']}: {e}")
            if not ONLY or "SS001_categoria" in ONLY:
                cst = mc.load()
                for c in mc.NEW_CATS:
                    mc.create_cat(pg, c, cst)
                for code, label, search in mc.MOVES:
                    try:
                        if DRY and st.get("SS001_reactivar") != "done":
                            print(f"[move_{code}] en seco: SS001 aun se llama SS-001; se mueve a {label!r} con --apply")
                            continue
                        mc.move(pg, code, label, search, cst)
                    except Exception as e:
                        print(f"   ERROR {code}: {e}")
        finally:
            b.close()
    print("FIN")


if __name__ == "__main__":
    main()
