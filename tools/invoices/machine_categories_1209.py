"""Categorias DP (9-dic-2026): sacar fichas de "Unclassified"/"Other" (pedido Darwin por WhatsApp).
Solo lo que NO depende del cliente. MOT02, MOT03 y TF005 esperan la respuesta de Darwin.

Uso (env DP_USER / DP_PASS):
  python machine_categories_1209.py            # DRY-RUN: lista categorias, crea nada, muestra cambios
  python machine_categories_1209.py --apply    # crea categorias y reasigna (reanudable: runs/2026-12-09/categories_state.json)

- Crea "Attachment" (prefijo LDAS) y "Service Truck" (prefijo TP) si no existen.
  El tilde "Es accesorio" de Attachment se marca DESPUES del deploy del codigo (hoy la columna no existe en PROD).
- Reasigna: LDAS05/LDAS015 -> Attachment; TP059 -> Service Truck (Darwin: "Mech service truck");
  LD033 -> Wheel Loader (JD 524P); PW-MERSINO-02 (inactiva) -> Water Pump; TR001-DUP (inactiva) -> Tractor.
- Al final imprime cuantas fichas quedan en Unclassified/Other y cuales.
"""
import json, os, re, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))  # -I no agrega la carpeta del script
import machine_update_1209 as mu
from playwright.sync_api import sync_playwright

STATE = os.path.join(mu.RUN, "categories_state.json")
DRY = mu.DRY

NEW_CATS = [dict(name="Attachment", prefix="LDAS"), dict(name="Service Truck", prefix="TP")]
# (codigo, categoria mostrada, texto a teclear en el buscador: la busqueda va por el nombre guardado)
MOVES = [("LDAS05", "Attachment", "Attachment"), ("LDAS015", "Attachment", "Attachment"),
         ("TP059", "Service Truck", "Service Truck"), ("LD033", "Wheel Loader", "Wheel Loader"),
         ("PW-MERSINO-02", "Water Pump", "Pump"), ("TR001-DUP", "Tractor", "Tractor")]
NOTE = "9/12/26: categoria {old} -> {new} (pedido Darwin: quitar Unclassified/Other)."


def load():
    return json.load(open(STATE)) if os.path.exists(STATE) else {}


def save(st):
    json.dump(st, open(STATE, "w"), indent=1)


def cat_rows(pg, name):
    """Filas de la tabla de categorias cuyo texto contiene `name` (busqueda de la tabla, igual que en Marcas)."""
    pg.goto(f"{mu.BASE}/admin/machine-categories?tableSearch={name}"); pg.wait_for_timeout(5000)
    rows = [re.sub(r"\s+", " ", t).strip() for t in pg.locator("tbody tr").all_inner_texts()]
    return [r for r in rows if r]


def cat_exists(pg, name):
    return any(td.strip().lower() == name.lower()
               for td in pg.locator("tbody td").all_inner_texts()) if cat_rows(pg, name) is not None else False


def create_cat(pg, c, st):
    key = "cat_" + c["name"]
    if st.get(key) == "done":
        print(f"[{key}] ya hecho"); return
    if cat_exists(pg, c["name"]):
        print(f"[{key}] ya existe"); return
    print(f"[{key}] crear categoria {c['name']!r} prefijo {c['prefix']}")
    if DRY:
        return
    pg.goto(f"{mu.BASE}/admin/machine-categories/create")
    pg.wait_for_selector('[id="data.name"]', timeout=60000); pg.wait_for_timeout(1500)
    pg.fill('[id="data.name"]', c["name"]); pg.keyboard.press("Tab"); pg.wait_for_timeout(2000)
    pg.fill('[id="data.prefix"]', c["prefix"])
    iv = pg.locator('[id="data.default_service_interval"]')
    if iv.count() and not iv.first.input_value():
        iv.first.fill("500")
    pg.locator("form button[type=submit]").filter(has_text=re.compile(r"^\s*(Create|Crear)\s*$", re.I)).first.click()
    pg.wait_for_timeout(4000)
    if not cat_exists(pg, c["name"]):
        raise RuntimeError(f"{key}: no aparece despues de crearla")
    st[key] = "done"; save(st); print("   OK creada y verificada")


def set_category(pg, label, search):
    wrap = 'div.choices:has(select[id="data.machine_category_id"])'
    pg.click(wrap); pg.wait_for_timeout(400)
    pg.keyboard.type(search, delay=40); pg.wait_for_timeout(3000)
    item = pg.locator(f"{wrap} .choices__item--choice").filter(has_text=re.compile(rf"^\s*{re.escape(label)}\s*$", re.I))
    if not item.count():
        raise RuntimeError(f"categoria {label!r} no aparece al buscar {search!r}")
    item.first.click(); pg.wait_for_timeout(600)


def move(pg, code, label, search, st):
    key = f"move_{code}"
    if st.get(key) == "done":
        print(f"[{key}] ya hecho"); return
    mid = mu.find_id(pg, code)
    mu.open_edit(pg, mid)
    if mu.val(pg, "id_code") != code:
        raise RuntimeError(f"{key}: id_code no coincide")
    old = mu.sel_text(pg, "machine_category_id")
    if mu.norm(old) == mu.norm(label):
        print(f"[{key}] id={mid} ya esta en {label}"); st[key] = "done"; save(st) if not DRY else None; return
    print(f"[{key}] id={mid} categoria {old!r} -> {label!r}")
    if DRY:
        return
    set_category(pg, label, search)
    note = NOTE.format(old=old, new=label)
    notes = mu.val(pg, "notes") or ""
    if note not in notes:
        pg.fill('[id="data.notes"]', (notes + "\n" if notes else "") + note)
    mu.save(pg)
    mu.open_edit(pg, mid)
    got = mu.sel_text(pg, "machine_category_id")
    if mu.norm(got) != mu.norm(label):
        raise RuntimeError(f"{key}: relectura dice {got!r}")
    st[key] = "done"; save(st); print("   OK verificado releyendo")


def leftovers(pg):
    for name in ("Unclassified", "Other", "Attachment", "Service Truck"):
        rows = cat_rows(pg, name)
        print(f"[resumen] {name!r}: existe={cat_exists(pg, name)} filas={rows}")


def main():
    st = load()
    with sync_playwright() as p:
        b = p.chromium.launch(channel="chrome", headless=True)
        try:
            pg = b.new_page(viewport={"width": 1600, "height": 1000})
            mu.login(pg)
            print("MODO:", "DRY-RUN (solo lectura)" if DRY else "APPLY")
            for c in NEW_CATS:
                create_cat(pg, c, st)
            for code, label, search in MOVES:
                try:
                    move(pg, code, label, search, st)
                except Exception as e:
                    print(f"   ERROR {code}: {e}")
            leftovers(pg)
        finally:
            b.close()
    print("FIN")


if __name__ == "__main__":
    main()
