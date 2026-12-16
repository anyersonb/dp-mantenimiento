"""Actualizacion de catalogo DP con respuestas de Darwin (correo 9-dic-2026) + PM Service Chart 12/04/2026.

Uso (env DP_USER / DP_PASS):
  python machine_update_1209.py                 # DRY-RUN: SOLO LECTURA. Muestra diff actual -> nuevo de cada ficha
  python machine_update_1209.py --apply         # escribe en PROD (reanudable: runs/2026-12-09/state.json)
  python machine_update_1209.py --apply --only PJ002_meter

Reglas (igual que machine_cleanup.py del 8-dic):
 - Maquinas: NUNCA borra; "baja" = Status Inactive + nota con fecha.
 - Guarda: si el id_code de la ficha no es el esperado, aborta ese paso.
 - Campos "!campo" se sobrescriben; el resto solo se completa si esta vacio.
 - Cada paso se verifica releyendo la ficha despues de guardar.
 - NO incluye (esperan confirmacion de Darwin): PW010<->PW012, Colt 600 como CR001.
"""
import json, os, re, sys
from playwright.sync_api import sync_playwright

BASE = os.environ.get("DP_BASE", "https://app.dpdevelopment.com")
HERE = os.path.dirname(os.path.abspath(__file__))
RUN = os.path.join(HERE, "runs", "2026-12-09")
os.makedirs(RUN, exist_ok=True)
STATE = os.path.join(RUN, "state.json")
APPLY = "--apply" in sys.argv
DRY = not APPLY
ONLY = sys.argv[sys.argv.index("--only") + 1].split(",") if "--only" in sys.argv else None  # lista separada por comas
SRC = "9/12/26 Darwin (correo + PM chart 12/04/26)"
MERGE_FIELDS = ["model", "serial", "year", "engine_model", "engine_serial", "electrical_system", "battery_cca", "tires", "oil_capacity", "spec_sheet"]

STEPS = [
    # 1. Pioneer: PW012 recibe datos; INFO-TMP-02 (misma bomba, Info Book) se fusiona y queda inactiva
    dict(key="PW012_datos", id=54, code="PW012",
         fields={"model": "MTG030-006", "serial": "1114517"},
         note=f"{SRC}: Pioneer 6in VAC assistance pump Mod MTG030-006 S/N 1114517 (motor JD 4024). Ficha tecnica fusionada desde INFO-TMP-02."),
    dict(key="INFO-TMP-02_baja", id=74, code="INFO-TMP-02", status="inactive", merge_into=54,
         note=f"FUSIONADO {SRC} en PW012 (Pioneer S/N 1114517). No usar."),
    # 2. SC001 = Powerscreen Colt 600
    dict(key="SC001_datos", id=69, code="SC001",
         fields={"!make": "Powerscreen", "!model": "Colt 600", "!serial": "PIDTS036HHRN27819"},
         note=f"{SRC}: Powerscreen Colt 600 PIN PIDTS036HHRN27819 (antes figuraba Titan 600)."),
    # 3. INFO-TMP-05 = Colt 1000 = SC002 (en proceso de compra, ya inactiva)
    dict(key="INFO-TMP-05_baja", id=82, code="INFO-TMP-05", status="inactive", merge_into=70,
         note=f"FUSIONADO {SRC} en SC002 (Colt 1000 PIN TRXTS012JDGN88915, en proceso de compra). No usar."),
    # 4. INFO-TMP-01 = solo portada del Info Book
    dict(key="INFO-TMP-01_baja", id=71, code="INFO-TMP-01", status="inactive",
         note=f"BAJA {SRC}: era solo la portada del Info Book, sin maquina."),
    # 6. PJ002 datos (el horometro va aparte: PJ002_meter)
    dict(key="PJ002_datos", id=77, code="PJ002",
         fields={"!model": "4J-236", "!serial": "4J236"},
         note=f"{SRC}: Thompson Jet Pump 4J-236 S/N 4J236 (reemplaza a PJ001). Horometro nuevo: sumar 4903 h. Ultimo servicio 10/09/26 ~4901 h (confirmar)."),
    # 7. Accesorios de barrido
    dict(key="LDAS05_datos", id=83, code="LDAS05",
         fields={"!make": "John Deere", "!model": "BR72C", "serial": "1T0BR72CEN0000496"},
         note=f"{SRC}: attachment tipo Broom, John Deere BR72C PIN 1T0BR72CEN0000496."),
    dict(key="LDAS015_datos", id=84, code="LDAS015",
         fields={"!make": "Bobcat", "!model": "60 Sweeper", "serial": "714429929", "year": "2014"},
         note=f"{SRC}: attachment Bobcat 60 Sweeper 2014 S/N 714429929."),
    # 9. Vehiculos / equipos con datos del PM chart
    dict(key="TW004_datos", code="TW004", fields={"!make": "International", "model": "MA025", "year": "2006", "serial": "1HTMMAAL16H175231"}),
    dict(key="TW006_datos", code="TW006", fields={"!make": "Sterling", "!model": "A9500 Series", "year": "2005", "serial": "2FWBA2DE45AV35349"}),
    dict(key="TD005_datos", code="TD005", fields={"!make": "Chevrolet", "!model": "Silverado 5500HD / International GM515", "year": "2024", "serial": "1HTKHPVK6RH359097"}),
    dict(key="TD006_datos", code="TD006", fields={"!make": "Mack", "!model": "Pinnacle PI64", "year": "2021", "serial": "1M2PN4G6MM008752"}),
    dict(key="TD007_datos", code="TD007", fields={"!make": "Mack", "!model": "Granite GR64B", "year": "2021", "serial": "1M2GR2GCXMM021450"}),
    dict(key="TD008_datos", code="TD008", fields={"!make": "Mack", "model": "Granite GR64B", "year": "2020", "serial": "1M2GR2GC3LM019358"}),
    dict(key="TT003_datos", code="TT003", fields={"!make": "Freightliner", "!model": "Cascadia P3", "year": "2013", "serial": "3AKJGEBG5DSFH1829"}),
    dict(key="MOT02_datos", code="MOT02", fields={"!make": "Isuzu", "model": "E450", "year": "2023", "serial": "54DCDW1D3RS214872"}),
    # VAC: el serial de la ficha es el del equipo Vactor; el VIN del chasis va en la nota
    dict(key="VAC001_datos", code="VAC001", fields={"year": "2018"},
         note=f"{SRC}: chasis 2018 Peterbilt 567 VIN 1NPCL70X2JD476828 (serial de la ficha = equipo Vactor)."),
    dict(key="VAC002_datos", code="VAC002", fields={"year": "2025"},
         note=f"{SRC}: chasis 2025 Freightliner 114SD Plus VIN 3ALHG3FE4SDVY2380 (serial de la ficha = equipo Vactor)."),
    dict(key="LD010_datos", code="LD010", fields={"!model": "WA320-8", "serial": "036656"}),
    dict(key="GR001_datos", code="GR001", fields={"!model": "685", "serial": "685-131"},
         note=f"{SRC}: modelo 685 S/N 685-131. El modelo decia antes '685 Serial No: 45243695'."),
    # 8. Tractor duplicado (mismo PIN 1LV3038EJSS150528, ninguno con OT): queda la ficha activa id 1 como TR001
    dict(key="TR001_dup_baja", id=73, code="TR001", status="inactive", fields={"!id_code": "TR001-DUP"},
         note=f"DUPLICADO {SRC}: mismo PIN que la ficha id 1 (ex 3038E), que pasa a ser TR001. No usar."),
    dict(key="3038E_to_TR001", id=1, code="3038E", fields={"!id_code": "TR001", "model": "3038E"},
         note=f"{SRC}: ID oficial TR001 (John Deere 3038E tractor agricola PIN 1LV3038EJSS150528). Antes '3038E'."),
]
# Correccion: al limpiar el modelo de TD006/TD007 se perdio el SEQ de Mack del campo -> a la nota
STEPS += [
    dict(key="TD006_seq", code="TD006", note="9/12/26: SEQ Mack G201216042 (estaba en el campo modelo: 'Pinacle PI64 SEQ: G201216042')."),
    dict(key="TD007_seq", code="TD007", note="9/12/26: SEQ Mack G200121051 (estaba en el campo modelo: 'Granite GR64B SEQ: G200121051')."),
]
for s in STEPS:
    s.setdefault("note", f"{SRC}: datos completados desde el PM chart.")

# 5. Complemento SS001 creado el 8-dic: Darwin no lo reconoce -> borrar (va a la papelera, reversible)
SS001 = dict(key="SS001_borrar", attachment_id=1, code="SS001")
# 6b. PJ002 horometro nuevo: accion "Replace / change meter" (medidor viejo final 4903, nuevo arranca en 0)
PJ002_METER = dict(key="PJ002_meter", code="PJ002", old_final=4903, new_initial=0,
                   note=f"{SRC}: horometro nuevo. Total = lectura + 4903 h.")
# 8. Duplicado tractor 3038E (id 1) vs TR001 (id 73): solo inspeccion en esta corrida
INSPECT = [1, 73]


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
    return loc.first.input_value() if loc.count() else None


def sel_text(pg, name):
    loc = pg.locator(f'select[id="data.{name}"]')
    if not loc.count():
        return None
    return loc.first.evaluate("s=>[...s.selectedOptions].map(o=>o.text.trim()).join('|')")


def sel_has(pg, name, label):
    """Select buscable de Filament = Choices.js: el <select> oculto solo trae la opcion elegida;
    las opciones viven en el dropdown de Choices. Abrir, teclear y mirar las coincidencias."""
    wrap = f'div.choices:has(select[id="data.{name}"])'
    pg.click(wrap); pg.wait_for_timeout(400)
    pg.keyboard.type(label, delay=40); pg.wait_for_timeout(2500)
    items = pg.locator(f"{wrap} .choices__item--choice").all_inner_texts()
    pg.keyboard.press("Escape"); pg.wait_for_timeout(300)
    return any(norm(t) == norm(label) for t in items)


def open_edit(pg, mid):
    pg.goto(f"{BASE}/admin/machines/{mid}/edit")
    pg.wait_for_selector('[id="data.id_code"]', timeout=60000)
    pg.wait_for_timeout(2500)


def find_id(pg, code, cache={}):
    if code in cache:
        return cache[code]
    pg.goto(f"{BASE}/admin/machines?tableSearch={code}")
    pg.wait_for_timeout(5000)
    ids = pg.evaluate("""(c)=>[...document.querySelectorAll('tr')].filter(tr=>[...tr.querySelectorAll('td')].some(td=>td.innerText.trim()===c))
        .map(tr=>{const a=tr.querySelector('a[href*="/admin/machines/"]');return a?a.href.match(/machines\\/(\\d+)/)[1]:null}).filter(Boolean)""", code)
    ids = sorted(set(ids))
    if len(ids) != 1:
        raise RuntimeError(f"{code}: esperaba 1 ficha, encontre {ids}")
    cache[code] = int(ids[0])
    return cache[code]


def set_select(pg, name, label):
    sel = pg.locator(f'select[id="data.{name}"]')
    try:
        sel.first.select_option(label=label)
    except Exception:
        wrap = f'div.choices:has(select[id="data.{name}"])'
        pg.click(wrap); pg.wait_for_timeout(400)
        pg.keyboard.type(label, delay=40); pg.wait_for_timeout(3000)
        pg.locator(f"{wrap} .choices__item--choice").filter(has_text=re.compile(rf"^\s*{re.escape(label)}\s*$", re.I)).first.click()
    pg.wait_for_timeout(500)


def fill(pg, name, v):
    fld = pg.locator(f'[id="data.{name}"]').first
    if not fld.is_visible():
        pg.locator("section.fi-section").filter(has=pg.locator(f'[id="data.{name}"]')).first.locator("header").first.click()
        pg.wait_for_timeout(800)
    fld.fill(v)


def save(pg):
    pg.locator("form button[type=submit]").filter(has_text=re.compile(r"(Save changes|Guardar cambios)", re.I)).first.click()
    pg.wait_for_timeout(5000)


def norm(x):
    return re.sub(r"\s+", " ", (x or "").strip()).lower()


def plan_fields(pg, s):
    """devuelve lista de (campo, actual, nuevo) a cambiar"""
    out = []
    for k, v in s.get("fields", {}).items():
        force = k.startswith("!"); f = k.lstrip("!")
        if f == "make":
            cur = sel_text(pg, "make_id")
            if norm(cur) == norm(v):
                continue
            if not sel_has(pg, "make_id", v):
                raise RuntimeError(f"{s['key']}: la marca {v!r} no existe en el catalogo de marcas (crearla antes)")
            if cur and not force:
                continue
            out.append(("make", cur, v))
        else:
            cur = val(pg, f)
            if norm(cur) == norm(v) or (cur and not force):
                if cur and norm(cur) != norm(v):
                    print(f"   (se mantiene {f}={cur!r}; PM chart dice {v!r})")
                continue
            out.append((f, cur, v))
    return out


def apply_step(pg, s, st):
    if st.get(s["key"]) == "done":
        print(f"[{s['key']}] ya hecho"); return {}
    mid = s.get("id") or find_id(pg, s["code"])
    open_edit(pg, mid)
    cur = val(pg, "id_code")
    if cur != s["code"]:
        raise RuntimeError(f"{s['key']}: ficha {mid} tiene id_code {cur!r}, esperaba {s['code']!r}; ABORTO")
    changes = plan_fields(pg, s)
    if s.get("status") and val(pg, "status") != s["status"]:
        changes.append(("status", val(pg, "status"), s["status"]))
    merge_vals = {}
    if s.get("merge_into"):
        merge_vals = {f: val(pg, f) for f in MERGE_FIELDS if val(pg, f)}
    print(f"[{s['key']}] id={mid} {cur}: " + ("; ".join(f"{f}: {a!r} -> {b!r}" for f, a, b in changes) or "sin cambios de campos")
          + (f" | fusionar a id {s['merge_into']}: {list(merge_vals)}" if merge_vals else ""))
    if DRY:
        return merge_vals
    for f, a, b in changes:
        if f == "make":
            set_select(pg, "make_id", b)
        elif f == "status":
            pg.locator('select[id="data.status"]').first.select_option(value=b)
        else:
            fill(pg, f, b)
    notes = val(pg, "notes") or ""
    if s["note"] not in notes:
        pg.fill('[id="data.notes"]', (notes + "\n" if notes else "") + s["note"])
    save(pg)
    open_edit(pg, mid)
    bad = []
    for f, a, b in changes:
        got = sel_text(pg, "make_id") if f == "make" else val(pg, f)
        if norm(got) != norm(b):
            bad.append(f"{f}={got!r}")
    if s["note"] not in (val(pg, "notes") or ""):
        bad.append("nota")
    if bad:
        raise RuntimeError(f"{s['key']}: la relectura no coincide: {bad}")
    st[s["key"]] = "done"; save_state(st)
    print("   OK verificado releyendo")
    return merge_vals


def merge_target(pg, s, merge_vals, st):
    key = s["key"] + "_merge"
    if st.get(key) == "done" or not merge_vals:
        return
    open_edit(pg, s["merge_into"])
    todo = {f: v for f, v in merge_vals.items() if not val(pg, f)}
    print(f"   [{key}] destino id={s['merge_into']} {val(pg,'id_code')}: completar {list(todo)}")
    if DRY or not todo:
        return
    for f, v in todo.items():
        fill(pg, f, v)
    save(pg)
    open_edit(pg, s["merge_into"])
    if not all(val(pg, f) for f in todo):
        raise RuntimeError(f"{key}: la fusion no persistio")
    st[key] = "done"; save_state(st)


def ss001_step(pg, st):
    if st.get(SS001["key"]) == "done":
        print("[SS001_borrar] ya hecho"); return
    pg.goto(f"{BASE}/admin/fleet-attachments/{SS001['attachment_id']}/edit")
    pg.wait_for_selector('[id="data.id_code"]', timeout=60000); pg.wait_for_timeout(2000)
    code = val(pg, "id_code")
    if code != SS001["code"]:
        raise RuntimeError(f"SS001: el complemento 1 es {code!r}; ABORTO")
    print(f"[SS001_borrar] complemento id=1 {code} -> borrar (papelera)")
    if DRY:
        return
    pg.locator("header button, .fi-header button").filter(has_text=re.compile(r"^\s*(Delete|Borrar|Eliminar)\s*$", re.I)).first.click()
    pg.wait_for_timeout(1500)
    modal = pg.locator('div[x-ref="modalContainer"]').filter(has=pg.locator("button")).last
    modal.get_by_role("button", name=re.compile(r"^(Confirm|Confirmar|Delete|Borrar|Eliminar)$", re.I)).first.click()
    pg.wait_for_timeout(4000)
    pg.goto(f"{BASE}/admin/fleet-attachments")
    pg.wait_for_timeout(4000)
    still = pg.locator("td").filter(has_text=re.compile(r"^\s*SS001\s*$")).count()
    if still:
        raise RuntimeError("SS001 sigue en la lista de complementos")
    st[SS001["key"]] = "done"; save_state(st)
    print("   OK: ya no aparece en Complementos")


def pj002_meter(pg, st):
    m = PJ002_METER
    if st.get(m["key"]) == "done":
        print("[PJ002_meter] ya hecho"); return
    mid = find_id(pg, m["code"])
    open_edit(pg, mid)
    print(f"[PJ002_meter] id={mid} antes: current_hours={val(pg,'current_hours')!r} hours_adjustment={val(pg,'hours_adjustment')!r} "
          f"hourmeter_status={val(pg,'hourmeter_status')!r} last_service={val(pg,'last_service_hours')!r}@{val(pg,'last_service_date')!r}"
          f" -> reemplazo medidor: final viejo {m['old_final']}, nuevo arranca {m['new_initial']} (ajuste esperado {m['old_final']})")
    if DRY:
        return
    pg.goto(f"{BASE}/admin/machines?tableSearch={m['code']}")
    pg.wait_for_timeout(5000)
    row = pg.locator("tr").filter(has=pg.locator("td").filter(has_text=re.compile(rf"^\s*{m['code']}\s*$")))
    if row.count() != 1:
        raise RuntimeError(f"PJ002_meter: filas={row.count()}")
    row.get_by_text(re.compile(r"Replace / change meter|Reemplazar", re.I)).first.click(force=True)
    pg.wait_for_selector('input[id$="old_final_hours"]', timeout=30000); pg.wait_for_timeout(1000)
    pg.locator('input[id$="old_final_hours"]').fill(str(m["old_final"]))
    pg.locator('input[id$="new_initial_hours"]').fill(str(m["new_initial"]))
    pg.locator('textarea[id$=".note"]').fill(m["note"])
    pg.locator('div[x-ref="modalContainer"] button[type=submit]').last.click()
    pg.wait_for_timeout(5000)
    open_edit(pg, mid)
    cur, adj = val(pg, "current_hours"), val(pg, "hours_adjustment")
    print(f"   despues: current_hours={cur!r} hours_adjustment={adj!r} status={val(pg,'hourmeter_status')!r}")
    if str(adj) != str(m["old_final"]) or str(cur) != str(m["new_initial"]):
        raise RuntimeError("PJ002_meter: la relectura no coincide")
    st[m["key"]] = "done"; save_state(st)
    print("   OK verificado releyendo")


NEW_MAKES = ["Bobcat", "Sterling", "Mack", "Isuzu"]


def make_exists(pg, name):
    pg.goto(f"{BASE}/admin/makes?tableSearch={name}")
    pg.wait_for_timeout(4000)
    return pg.locator("td").filter(has_text=re.compile(rf"^\s*{re.escape(name)}\s*$", re.I)).count() > 0


def makes_step(pg, st):
    for name in NEW_MAKES:
        key = f"make_{name}"
        if st.get(key) == "done":
            print(f"[{key}] ya hecho"); continue
        if make_exists(pg, name):
            print(f"[{key}] ya existe")
            continue
        print(f"[{key}] crear marca {name!r}")
        if DRY:
            continue
        pg.goto(f"{BASE}/admin/makes/create")
        pg.wait_for_selector('[id="data.name"]', timeout=60000); pg.wait_for_timeout(1500)
        pg.fill('[id="data.name"]', name)
        pg.keyboard.press("Tab"); pg.wait_for_timeout(2000)  # live(onBlur) -> slug
        pg.locator("form button[type=submit]").filter(has_text=re.compile(r"^\s*(Create|Crear)\s*$", re.I)).first.click()
        pg.wait_for_timeout(4000)
        if not make_exists(pg, name):
            raise RuntimeError(f"{key}: la marca no aparece despues de crearla")
        st[key] = "done"; save_state(st)
        print("   OK creada y verificada en la lista")


def inspect(pg):
    for mid in INSPECT:
        pg.goto(f"{BASE}/admin/machines/{mid}")
        pg.wait_for_timeout(7000)
        txt = pg.inner_text("main")
        wos = sorted(set(re.findall(r"WO-\d{4}", txt)))
        pg.goto(f"{BASE}/admin/machines/{mid}/edit"); pg.wait_for_selector('[id="data.id_code"]'); pg.wait_for_timeout(2000)
        print(f"[inspeccion] id={mid} {val(pg,'id_code')} model={val(pg,'model')!r} serial={val(pg,'serial')!r} "
              f"horas={val(pg,'current_hours')!r} status={val(pg,'status')!r} OT={wos}")


def main():
    st = load_state()
    with sync_playwright() as p:
        b = p.chromium.launch(channel="chrome", headless=True)
        try:
            pg = b.new_page(viewport={"width": 1600, "height": 1000})
            login(pg)
            print("MODO:", "DRY-RUN (solo lectura)" if DRY else "APPLY")
            if not ONLY or "makes" in ONLY:
                makes_step(pg, st)
            for s in STEPS:
                if ONLY and s["key"] not in ONLY:
                    continue
                try:
                    mv = apply_step(pg, s, st)
                    if s.get("merge_into"):
                        merge_target(pg, s, mv, st)
                except Exception as e:
                    print(f"   ERROR {s['key']}: {e}")
            if not ONLY or SS001["key"] in ONLY:
                ss001_step(pg, st)
            if not ONLY or PJ002_METER["key"] in ONLY:
                pj002_meter(pg, st)
            if not ONLY and DRY:
                inspect(pg)
        finally:
            b.close()
    print("FIN")


if __name__ == "__main__":
    main()
