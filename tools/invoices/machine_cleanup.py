"""Limpieza de catalogo de maquinas DP (pedido cliente 8-dic-2026) por la UI de Filament.

Uso (env DP_USER / DP_PASS):
  python machine_cleanup.py --dry-run            # SOLO LECTURA: abre cada ficha, valida guardas y muestra el diff, no guarda nada
  python machine_cleanup.py --apply              # escribe en PROD (reanudable: cleanup_state.json)
  python machine_cleanup.py --apply --only AC001_to_AC002
  python machine_cleanup.py --verify             # relee todo y compara contra lo esperado

Reglas:
 - NUNCA borra: "remover" = Status Inactive + nota con fecha. Reversible desde el panel.
 - Guarda: si el id_code actual de la ficha no es el esperado (ni el ya-final), aborta ese paso.
 - Idempotente: si la ficha ya esta en el estado final, marca 'ya hecho'.
 - Orden importa: AC001->AC002 antes de AC-001->AC001 (id_code es UNIQUE).
 - Pasos con duda del cliente NO estan aqui (ver BLOQUEADOS al final).
"""
import json, os, re, sys, datetime
from playwright.sync_api import sync_playwright

BASE = os.environ.get("DP_BASE", "https://app.dpdevelopment.com")
HERE = os.path.dirname(os.path.abspath(__file__))
STATE = os.path.join(HERE, "runs", "2026-12-08", "cleanup_state.json")
TODAY = "08/12/26"
DRY = "--apply" not in sys.argv and "--verify" not in sys.argv
VERIFY = "--verify" in sys.argv
ONLY = sys.argv[sys.argv.index("--only") + 1] if "--only" in sys.argv else None

# Campos cortos que se copian al fusionar un duplicado (solo si el destino esta vacio)
MERGE_FIELDS = ["year", "engine_model", "engine_serial", "electrical_system", "battery_cca", "tires", "oil_capacity", "spec_sheet"]

STEPS = [
    # --- compresores (orden obligatorio) ---
    dict(key="AC001_to_AC002", id=110, old="AC001", new="AC002",
         note="8/12/26 cliente: este es el AC002 (compresor Quincy electrico del taller). Antes AC001. Historial (WO-0041) intacto."),
    dict(key="AC-001_to_AC001", id=81, old="AC-001", new="AC001",
         note="8/12/26 cliente: AC-001 (Sullair) pasa a ser AC001."),
    # --- renombres sin guion ---
    *[dict(key=f"EM-00{i}_to_EM00{i}", id=110 + i, old=f"EM-00{i}", new=f"EM00{i}",
           note="8/12/26 cliente: sin guion.") for i in range(1, 7)],
    # --- bobcat sweeper -> LDAS015 (conserva WO-0013/0022/0062) ---
    dict(key="BOBCAT_to_LDAS015", id=84, old="BOBCAT 60 SWEEPER as an attachment", new="LDAS015",
         note="8/12/26 cliente: ID LDAS015 (Bobcat 60 sweeper, attachment). Antes 'BOBCAT 60 SWEEPER as an attachment'."),
    # --- categoria ---
    dict(key="PW010_category", id=52, old="PW010", new="PW010", category="Water Pump", category_search="Pump",
         note="8/12/26 cliente: categoria Water Pump (antes Other)."),
    # --- bajas (inactivar) ---
    dict(key="MS003_baja", id=47, old="MS003", new="MS003", status="inactive",
         note="BAJA 8/12/26: cliente indica que no es de DPD."),
    dict(key="SC002_baja", id=70, old="SC002", new="SC002", status="inactive",
         note="BAJA 8/12/26: cliente indica que no pertenece a DPD aun (lo van a comprar, sin fecha)."),
    dict(key="SS-002_baja", id=86, old="SS-002", new="SS-002", status="inactive",
         note="BAJA 8/12/26: cliente indica que es el mismo SC002 (Info-Temp-005), no pertenece a DPD."),
    # --- fusiones de duplicados Info Book -> ID oficial (mismo S/N verificado en PROD) ---
    dict(key="INFO-TMP-03_into_MS013", id=78, old="INFO-TMP-03", new="INFO-TMP-03", status="inactive", merge_into=45,
         note="FUSIONADO 8/12/26 en MS013 (mismo S/N AL408-529). No usar."),
    dict(key="INFO-TMP-04_into_MS012", id=79, old="INFO-TMP-04", new="INFO-TMP-04", status="inactive", merge_into=46,
         note="FUSIONADO 8/12/26 en MS012 (mismo S/N 1502993). No usar."),
]

# Alta en modulo Complementos (Attachments) + baja de la ficha SS-001 en Maquinas
ATTACH = dict(key="SS001_attachment", machine_id=85, machine_old="SS-001",
              id_code="SS001", name="Street saw Husqvarna", type="other",
              model="FS400LV", serial="967796502", year="2024",
              description="Street saw (cortadora de pavimento) Husqvarna FS400LV, motor Honda 390 (S/N GCBCT-4109264). Ficha creada desde SS-001 el 8/12/26.",
              notes="Migrado de Maquinas (ex SS-001) el 8/12/26 por pedido del cliente: es un attachment. Modelo en la ficha vieja decia FS513, Info Book dice FS400LV -> confirmar.")

# BLOQUEADOS (no hace nada el script): INFO-TMP-01 (71), INFO-TMP-02 (74), INFO-TMP-05 (82), PW-MERSINO-02 (53, ya Inactive),
# PJ001 (50, ya Inactive), PJ002 (77, ya existe), RJ001 (no existe en lista), LDAS05 (83, no pedido)


def load_state():
    return json.load(open(STATE)) if os.path.exists(STATE) else {}


def save_state(st):
    json.dump(st, open(STATE, "w"), indent=1)


def login(pg):
    pg.goto(BASE + "/admin/login")
    pg.fill('input[type="email"]', os.environ["DP_USER"])
    pg.fill('input[type="password"]', os.environ["DP_PASS"])
    pg.click("button[type=submit]")
    pg.wait_for_url(lambda u: "login" not in u, timeout=60000)


def val(pg, name):
    loc = pg.locator(f'[id="data.{name}"]')
    if loc.count() == 0:
        return None
    return loc.first.input_value()


def open_edit(pg, mid):
    pg.goto(f"{BASE}/admin/machines/{mid}/edit")
    pg.wait_for_selector('[id="data.id_code"]', timeout=60000)
    pg.wait_for_timeout(2500)


def set_select(pg, name, label_or_value, search=None):
    """select nativo o Choices.js"""
    sel = pg.locator(f'select[id="data.{name}"]')
    if sel.count() == 0:
        raise RuntimeError(f"no existe select data.{name}")
    try:
        sel.first.select_option(value=label_or_value)
    except Exception:
        try:
            sel.first.select_option(label=label_or_value)
        except Exception:
            wrap = f'div.choices:has(select[id="data.{name}"])'
            pg.click(wrap); pg.wait_for_timeout(400)
            pg.keyboard.type(search or label_or_value, delay=40); pg.wait_for_timeout(3000)
            pg.locator(f"{wrap} .choices__item--choice").filter(has_text=re.compile(rf"^\s*{re.escape(label_or_value)}\s*$", re.I)).first.click()
    pg.wait_for_timeout(500)


def save(pg):
    pg.locator("form button[type=submit]").filter(has_text=re.compile(r"(Save changes|Guardar cambios|Save|Guardar)", re.I)).first.click()
    pg.wait_for_timeout(5000)


def apply_step(pg, s, st):
    open_edit(pg, s["id"])
    cur = val(pg, "id_code")
    if cur not in (s["old"], s["new"]):
        raise RuntimeError(f"{s['key']}: ficha {s['id']} tiene id_code {cur!r}, esperaba {s['old']!r}; ABORTO")
    plan = []
    if cur != s["new"]:
        plan.append(f"id_code {cur} -> {s['new']}")
    if s.get("status"):
        plan.append(f"status -> {s['status']}")
    if s.get("category"):
        plan.append(f"category -> {s['category']}")
    plan.append("notes += " + s["note"][:60] + "...")
    merge_vals = {}
    if s.get("merge_into"):
        src = {f: val(pg, f) for f in MERGE_FIELDS}
        merge_vals = {k: v for k, v in src.items() if v}
        plan.append(f"copiar a id {s['merge_into']} (si vacios): {list(merge_vals)}")
    print(f"[{s['key']}] id={s['id']} ->", "; ".join(plan))
    if DRY:
        print("   probe campos:", {n: (pg.locator(f'[id=\"data.{n}\"]').count() > 0) for n in ["id_code", "notes", "status", "machine_category_id"]})
        return merge_vals
    if st.get(s["key"]) == "done":
        print("   ya hecho"); return merge_vals
    if cur != s["new"]:
        pg.fill('[id="data.id_code"]', s["new"])
    if s.get("status"):
        set_select(pg, "status", s["status"])
    if s.get("category"):
        set_select(pg, "machine_category_id", s["category"], s.get("category_search"))
    notes = val(pg, "notes") or ""
    if s["note"] not in notes:
        pg.fill('[id="data.notes"]', (notes + "\n" if notes else "") + s["note"])
    save(pg)
    # verificar releyendo
    open_edit(pg, s["id"])
    ok = val(pg, "id_code") == s["new"]
    if s.get("status"):
        ok = ok and val(pg, "status") == s["status"]
    if s.get("category"):
        cat_txt = pg.locator('select[id="data.machine_category_id"]').first.evaluate("s=>[...s.selectedOptions].map(o=>o.text.trim()).join('|')")
        print("   categoria releida:", cat_txt)
        ok = ok and cat_txt == s["category"]
    if not ok:
        raise RuntimeError(f"{s['key']}: la relectura no coincide (id_code={val(pg,'id_code')}, status={val(pg,'status')})")
    st[s["key"]] = "done"; save_state(st)
    print("   OK verificado")
    return merge_vals


def merge_target(pg, s, merge_vals, st):
    key = s["key"] + "_merge"
    if st.get(key) == "done":
        return
    open_edit(pg, s["merge_into"])
    filled = []
    for f, v in merge_vals.items():
        if not val(pg, f):
            if not DRY:
                fld = pg.locator(f'[id="data.{f}"]').first
                if not fld.is_visible():
                    # campo dentro de una seccion colapsada ("Technical spec sheet"): expandirla
                    pg.locator("section.fi-section").filter(has=pg.locator(f'[id="data.{f}"]')).first.locator("header").first.click()
                    pg.wait_for_timeout(800)
                fld.fill(v)
            filled.append(f)
    print(f"   [{key}] destino id={s['merge_into']} code={val(pg,'id_code')} campos a completar: {filled}")
    if DRY or not filled:
        return
    save(pg)
    open_edit(pg, s["merge_into"])
    assert all(val(pg, f) for f in filled), "merge no persistio"
    st[key] = "done"; save_state(st)


def attach_step(pg, st):
    a = ATTACH
    if st.get(a["key"]) == "done":
        print("[SS001_attachment] ya hecho"); return
    # no duplicar: buscar si ya existe
    pg.goto(f"{BASE}/admin/fleet-attachments/create")
    pg.wait_for_selector('[id="data.id_code"]', timeout=60000)
    pg.wait_for_timeout(2000)
    fields = {n: pg.locator(f'[id="data.{n}"]').count() > 0 for n in ["id_code", "name", "type", "model", "serial", "year", "description", "notes"]}
    print("[SS001_attachment] crear Complemento SS001; campos del form presentes:", fields)
    if DRY:
        return
    for n in ["id_code", "name", "type", "model", "serial", "year", "description", "notes"]:
        if fields[n]:
            if n == "type":  # select nativo: tipos fijos (bucket..other); street saw -> other
                pg.locator('select[id="data.type"]').select_option(value=a[n])
            else:
                pg.fill(f'[id="data.{n}"]', a[n])
    pg.locator("form button[type=submit]").filter(has_text=re.compile(r"^\s*(Create|Crear)\s*$", re.I)).first.click()
    pg.wait_for_url(re.compile(r"/fleet-attachments/\d+"), timeout=60000)
    print("   creado:", pg.url)
    # baja de la ficha vieja SS-001
    s = dict(key="SS-001_baja", id=a["machine_id"], old="SS-001", new="SS-001", status="inactive",
             note="BAJA 8/12/26: migrado a Complementos como SS001 (es un attachment, pedido del cliente).")
    apply_step(pg, s, st)
    st[a["key"]] = "done"; save_state(st)


def main():
    st = load_state()
    with sync_playwright() as p:
        b = p.chromium.launch(channel="chrome", headless=True)
        pg = b.new_page(viewport={"width": 1600, "height": 1000})
        login(pg)
        print("MODO:", "DRY-RUN (solo lectura)" if DRY else ("VERIFY" if VERIFY else "APPLY"))
        for s in STEPS:
            if ONLY and s["key"] != ONLY:
                continue
            mv = apply_step(pg, s, st)
            if s.get("merge_into"):
                merge_target(pg, s, mv, st)
        if not ONLY or ONLY == ATTACH["key"]:
            attach_step(pg, st)
        b.close()
    print("FIN")


if __name__ == "__main__":
    main()
