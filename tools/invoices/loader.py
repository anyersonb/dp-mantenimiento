"""Carga OT de facturas en el panel Filament de DP (prod) por la UI.

Uso: python loader.py data.json [--only CODE] [--probe]
data.json: [{key, machine_code, type, date, description, lines:[{part_number, description, qty, unit_cost}], files:[paths]}]
Escribe progreso en loaded.json (key -> wo_url) para no duplicar si se re-ejecuta.
"""
import json, os, re, sys
from playwright.sync_api import sync_playwright

BASE = os.environ.get("DP_BASE", "https://app.dpdevelopment.com")
HERE = os.path.dirname(os.path.abspath(__file__))
STATE = os.path.join(HERE, "loaded.json")


def norm(s):
    return re.sub(r"[^A-Z0-9]", "", s.upper())


def login(pg):
    pg.goto(BASE + "/admin/login")
    pg.fill('input[type="email"]', os.environ["DP_USER"])
    pg.fill('input[type="password"]', os.environ["DP_PASS"])
    pg.click("button[type=submit]")
    pg.wait_for_url(lambda u: "login" not in u, timeout=60000)


def pick_machine(pg, code):
    wrap = 'div.choices:has(select[id="data.machine_id"])'
    pg.click(wrap)
    pg.wait_for_timeout(400)
    pg.keyboard.type(code, delay=40)
    pg.wait_for_timeout(1500)
    for _ in range(20):  # la busqueda va al servidor: esperar a que deje de decir "Searching..."
        txt = pg.eval_on_selector_all(wrap + " .choices__item--choice", "els => els.map(e => e.textContent.trim())")
        if any(norm(x) == norm(code) for x in txt):
            break
        pg.wait_for_timeout(1000)
    items = pg.eval_on_selector_all(wrap + " .choices__item--choice",
                                    "els => els.map(e => [e.dataset.id, e.dataset.value, e.textContent.trim()])")
    exact = [i for i in items if norm(i[2]) == norm(code)]
    if len(exact) != 1:
        raise RuntimeError(f"machine {code!r}: {len(exact)} exact matches; candidates={[i[2] for i in items][:8]}")
    pg.click(f'{wrap} .choices__item--choice[data-value="{exact[0][1]}"]')
    pg.wait_for_timeout(800)
    val = pg.eval_on_selector('select[id="data.machine_id"]', "e => e.value")
    if val != exact[0][1]:
        raise RuntimeError(f"machine select did not stick: {val} vs {exact[0][1]}")
    return exact[0][2]


def create_wo(pg, wo):
    pg.goto(BASE + "/admin/work-orders/create")
    pg.wait_for_selector('div.choices:has(select[id="data.machine_id"])', timeout=60000)
    pg.wait_for_timeout(1500)
    label = pick_machine(pg, wo["machine_code"])
    pg.select_option('select[id="data.type"]', wo["type"])
    pg.wait_for_timeout(300)
    pg.select_option('select[id="data.status"]', "completed")
    pg.wait_for_timeout(300)
    pg.fill('input[id="data.opened_at"]', wo["date"])
    pg.fill('input[id="data.completed_at"]', wo["date"])
    pg.fill('textarea[id="data.description"]', wo["description"])
    pg.wait_for_timeout(500)
    code = pg.input_value('input[id="data.code"]')
    pg.locator("form.fi-form button[type=submit], form[wire\:submit=\"create\"] button[type=submit]").filter(has_text=re.compile(r"^\s*(Create|Crear)\s*$")).first.click()
    pg.wait_for_url(re.compile(r"/work-orders/\d+/edit"), timeout=60000)
    return code, label, pg.url


def open_tab(pg, tab_regex):
    pg.get_by_role("tab", name=re.compile(tab_regex, re.I)).first.click()
    pg.wait_for_timeout(6000)


def relation_create(pg, tab_regex):
    open_tab(pg, tab_regex)
    btn = pg.get_by_role("button", name=re.compile(r"^(New|Crear) work order (part|attachment)$", re.I)).first
    btn.click()
    pg.wait_for_selector('input[id$=".quantity"], select[id$=".type"]:not([id="data.type"])', state='attached', timeout=30000)
    pg.wait_for_timeout(800)


def modal_submit(pg):
    pg.locator(".fi-modal-window:visible").last.get_by_role("button", name=re.compile(r"^(Create|Crear)$")).first.click()
    pg.wait_for_timeout(6000)


def add_part(pg, line):
    relation_create(pg, "parts used|repuestos|partes usadas")
    pg.fill('input[id$=".part_number"]:visible', line.get("part_number") or "")
    pg.fill('input[id$=".description"]:visible', line["description"][:250])
    pg.fill('input[id$=".quantity"]:visible', str(line["qty"]))
    pg.fill('input[id$=".unit_cost"]:visible', f'{line["unit_cost"]:.2f}')
    modal_submit(pg)


def add_attachment(pg, path):
    relation_create(pg, "photos|fotos")
    pg.select_option('select[id$=".type"]:not([id="data.type"])', "invoice")
    pg.locator(".fi-modal-window:visible input[type=file]").last.set_input_files(path)
    pg.wait_for_selector(".filepond--file-status-main:has-text('Upload complete'), .filepond--item[data-filepond-item-state='processing-complete']", timeout=90000)
    pg.wait_for_timeout(800)
    modal_submit(pg)


def main():
    data = json.load(open(sys.argv[1], encoding="utf-8"))
    only = sys.argv[sys.argv.index("--only") + 1] if "--only" in sys.argv else None
    state = json.load(open(STATE)) if os.path.exists(STATE) else {}
    with sync_playwright() as p:
        b = p.chromium.launch(channel="chrome", headless=True)
        pg = b.new_context(viewport={"width": 1440, "height": 1000}).new_page()
        login(pg)
        for wo in data:
            if only and wo["key"] != only:
                continue
            if wo["key"] in state and state[wo["key"]].get("done"):
                print("skip (ya cargada)", wo["key"]); continue
            st = state.get(wo["key"], {})
            try:
                if not st.get("url"):
                    code, label, url = create_wo(pg, wo)
                    st = {"code": code, "machine": label, "url": url, "parts": 0, "files": 0}
                    state[wo["key"]] = st; json.dump(state, open(STATE, "w"), indent=1)
                    print("OT creada", wo["key"], code, label, url)
                pg.goto(st["url"]); pg.wait_for_timeout(3500)
                if "--probe" in sys.argv:
                    open_tab(pg, "parts used|repuestos|partes usadas")
                    pg.screenshot(path=os.path.join(HERE, "edit_probe.png"), full_page=True)
                    print([t.strip() for t in pg.locator(".fi-ta-header-heading").all_inner_texts()])
                    print(pg.eval_on_selector_all(".fi-ta-header button", "els=>els.map(e=>e.innerText.trim())"))
                    break
                for i, line in enumerate(wo["lines"]):
                    if i < st["parts"]: continue
                    add_part(pg, line); st["parts"] = i + 1
                    json.dump(state, open(STATE, "w"), indent=1)
                for i, f in enumerate(wo["files"]):
                    if i < st["files"]: continue
                    add_attachment(pg, f); st["files"] = i + 1
                    json.dump(state, open(STATE, "w"), indent=1)
                st["done"] = True
                json.dump(state, open(STATE, "w"), indent=1)
                print("OK", wo["key"], st["code"], f'{len(wo["lines"])} lineas, {len(wo["files"])} adjuntos')
            except Exception as e:
                pg.screenshot(path=os.path.join(HERE, f"err_{wo['key']}.png"), full_page=True)
                print("ERROR", wo["key"], repr(e)[:400])
        b.close()


if __name__ == "__main__":
    main()
